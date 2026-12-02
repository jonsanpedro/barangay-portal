<?php

require_once __DIR__ . "/session.php";
require_once __DIR__ . "/database.php";

function clearAuthSession(): void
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
}

function requireRole(string $requiredRole, bool $updateActivity = true): array
{
    global $pdo;

    header("Cache-Control: no-store");

    $userId = $_SESSION["user_id"] ?? null;

    if (!is_int($userId) || $userId <= 0) {
        clearAuthSession();

        http_response_code(401);
        exit("Unauthorized. Please log in.");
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
        clearAuthSession();

        http_response_code(401);
        exit("Session expired. Please log in again.");
    }

    try {
        $stmt = $pdo->prepare(
            "SELECT user_id, first_name, last_name, email, role
             FROM users
             WHERE user_id = ?
             AND account_status = 'active'
             LIMIT 1"
        );

        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            clearAuthSession();

            http_response_code(403);
            exit("Account is unavailable. Please log in again.");
        }

        if ($user["role"] !== $requiredRole) {
            http_response_code(403);
            exit("Access denied.");
        }

        if ($updateActivity) {
            $_SESSION["last_activity"] = $currentTime;
        }

        return $user;

    } catch (PDOException $e) {
        error_log("Authentication error: " . $e->getMessage());

        http_response_code(500);
        exit("Unable to verify account.");
    }
}