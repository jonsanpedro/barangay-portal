
<?php

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    http_response_code(405);

    echo json_encode([
        "success" => false,
        "message" => "Method not allowed."
    ]);

    exit;
}

try {
    require_once __DIR__ . "/../config/database.php";

    // Get active slideshow images
    $sql = "SELECT slide_id, image_path, image_title
            FROM homepage_slides
            WHERE is_active = 1
            ORDER BY display_order ASC, slide_id ASC";

    $stmt = $pdo->query($sql);
    $slides = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $results = [];

    foreach ($slides as $slide) {
        $path = $slide["image_path"];

        // Validate image path
        $pattern = '~^(images|uploads/slideshow)/[a-zA-Z0-9/_-]+\.(jpg|jpeg|png|webp)$~i';

        if (!is_string($path) || !preg_match($pattern, $path)) {
            continue;
        }

        if (!is_file(__DIR__ . "/../" . $path)) {
            continue;
        }

        $results[] = [
            "slide_id" => (int) $slide["slide_id"],
            "image_path" => $path,
            "image_title" => $slide["image_title"] ?? ""
        ];
    }

    echo json_encode([
        "success" => true,
        "slides" => $results
    ]);

} catch (Throwable $e) {
    error_log("Homepage slideshow error: " . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Unable to load slideshow images."
    ]);
}
