<?php

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

require_once __DIR__ . "/../config/session.php";
require_once __DIR__ . "/../config/database.php";

// Clear invalid or expired session
function clearSession()
{
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {

        $params = session_get_cookie_params();

        setcookie(session_name(), "", [
            "expires" => time() - 3600,
            "path" => $params["path"],
            "domain" => $params["domain"],
            "secure" => $params["secure"],
            "httponly" => $params["httponly"],
            "samesite" => $params["samesite"] ?? "Lax"
        ]);
    }

    session_destroy();

    echo json_encode([
        "authenticated" => false
    ]);

    exit;
}

// Check logged-in user
$userId = (int) ($_SESSION["user_id"] ?? 0);

if ($userId <= 0) {
    echo json_encode([
        "authenticated" => false
    ]);

    exit;
}

// Check session inactivity
$inactivityLimit = 30 * 60;
$currentTime = time();
$lastActivity = $_SESSION["last_activity"] ?? null;

if (
    !is_int($lastActivity) ||
    ($currentTime - $lastActivity) >= $inactivityLimit
) {
    clearSession();
}

try {

    // Check active user account
    $stmt = $pdo->prepare(
        "SELECT user_id, first_name, role
         FROM users
         WHERE user_id = ?
         AND account_status = 'active'
         LIMIT 1"
    );

    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        clearSession();
    }

    // Return authenticated user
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