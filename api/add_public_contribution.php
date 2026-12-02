<?php

require_once __DIR__ . "/../config/auth.php";

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

function sendResponse(int $status, string $message): void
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
    sendResponse(405, "Method not allowed.");
}

// Resident authentication
$user = requireRole("resident");
$userId = (int) $user["user_id"];

// CSRF validation
$token = $_POST["csrf_token"] ?? "";
$sessionToken = $_SESSION["public_contribution_csrf_token"] ?? "";

if (
    !is_string($token) ||
    !is_string($sessionToken) ||
    $sessionToken === "" ||
    !hash_equals($sessionToken, $token)
) {
    sendResponse(403, "Invalid security token.");
}

// Validate incident ID
$incidentId = filter_var(
    $_POST["incident_id"] ?? null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);

if (!$incidentId) {
    sendResponse(400, "Invalid incident ID.");
}

// Validate comment
$comment = $_POST["comment_text"] ?? "";

if (!is_string($comment)) {
    sendResponse(400, "Invalid comment.");
}

$comment = trim($comment);

if ($comment === "" || mb_strlen($comment) > 2000) {
    sendResponse(400, "Comment must contain 1 to 2000 characters.");
}

$evidencePath = null;
$absolutePath = null;

try {

    // Check if the incident is publicly available
    $checkStmt = $pdo->prepare(
        "SELECT incident_id
         FROM incidents
         WHERE incident_id = ?
         AND map_approval_status = 'Approved'
         LIMIT 1"
    );

    $checkStmt->execute([$incidentId]);

    if (!$checkStmt->fetchColumn()) {
        sendResponse(404, "Incident not found or not publicly available.");
    }

    // Validate optional evidence photo
    if (isset($_FILES["evidence"])) {

        $file = $_FILES["evidence"];

        if (
            !is_array($file) ||
            !isset($file["error"]) ||
            !is_int($file["error"])
        ) {
            throw new InvalidArgumentException("Invalid upload.");
        }

        if ($file["error"] !== UPLOAD_ERR_NO_FILE) {

            if ($file["error"] !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException("Photo upload failed.");
            }

            // Maximum photo size is 3 MB
            if (
                !isset($file["size"]) ||
                !is_int($file["size"]) ||
                $file["size"] <= 0 ||
                $file["size"] > 3 * 1024 * 1024
            ) {
                throw new InvalidArgumentException("Maximum photo size is 3 MB.");
            }

            if (
                !isset($file["tmp_name"]) ||
                !is_string($file["tmp_name"]) ||
                !is_uploaded_file($file["tmp_name"])
            ) {
                throw new InvalidArgumentException("Invalid uploaded file.");
            }

            $imageInfo = @getimagesize($file["tmp_name"]);

            if ($imageInfo === false) {
                throw new InvalidArgumentException("Please upload a valid image.");
            }

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file["tmp_name"]);

            $allowed = [
                "image/jpeg" => "jpg",
                "image/png" => "png",
                "image/webp" => "webp"
            ];

            if (
                !isset($allowed[$mime]) ||
                $imageInfo["mime"] !== $mime
            ) {
                throw new InvalidArgumentException(
                    "Only JPG, PNG, and WebP images are allowed."
                );
            }

            // Save public evidence photo
            $directory = __DIR__ . "/../uploads/public_contributions/";

            if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
                throw new RuntimeException("Unable to prepare upload directory.");
            }

            $filename = bin2hex(random_bytes(16)) . "." . $allowed[$mime];
            $absolutePath = $directory . $filename;

            if (!move_uploaded_file($file["tmp_name"], $absolutePath)) {
                throw new RuntimeException("Unable to save evidence photo.");
            }

            $evidencePath = "uploads/public_contributions/" . $filename;
        }
    }

    // Save public contribution
    $insertStmt = $pdo->prepare(
        "INSERT INTO incident_public_contributions
         (incident_id, user_id, comment_text, evidence_path)
         VALUES (?, ?, ?, ?)"
    );

    $insertStmt->execute([
        $incidentId,
        $userId,
        $comment,
        $evidencePath
    ]);

    sendResponse(201, "Community contribution submitted successfully.");

} catch (Throwable $e) {

    // Remove photo if saving failed
    if ($absolutePath !== null && is_file($absolutePath)) {
        unlink($absolutePath);
    }

    error_log("Public contribution error: " . $e->getMessage());

    if ($e instanceof InvalidArgumentException) {
        sendResponse(400, $e->getMessage());
    }

    sendResponse(500, "Unable to save contribution.");
}