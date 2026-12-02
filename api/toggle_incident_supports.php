<?php

require_once __DIR__ . "/../config/auth.php";

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

function sendResponse(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Accept POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");

    sendResponse(405, [
        "success" => false,
        "message" => "Method not allowed."
    ]);
}

// Check logged-in user
$residentId = (int) ($_SESSION["user_id"] ?? 0);

if ($residentId <= 0) {
    sendResponse(401, [
        "success" => false,
        "message" => "Please log in as a resident."
    ]);
}

// CSRF validation
$csrfToken = $_POST["csrf_token"] ?? "";
$sessionToken = $_SESSION["support_csrf_token"] ?? "";

if (
    !is_string($csrfToken) ||
    !is_string($sessionToken) ||
    $sessionToken === "" ||
    !hash_equals($sessionToken, $csrfToken)
) {
    sendResponse(403, [
        "success" => false,
        "message" => "Invalid security token. Refresh the page."
    ]);
}

// Validate incident ID
$incidentId = filter_input(
    INPUT_POST,
    "incident_id",
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);

if (!$incidentId) {
    sendResponse(400, [
        "success" => false,
        "message" => "Invalid incident ID."
    ]);
}

try {

    // Check active resident account
    $userStmt = $pdo->prepare(
        "SELECT user_id
         FROM users
         WHERE user_id = ?
         AND role = 'resident'
         AND account_status = 'active'
         LIMIT 1"
    );

    $userStmt->execute([$residentId]);

    if (!$userStmt->fetchColumn()) {
        sendResponse(403, [
            "success" => false,
            "message" => "Only active residents can support incidents."
        ]);
    }

    $pdo->beginTransaction();

    // Check approved incident
    $incidentStmt = $pdo->prepare(
        "SELECT incident_id, resident_id
         FROM incidents
         WHERE incident_id = ?
         AND map_approval_status = 'Approved'
         FOR UPDATE"
    );

    $incidentStmt->execute([$incidentId]);
    $incident = $incidentStmt->fetch(PDO::FETCH_ASSOC);

    if (!$incident) {
        $pdo->rollBack();

        sendResponse(404, [
            "success" => false,
            "message" => "Approved incident not found."
        ]);
    }

    // Prevent residents from supporting their own reports
    if ((int) $incident["resident_id"] === $residentId) {
        $pdo->rollBack();

        sendResponse(403, [
            "success" => false,
            "message" => "You cannot support your own incident."
        ]);
    }

    // Check existing support
    $checkStmt = $pdo->prepare(
        "SELECT support_id
         FROM incident_supports
         WHERE incident_id = ?
         AND resident_id = ?
         LIMIT 1"
    );

    $checkStmt->execute([$incidentId, $residentId]);
    $existingSupport = $checkStmt->fetchColumn();

    if ($existingSupport !== false) {

        // Remove support
        $deleteStmt = $pdo->prepare(
            "DELETE FROM incident_supports
             WHERE incident_id = ?
             AND resident_id = ?"
        );

        $deleteStmt->execute([$incidentId, $residentId]);
        $supported = false;

    } else {

        // Add support
        $insertStmt = $pdo->prepare(
            "INSERT INTO incident_supports
             (incident_id, resident_id)
             VALUES (?, ?)"
        );

        $insertStmt->execute([$incidentId, $residentId]);
        $supported = true;
    }

    // Count total supports
    $countStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM incident_supports
         WHERE incident_id = ?"
    );

    $countStmt->execute([$incidentId]);
    $supportCount = (int) $countStmt->fetchColumn();

    $pdo->commit();

    sendResponse(200, [
        "success" => true,
        "supported" => $supported,
        "support_count" => $supportCount,
        "message" => $supported
            ? "Concern supported successfully."
            : "Support removed successfully."
    ]);

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log("Toggle incident support error: " . $e->getMessage());

    sendResponse(500, [
        "success" => false,
        "message" => "Unable to update incident support."
    ]);
}