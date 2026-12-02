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

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");

    sendResponse(405, [
        "success" => false,
        "message" => "Method not allowed."
    ]);
}

$residentId = $_SESSION["user_id"] ?? null;

if (!is_int($residentId) || $residentId <= 0) {
    sendResponse(401, [
        "success" => false,
        "message" => "Please log in as a resident."
    ]);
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

    sendResponse(401, [
        "success" => false,
        "message" => "Session expired. Please log in again."
    ]);
}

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
    $pdo->beginTransaction();

    $userStmt = $pdo->prepare(
        "SELECT role
         FROM users
         WHERE user_id = ?
         AND account_status = 'active'
         LIMIT 1
         FOR UPDATE"
    );

    $userStmt->execute([$residentId]);
    $role = $userStmt->fetchColumn();

    if ($role === false) {
        $pdo->rollBack();
        clearAuthSession();

        sendResponse(403, [
            "success" => false,
            "message" => "Account is unavailable. Please log in again."
        ]);
    }

    if ($role !== "resident") {
        $pdo->rollBack();

        sendResponse(403, [
            "success" => false,
            "message" => "Only active residents can support incidents."
        ]);
    }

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

    if ((int) $incident["resident_id"] === $residentId) {
        $pdo->rollBack();

        sendResponse(403, [
            "success" => false,
            "message" => "You cannot support your own incident."
        ]);
    }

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
        $deleteStmt = $pdo->prepare(
            "DELETE FROM incident_supports
             WHERE incident_id = ?
             AND resident_id = ?"
        );

        $deleteStmt->execute([$incidentId, $residentId]);
        $supported = false;

    } else {
        $insertStmt = $pdo->prepare(
            "INSERT INTO incident_supports
             (incident_id, resident_id)
             VALUES (?, ?)"
        );

        $insertStmt->execute([$incidentId, $residentId]);
        $supported = true;
    }

    $countStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM incident_supports
         WHERE incident_id = ?"
    );

    $countStmt->execute([$incidentId]);
    $supportCount = (int) $countStmt->fetchColumn();

    $pdo->commit();

    $_SESSION["last_activity"] = time();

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