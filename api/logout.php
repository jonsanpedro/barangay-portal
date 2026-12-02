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

// Check request origin
$fetchSite = $_SERVER["HTTP_SEC_FETCH_SITE"] ?? "";

if ($fetchSite !== "" && $fetchSite !== "same-origin") {

    respond(403, "Unauthorized logout request.");
}

// Get current website origin
$isHttps = !empty($_SERVER["HTTPS"]) &&
           $_SERVER["HTTPS"] !== "off";

$scheme = $isHttps ? "https" : "http";

$host = $_SERVER["HTTP_HOST"] ?? "";

$expectedOrigin = $scheme . "://" . $host;

$requestOrigin = $_SERVER["HTTP_ORIGIN"] ?? "";

// Reject requests from other websites
if (
    $host === "" ||
    $requestOrigin === "" ||
    $requestOrigin !== $expectedOrigin
) {

    respond(403, "Invalid request origin.");
}

require_once __DIR__ . "/../config/session.php";

// Clear session data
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

// Destroy session
if (!session_destroy()) {

    respond(500, "Unable to log out properly.");
}

respond(200, "Logged out successfully.");