<?php

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

function respond(int $status, string $message): void
{
    http_response_code($status);

    echo json_encode([
        "message" => $message
    ]);

    exit;
}

// Accept POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    header("Allow: POST");

    respond(405, "Method not allowed.");
}

require_once __DIR__ . "/../config/session.php";
require_once __DIR__ . "/../config/database.php";

// CSRF validation
$submittedToken = $_POST["csrf_token"] ?? "";
$sessionToken = $_SESSION["registration_csrf_token"] ?? "";

if (
    !is_string($submittedToken) ||
    !is_string($sessionToken) ||
    $sessionToken === "" ||
    !hash_equals($sessionToken, $submittedToken)
) {

    respond(
        403,
        "Invalid security token. Please refresh the page."
    );
}

// Registration rate limit
$ipAddress = $_SERVER["REMOTE_ADDR"] ?? "unknown";
$maxAttempts = 5;

try {

    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM registration_attempts
         WHERE ip_address = ?
         AND attempted_at > DATE_SUB(
             NOW(), INTERVAL 15 MINUTE
         )"
    );

    $stmt->execute([$ipAddress]);

    $attempts = (int) $stmt->fetchColumn();

    if ($attempts >= $maxAttempts) {

        header("Retry-After: 900");

        respond(
            429,
            "Too many registration attempts. Please try again later."
        );
    }

    // Record registration attempt
    $stmt = $pdo->prepare(
        "INSERT INTO registration_attempts
         (ip_address)
         VALUES (?)"
    );

    $stmt->execute([$ipAddress]);

} catch (PDOException $e) {

    error_log("Registration rate limit error: " . $e->getMessage());

    respond(500, "Registration is temporarily unavailable.");
}

// Get registration inputs
$firstName = $_POST["first_name"] ?? "";
$lastName = $_POST["last_name"] ?? "";
$email = $_POST["email"] ?? "";
$contact = $_POST["contact_number"] ?? "";
$address = $_POST["address"] ?? "";
$password = $_POST["password"] ?? "";
$confirmPassword = $_POST["confirm_password"] ?? "";

// Validate input types
if (
    !is_string($firstName) ||
    !is_string($lastName) ||
    !is_string($email) ||
    !is_string($contact) ||
    !is_string($address) ||
    !is_string($password) ||
    !is_string($confirmPassword)
) {

    respond(422, "Invalid registration input.");
}

$firstName = trim($firstName);
$lastName = trim($lastName);
$email = strtolower(trim($email));
$contact = trim($contact);
$address = trim($address);

// Check required fields
if (
    $firstName === "" ||
    $lastName === "" ||
    $email === "" ||
    $contact === "" ||
    $address === "" ||
    $password === "" ||
    $confirmPassword === ""
) {

    respond(422, "Please complete all required fields.");
}

// Validate names
if (
    mb_strlen($firstName, "UTF-8") > 100 ||
    mb_strlen($lastName, "UTF-8") > 100
) {

    respond(
        422,
        "First name and last name must not exceed 100 characters."
    );
}

// Validate email
if (
    strlen($email) > 254 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL)
) {

    respond(422, "Invalid email address.");
}

// Validate address
if (mb_strlen($address, "UTF-8") > 255) {

    respond(422, "Address must not exceed 255 characters.");
}

// Validate mobile number
if (!preg_match("/^09[0-9]{9}$/D", $contact)) {

    respond(422, "Enter a valid 11-digit mobile number.");
}

// Validate password
if (
    !mb_check_encoding($password, "UTF-8") ||
    strpos($password, "\0") !== false
) {

    respond(422, "Password contains invalid characters.");
}

if (mb_strlen($password, "UTF-8") < 8) {

    respond(422, "Password must have at least 8 characters.");
}

if (strlen($password) > 72) {

    respond(422, "Password is too long.");
}

if ($password !== $confirmPassword) {

    respond(422, "Passwords do not match.");
}

try {

    // Hash password
    $passwordHash = password_hash(
        $password,
        PASSWORD_DEFAULT
    );

    // Create resident account
    $stmt = $pdo->prepare(
        "INSERT INTO users
         (first_name, last_name, email, contact_number,
          address, password_hash, role)
         VALUES (?, ?, ?, ?, ?, ?, 'resident')"
    );

    $stmt->execute([
        $firstName,
        $lastName,
        $email,
        $contact,
        $address,
        $passwordHash
    ]);

    respond(
        201,
        "Registration successful! You can now log in."
    );

} catch (PDOException $e) {

    $mysqlErrorCode = (int) ($e->errorInfo[1] ?? 0);

    if ($mysqlErrorCode === 1062) {

        respond(
            409,
            "An account with this email or username may already exist."
        );
    }

    error_log("Registration error: " . $e->getMessage());

    respond(500, "Registration failed. Please try again.");

} catch (Throwable $e) {

    error_log("Registration error: " . $e->getMessage());

    respond(500, "Registration failed. Please try again.");
}