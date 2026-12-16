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

$raw = file_get_contents("php://input");
$data = json_decode($raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$reminders = $data["reminders"] ?? [];
$userId = filter_var($data["user_id"] ?? 0, FILTER_VALIDATE_INT);
if ($userId <= 0) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Valid user_id is required"]);
    exit;
}

if (is_array($reminders) && count($reminders) > 0) {
    $stmt = $conn->prepare("
        INSERT INTO reminders (id, user_id, task_id, title, scheduled_time, deadline, status, timing_preset, source_document)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            title = VALUES(title),
            scheduled_time = VALUES(scheduled_time),
            deadline = VALUES(deadline),
            status = VALUES(status),
            timing_preset = VALUES(timing_preset),
            source_document = VALUES(source_document)
    ");

    foreach ($reminders as $r) {
        $id = $r["id"] ?? uniqid("rem_");
        $taskId = $r["taskId"] ?? $r["task_id"] ?? "";
        $title = $r["title"] ?? "";
        $scheduledTime = $r["scheduledTime"] ?? $r["scheduled_time"] ?? "";
        $deadline = $r["deadline"] ?? "";
        $status = $r["status"] ?? "active";
        $preset = $r["timingPreset"] ?? $r["timing_preset"] ?? "1 day before (9:00 AM)";
        $source = $r["sourceDocument"] ?? $r["source_document"] ?? "Notice Document";

        $stmt->bind_param("sisssssss", $id, $userId, $taskId, $title, $scheduledTime, $deadline, $status, $preset, $source);
        $stmt->execute();
    }
    $stmt->close();
}

$conn->close();

echo json_encode(["success" => true, "message" => "Reminders synced successfully"]);
