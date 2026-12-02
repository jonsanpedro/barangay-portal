<?php

require_once __DIR__ . "/../config/auth.php";

// Accept POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    http_response_code(405);
    exit("Method not allowed.");
}

// Check logged-in user
$userId = (int) ($_SESSION["user_id"] ?? 0);

if ($userId <= 0) {
    http_response_code(401);
    exit("Please log in.");
}

$userStmt = $pdo->prepare(
    "SELECT role FROM users
     WHERE user_id = ?
     AND account_status = 'active'
     LIMIT 1"
);

$userStmt->execute([$userId]);
$userRole = $userStmt->fetchColumn();

if (!in_array($userRole, ["resident", "admin"], true)) {
    http_response_code(403);
    exit("Access denied.");
}

$user = requireRole($userRole);

// CSRF validation
$token = $_POST["csrf_token"] ?? "";
$sessionToken = $_SESSION["incident_comment_csrf_token"] ?? "";

if (
    !is_string($token) ||
    !is_string($sessionToken) ||
    $sessionToken === "" ||
    !hash_equals($sessionToken, $token)
) {
    http_response_code(403);
    exit("Invalid security token.");
}

// Validate incident ID
$incidentId = filter_var(
    $_POST["incident_id"] ?? null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);

if (!$incidentId) {
    http_response_code(400);
    exit("Invalid incident ID.");
}

// Validate comment
$comment = $_POST["comment_text"] ?? "";

if (!is_string($comment)) {
    http_response_code(400);
    exit("Invalid comment.");
}

$comment = trim($comment);

if ($comment === "" || mb_strlen($comment) > 2000) {
    http_response_code(400);
    exit("Comment must contain 1 to 2000 characters.");
}

// Check incident access
if ($userRole === "resident") {

    $checkStmt = $pdo->prepare(
        "SELECT incident_id
         FROM incidents
         WHERE incident_id = ?
         AND resident_id = ?
         LIMIT 1"
    );

    $checkStmt->execute([$incidentId, $userId]);

} else {

    $checkStmt = $pdo->prepare(
        "SELECT incident_id
         FROM incidents
         WHERE incident_id = ?
         LIMIT 1"
    );

    $checkStmt->execute([$incidentId]);
}

if (!$checkStmt->fetchColumn()) {
    http_response_code(404);
    exit("Incident not found.");
}

$evidencePath = null;
$absolutePath = null;

try {

    // Validate optional evidence photo
    if (
        isset($_FILES["evidence"]) &&
        $_FILES["evidence"]["error"] !== UPLOAD_ERR_NO_FILE
    ) {

        $file = $_FILES["evidence"];

        if ($file["error"] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException("Photo upload failed.");
        }

        // Maximum photo size is 3 MB
        if ($file["size"] <= 0 || $file["size"] > 3 * 1024 * 1024) {
            throw new InvalidArgumentException("Maximum photo size is 3 MB.");
        }

        if (!is_uploaded_file($file["tmp_name"])) {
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

        // Save evidence photo
        $directory = __DIR__ . "/../uploads/incidents/";

        if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
            throw new RuntimeException("Unable to prepare upload directory.");
        }

        $filename = bin2hex(random_bytes(16)) . "." . $allowed[$mime];
        $absolutePath = $directory . $filename;

        if (!move_uploaded_file($file["tmp_name"], $absolutePath)) {
            throw new RuntimeException("Unable to save evidence photo.");
        }

        $evidencePath = "uploads/incidents/" . $filename;
    }

    // Save comment
    $insertStmt = $pdo->prepare(
        "INSERT INTO incident_comments
         (incident_id, user_id, comment_text, evidence_path)
         VALUES (?, ?, ?, ?)"
    );

    $insertStmt->execute([
        $incidentId,
        $userId,
        $comment,
        $evidencePath
    ]);

    // Return to incident details
    $destination = $userRole === "admin"
        ? "../admin_incident_details.php"
        : "../incident_details.php";

    header(
        "Location: " . $destination . "?id=" . $incidentId . "#comments",
        true,
        303
    );

    exit;

} catch (Throwable $e) {

    // Remove uploaded photo if saving failed
    if ($absolutePath !== null && is_file($absolutePath)) {
        unlink($absolutePath);
    }

    error_log("Incident comment error: " . $e->getMessage());

    if ($e instanceof InvalidArgumentException) {

        http_response_code(400);

        exit(
            htmlspecialchars(
                $e->getMessage(),
                ENT_QUOTES,
                "UTF-8"
            )
        );
    }

    http_response_code(500);
    exit("Unable to save comment.");
}