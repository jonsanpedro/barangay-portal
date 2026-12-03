
<?php

ob_start();

require_once __DIR__ . "/config/auth.php";

header("X-Content-Type-Options: nosniff");
header("Cache-Control: private, no-store, no-transform");

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    http_response_code(405);
    exit("Method not allowed.");
}

$contributionId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);

if (!$contributionId) {
    http_response_code(404);
    exit("Image not found.");
}

try {

    $stmt = $pdo->prepare(
        "SELECT c.evidence_path,
                c.moderation_status,
                i.map_approval_status
         FROM incident_public_contributions c
         INNER JOIN incidents i
             ON i.incident_id = c.incident_id
         WHERE c.contribution_id = ?
         LIMIT 1"
    );

    $stmt->execute([$contributionId]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$item || empty($item["evidence_path"])) {
        http_response_code(404);
        exit("Image not found.");
    }

    // Approved contributions are publicly accessible.
    $publicAllowed =
        $item["moderation_status"] === "Approved" &&
        $item["map_approval_status"] === "Approved";

    // Private evidence requires a valid admin session.
    if (!$publicAllowed) {
        requireRole("admin", false);
    }

    $path = str_replace(
        "\\",
        "/",
        (string) $item["evidence_path"]
    );

    if (!preg_match(
        '~^uploads/public_contributions/[a-f0-9]{32}\.(jpg|jpeg|png|webp)$~iD',
        $path
    )) {
        http_response_code(404);
        exit("Image not found.");
    }

    $directory = realpath(
        __DIR__ . "/uploads/public_contributions"
    );

    $originalPath = __DIR__ . "/" . $path;
    $file = realpath($originalPath);

    if (
        $directory === false ||
        $file === false ||
        is_link($originalPath) ||
        dirname($file) !== $directory ||
        !is_file($file) ||
        !is_readable($file)
    ) {
        http_response_code(404);
        exit("Image not found.");
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))
        ->file($file);

    $allowedTypes = [
        "image/jpeg",
        "image/png",
        "image/webp"
    ];

    $imageInfo = @getimagesize($file);

    if (
        !in_array($mime, $allowedTypes, true) ||
        $imageInfo === false ||
        ($imageInfo["mime"] ?? "") !== $mime
    ) {
        http_response_code(415);
        exit("Invalid image format.");
    }

    $handle = fopen($file, "rb");

    if ($handle === false) {
        http_response_code(500);
        exit("Unable to load image.");
    }

    session_write_close();

    while (ob_get_level() > 0) {
        if (!ob_end_clean()) {
            break;
        }
    }

    header("Content-Type: " . $mime);
    header("Content-Disposition: inline");
    header("X-Content-Type-Options: nosniff");
    header("Cache-Control: private, no-store, no-transform");

    fpassthru($handle);
    fclose($handle);

    exit;

} catch (Throwable $e) {

    error_log(
        "Public evidence access error: " .
        $e->getMessage()
    );

    http_response_code(500);
    exit("Unable to load image.");
}
