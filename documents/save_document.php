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

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Only POST requests allowed"]);
    exit;
}

$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput, true);
if (!is_array($data)) {
    $data = $_POST;
}

$userId = filter_var($data["user_id"] ?? 0, FILTER_VALIDATE_INT);
$title = trim($data["document_title"] ?? $data["title"] ?? "Notice Document");
$category = trim($data["category"] ?? "General");
$explanation = trim($data["simple_explanation"] ?? "");
$summary = trim($data["key_summary"] ?? "");
$deadline = trim($data["primary_deadline"] ?? "");
$daysRemaining = trim($data["days_remaining"] ?? "");
$authority = trim($data["issuing_authority"] ?? "");
$rawOcr = trim($data["raw_ocr_text"] ?? "");
$actionsJson = is_array($data["actions"] ?? null) ? json_encode($data["actions"]) : trim($data["actions_json"] ?? "[]");
$filePath = trim($data["file_path"] ?? "");
$isLocked = !empty($data["is_locked"]) ? 1 : 0;
$expiryDate = trim($data["expiry_date"] ?? "");

if ($userId <= 0) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Valid user_id is required"]);
    exit;
}

$stmt = $conn->prepare("
    INSERT INTO documents 
    (user_id, document_title, category, simple_explanation, key_summary, primary_deadline, days_remaining, issuing_authority, raw_ocr_text, actions_json, file_path, is_locked, expiry_date)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

if (!$stmt) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database error: " . $conn->error]);
    exit;
}

$stmt->bind_param("issssssssssis", $userId, $title, $category, $explanation, $summary, $deadline, $daysRemaining, $authority, $rawOcr, $actionsJson, $filePath, $isLocked, $expiryDate);

if ($stmt->execute()) {
    $docId = (int)$conn->insert_id;
    echo json_encode([
        "success" => true,
        "message" => "Document saved successfully",
        "document_id" => $docId
    ]);
} else {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to save document: " . $stmt->error]);
}

$stmt->close();
$conn->close();
