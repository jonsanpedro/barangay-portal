<?php

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    http_response_code(405);

    echo json_encode([
        "authenticated" => false,
        "message" => "Method not allowed."
    ]);

    exit;
}

require_once __DIR__ . "/../config/auth.php";

function clearSession(): void
{
    clearAuthSession();

    echo json_encode([
        "authenticated" => false
    ]);

    exit;
}

$userId = $_SESSION["user_id"] ?? null;

if ($userId === null) {
    echo json_encode([
        "authenticated" => false
    ]);

    exit;
}

if (!is_int($userId) || $userId <= 0) {
    clearSession();
}

$currentTime = time();
$lastActivity = $_SESSION["last_activity"] ?? null;
$inactivityLimit = 30 * 60;

if (
    !is_int($lastActivity) ||
    $lastActivity <= 0 ||
    $lastActivity > $currentTime ||
    ($currentTime - $lastActivity) >= $inactivityLimit
) {
    clearSession();
}

try {
    $stmt = $pdo->prepare(
        "SELECT user_id, first_name, role
         FROM users
         WHERE user_id = ?
         AND account_status = 'active'
         LIMIT 1"
    );

    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || !in_array($user["role"], ["admin", "resident"], true)) {
        clearSession();
    }

    echo json_encode([
        "authenticated" => true,
        "user" => [
            "first_name" => $user["first_name"],
            "role" => $user["role"]
        ]
    ]);

} catch (PDOException $e) {
    error_log("Session verification error: " . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        "authenticated" => false,
        "message" => "Unable to verify session."
    ]);
}