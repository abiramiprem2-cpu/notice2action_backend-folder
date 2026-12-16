<?php
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit;
}

require_once __DIR__ . "/../config/config.php";

$userId = filter_var($_GET["user_id"] ?? $_POST["user_id"] ?? 0, FILTER_VALIDATE_INT);

if ($userId <= 0) {
    echo json_encode(["success" => true, "count" => 0, "tasks" => []]);
    $conn->close();
    exit;
}

$stmt = $conn->prepare("
    SELECT id, user_id, document_id, title, description, date_time, priority, status, category, checklist_json, created_at
    FROM tasks
    WHERE user_id = ?
    ORDER BY created_at DESC
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$res = $stmt->get_result();

$tasks = [];
while ($row = $res->fetch_assoc()) {
    $checklist = json_decode($row["checklist_json"], true);
    if (!is_array($checklist)) $checklist = [];
    $tasks[] = [
        "id" => $row["id"],
        "title" => $row["title"],
        "description" => $row["description"],
        "dateTime" => $row["date_time"],
        "priority" => $row["priority"],
        "status" => $row["status"],
        "category" => $row["category"],
        "checklist" => $checklist,
        "created_at" => $row["created_at"]
    ];
}

$stmt->close();
$conn->close();

echo json_encode(["success" => true, "count" => count($tasks), "tasks" => $tasks]);
