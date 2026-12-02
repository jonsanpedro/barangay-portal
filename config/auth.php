<?php

require_once __DIR__ . "/session.php";
require_once __DIR__ . "/database.php";

function requireRole(string $requiredRole): array
{
    global $pdo;

    // Check logged-in user
    $userId = (int) ($_SESSION["user_id"] ?? 0);

    if ($userId <= 0) {
        http_response_code(401);
        exit("Unauthorized. Please log in.");
    }

    // Check session inactivity
    $inactivityLimit = 30 * 60;
    $currentTime = time();
    $lastActivity = $_SESSION["last_activity"] ?? null;

    if (
        !is_int($lastActivity) ||
        ($currentTime - $lastActivity) >= $inactivityLimit
    ) {

        $_SESSION = [];

        // Remove session cookie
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

        http_response_code(401);
        exit("Session expired due to inactivity. Please log in again.");
    }

    try {

        // Check active user account
        $stmt = $pdo->prepare(
            "SELECT user_id, first_name, last_name, email, role
             FROM users
             WHERE user_id = ?
             AND account_status = 'active'
             LIMIT 1"
        );

        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // Check required role
        if (!$user || $user["role"] !== $requiredRole) {
            http_response_code(403);
            exit("Access denied.");
        }

        // Update last activity
        $_SESSION["last_activity"] = $currentTime;

        return $user;

    } catch (PDOException $e) {

        error_log("Authentication error: " . $e->getMessage());

        http_response_code(500);
        exit("Unable to verify account.");
    }
}