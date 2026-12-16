<?php
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit;
}

require_once __DIR__ . "/../config/config.php";

$raw = file_get_contents("php://input");
$data = json_decode($raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$id = trim($data["id"] ?? uniqid("task_"));
$userId = filter_var($data["user_id"] ?? 0, FILTER_VALIDATE_INT);
if ($userId <= 0) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Valid user_id is required"]);
    exit;
}
$docId = filter_var($data["document_id"] ?? null, FILTER_VALIDATE_INT);
$title = trim($data["title"] ?? "New Task");
$description = trim($data["description"] ?? "");
$dateTime = trim($data["date_time"] ?? $data["dateTime"] ?? "");
$priority = trim($data["priority"] ?? "Medium");
$status = trim($data["status"] ?? "pending");
$category = trim($data["category"] ?? "General");
$checklist = is_array($data["checklist"] ?? null) ? json_encode($data["checklist"]) : trim($data["checklist_json"] ?? "[]");

$stmt = $conn->prepare("
    INSERT INTO tasks (id, user_id, document_id, title, description, date_time, priority, status, category, checklist_json)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        title = VALUES(title),
        description = VALUES(description),
        date_time = VALUES(date_time),
        priority = VALUES(priority),
        status = VALUES(status),
        category = VALUES(category),
        checklist_json = VALUES(checklist_json)
");

$stmt->bind_param("siisssssss", $id, $userId, $docId, $title, $description, $dateTime, $priority, $status, $category, $checklist);

if ($stmt->execute()) {
    echo json_encode(["success" => true, "message" => "Task saved successfully", "task_id" => $id]);
} else {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to save task: " . $stmt->error]);
}

$stmt->close();
$conn->close();
