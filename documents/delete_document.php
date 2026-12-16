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

$docId = filter_var($data["document_id"] ?? $data["id"] ?? 0, FILTER_VALIDATE_INT);
$userId = filter_var($data["user_id"] ?? 0, FILTER_VALIDATE_INT);
$docTitle = trim($data["document_title"] ?? "");

if ($docId > 0 && $userId > 0) {
    $taskCleanup = $conn->prepare("DELETE FROM tasks WHERE document_id = ? AND user_id = ?");
    if ($taskCleanup) {
        $taskCleanup->bind_param("ii", $docId, $userId);
        $taskCleanup->execute();
        $taskCleanup->close();
    }
    $stmt = $conn->prepare("DELETE FROM documents WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $docId, $userId);
} elseif ($docId > 0) {
    $taskCleanup = $conn->prepare("DELETE FROM tasks WHERE document_id = ?");
    if ($taskCleanup) {
        $taskCleanup->bind_param("i", $docId);
        $taskCleanup->execute();
        $taskCleanup->close();
    }
    $stmt = $conn->prepare("DELETE FROM documents WHERE id = ?");
    $stmt->bind_param("i", $docId);
} elseif ($userId > 0 && $docTitle !== "") {
    $stmt = $conn->prepare("DELETE FROM documents WHERE user_id = ? AND LOWER(document_title) = LOWER(?)");
    $stmt->bind_param("is", $userId, $docTitle);
} else {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Valid document_id or (user_id and document_title) is required"]);
    exit;
}

if ($stmt->execute()) {
    echo json_encode(["success" => true, "message" => "Document deleted successfully"]);
} else {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to delete: " . $stmt->error]);
}

$stmt->close();
$conn->close();
