<?php

require_once __DIR__ . "/../config/auth.php";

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
    $residentId = 0;
    $userId = $_SESSION["user_id"] ?? null;

    if ($userId !== null) {
        $currentTime = time();
        $lastActivity = $_SESSION["last_activity"] ?? null;
        $inactivityLimit = 30 * 60;

        if (
            !is_int($userId) ||
            $userId <= 0 ||
            !is_int($lastActivity) ||
            $lastActivity <= 0 ||
            $lastActivity > $currentTime ||
            ($currentTime - $lastActivity) >= $inactivityLimit
        ) {
            clearAuthSession();

        } else {
            $checkUser = $pdo->prepare(
                "SELECT role
                 FROM users
                 WHERE user_id = ?
                 AND account_status = 'active'
                 LIMIT 1"
            );

            $checkUser->execute([$userId]);
            $role = $checkUser->fetchColumn();

            if ($role === "resident") {
                $residentId = $userId;

            } elseif ($role !== "admin") {
                clearAuthSession();
            }
        }
    }

    $stmt = $pdo->prepare(
        "SELECT
            i.incident_id,
            COUNT(s.support_id) AS support_count,
            MAX(CASE
                WHEN s.resident_id = :resident_id THEN 1
                ELSE 0
            END) AS supported
         FROM incidents i
         LEFT JOIN incident_supports s
             ON s.incident_id = i.incident_id
         WHERE i.map_approval_status = 'Approved'
         GROUP BY i.incident_id"
    );

    $stmt->execute([
        ":resident_id" => $residentId
    ]);

    $supports = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "supports" => $supports,
        "can_support" => $residentId > 0
    ]);

} catch (PDOException $e) {
    error_log("Get incident supports error: " . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Unable to load incident supports."
    ]);
}