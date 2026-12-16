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
    $raw = file_get_contents("php://input");
    $data = json_decode($raw, true);
    $userId = filter_var($data["user_id"] ?? 0, FILTER_VALIDATE_INT);
}

if ($userId <= 0) {
    echo json_encode([
        "success" => true,
        "count" => 0,
        "documents" => []
    ]);
    $conn->close();
    exit;
}

$stmt = $conn->prepare("
    SELECT id, user_id, document_title, category, simple_explanation, key_summary, 
           primary_deadline, days_remaining, issuing_authority, raw_ocr_text, 
           actions_json, file_path, is_locked, created_at
    FROM documents
    WHERE user_id = ?
    ORDER BY id DESC
");

$stmt->bind_param("i", $userId);
$stmt->execute();
$res = $stmt->get_result();

$docs = [];
while ($row = $res->fetch_assoc()) {
    $actions = json_decode($row["actions_json"], true);
    if (!is_array($actions)) {
        $actions = [];
    }
    $docs[] = [
        "id" => (int)$row["id"],
        "document_title" => $row["document_title"],
        "category" => $row["category"],
        "simple_explanation" => $row["simple_explanation"],
        "key_summary" => $row["key_summary"],
        "primary_deadline" => $row["primary_deadline"],
        "days_remaining" => $row["days_remaining"],
        "issuing_authority" => $row["issuing_authority"],
        "raw_ocr_text" => $row["raw_ocr_text"],
        "actions" => $actions,
        "file_path" => $row["file_path"],
        "is_locked" => (bool)$row["is_locked"],
        "created_at" => $row["created_at"]
    ];
}

$stmt->close();
$conn->close();

echo json_encode([
    "success" => true,
    "count" => count($docs),
    "documents" => $docs
]);
