<?php

require_once __DIR__ . "/../config/auth.php";

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");

    respond(405, [
        "success" => false,
        "message" => "Method not allowed."
    ]);
}

$userId = $_SESSION["user_id"] ?? null;

if (!is_int($userId) || $userId <= 0) {
    respond(401, [
        "success" => false,
        "message" => "Authentication required."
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

    respond(401, [
        "success" => false,
        "message" => "Session expired. Please log in again."
    ]);
}

try {
    $userStmt = $pdo->prepare(
        "SELECT role
         FROM users
         WHERE user_id = ?
         AND account_status = 'active'
         LIMIT 1"
    );

    $userStmt->execute([$userId]);
    $role = $userStmt->fetchColumn();

    if (!in_array($role, ["resident", "admin"], true)) {
        clearAuthSession();

        respond(403, [
            "success" => false,
            "message" => "Access denied."
        ]);
    }

    $incidentId = filter_input(
        INPUT_GET,
        "incident_id",
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );

    if (!$incidentId) {
        respond(400, [
            "success" => false,
            "message" => "Invalid incident ID."
        ]);
    }

    if ($role === "resident") {
        $incidentStmt = $pdo->prepare(
            "SELECT incident_id
             FROM incidents
             WHERE incident_id = ?
             AND resident_id = ?
             LIMIT 1"
        );

        $incidentStmt->execute([$incidentId, $userId]);

    } else {
        $incidentStmt = $pdo->prepare(
            "SELECT incident_id
             FROM incidents
             WHERE incident_id = ?
             LIMIT 1"
        );

        $incidentStmt->execute([$incidentId]);
    }

    if (!$incidentStmt->fetchColumn()) {
        respond(404, [
            "success" => false,
            "message" => "Incident not found."
        ]);
    }

    $stmt = $pdo->prepare(
        "SELECT
            c.comment_id,
            c.comment_text,
            c.evidence_path,
            c.created_at,
            c.user_id,
            u.first_name,
            u.last_name,
            u.role
         FROM incident_comments c
         INNER JOIN users u
             ON c.user_id = u.user_id
         WHERE c.incident_id = ?
         ORDER BY c.created_at ASC, c.comment_id ASC"
    );

    $stmt->execute([$incidentId]);

    $messages = [];
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        $path = $row["evidence_path"];
        $safePath = null;

        if (
            is_string($path) &&
            preg_match(
                '~^uploads/incidents/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$~iD',
                $path
            )
        ) {
            $safePath = $path;
        }

        $isAdmin = $row["role"] === "admin";

        $author = $isAdmin
            ? "Barangay Administrator"
            : $row["first_name"] . " " . $row["last_name"];

        $messages[] = [
            "comment_id" => (int) $row["comment_id"],
            "comment_text" => $row["comment_text"],
            "evidence_path" => $safePath,
            "created_at" => $row["created_at"],
            "author" => $author,
            "is_admin" => $isAdmin,
            "is_mine" => (int) $row["user_id"] === $userId
        ];
    }

    respond(200, [
        "success" => true,
        "messages" => $messages
    ]);

} catch (Throwable $e) {
    error_log("Incident messaging error: " . $e->getMessage());

    respond(500, [
        "success" => false,
        "message" => "Unable to load messages."
    ]);
}