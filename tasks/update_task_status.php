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

$id = trim($data["id"] ?? $data["task_id"] ?? "");
$status = trim($data["status"] ?? "completed");

if ($id === "") {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "task_id is required"]);
    exit;
}

$stmt = $conn->prepare("UPDATE tasks SET status = ? WHERE id = ?");
$stmt->bind_param("ss", $status, $id);

if ($stmt->execute()) {
    echo json_encode(["success" => true, "message" => "Task status updated to {$status}"]);
} else {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Update failed: " . $stmt->error]);
}

$stmt->close();
$conn->close();
