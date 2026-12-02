<?php

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/session.php";

function respond(int $status, string $message): void
{
    http_response_code($status);

    echo json_encode([
        "success" => $status >= 200 && $status < 300,
        "message" => $message
    ]);

    exit;
}

// Accept POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    header("Allow: POST");

    respond(405, "Method not allowed.");
}

// Validate CSRF token
$csrfToken = $_POST["csrf_token"] ?? "";
$sessionToken = $_SESSION["admin_login_csrf_token"] ?? "";

if (
    !is_string($csrfToken) ||
    !is_string($sessionToken) ||
    $sessionToken === "" ||
    !hash_equals($sessionToken, $csrfToken)
) {

    respond(
        403,
        "Invalid security token. Please refresh the page."
    );
}

// Validate login input
$username = $_POST["username"] ?? "";
$password = $_POST["password"] ?? "";

if (!is_string($username) || !is_string($password)) {

    respond(422, "Invalid login input.");
}

$username = trim($username);

if (
    $username === "" ||
    strlen($username) > 255 ||
    $password === "" ||
    strlen($password) > 1024 ||
    strpos($password, "\0") !== false
) {

    respond(422, "Enter a valid username and password.");
}

// Get client IP address
$ipAddress = $_SERVER["REMOTE_ADDR"] ?? "unknown";

$maxAttempts = 5;

try {

    // Check failed attempts by username
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM admin_login_attempts
         WHERE username = ?
         AND attempted_at > DATE_SUB(
             NOW(), INTERVAL 15 MINUTE
         )"
    );

    $stmt->execute([$username]);

    $usernameAttempts = (int) $stmt->fetchColumn();

    // Check failed attempts by IP address
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM admin_login_attempts
         WHERE ip_address = ?
         AND attempted_at > DATE_SUB(
             NOW(), INTERVAL 15 MINUTE
         )"
    );

    $stmt->execute([$ipAddress]);

    $ipAttempts = (int) $stmt->fetchColumn();

    // Restrict repeated login attempts
    if (
        $usernameAttempts >= $maxAttempts ||
        $ipAttempts >= $maxAttempts
    ) {

        respond(
            429,
            "Too many login attempts. Please try again later."
        );
    }

    // Find active administrator account
    $stmt = $pdo->prepare(
        "SELECT user_id, password_hash
         FROM users
         WHERE username = ?
         AND role = 'admin'
         AND account_status = 'active'
         LIMIT 1"
    );

    $stmt->execute([$username]);

    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    // Verify password
    if (
        !$admin ||
        !password_verify(
            $password,
            $admin["password_hash"]
        )
    ) {

        // Record failed login attempt
        $stmt = $pdo->prepare(
            "INSERT INTO admin_login_attempts
             (username, ip_address)
             VALUES (?, ?)"
        );

        $stmt->execute([
            $username,
            $ipAddress
        ]);

        respond(401, "Invalid username or password.");
    }

    // Regenerate session ID
    if (!session_regenerate_id(true)) {

        error_log("Failed to regenerate admin session ID.");

        respond(
            500,
            "Unable to establish a secure login session."
        );
    }

    // Remove previous session data
    $_SESSION = [];

    // Save administrator session
    $_SESSION["user_id"] = (int) $admin["user_id"];
    $_SESSION["role"] = "admin";
    $_SESSION["last_activity"] = time();

    respond(200, "Admin login successful!");

} catch (Throwable $e) {

    error_log("Admin login error: " . $e->getMessage());

    respond(500, "Unable to log in right now.");
}