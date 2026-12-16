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
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Valid user_id is required"]);
    $conn->close();
    exit;
}

$byCategory = [];
$stmtCat = $conn->prepare("SELECT category, COUNT(*) AS cnt FROM documents WHERE user_id = ? GROUP BY category ORDER BY cnt DESC");
if ($stmtCat) {
    $stmtCat->bind_param("i", $userId);
    $stmtCat->execute();
    $res = $stmtCat->get_result();
    while ($row = $res->fetch_assoc()) {
        $byCategory[] = [
            "category" => $row["category"] ?: "General",
            "count" => (int)$row["cnt"]
        ];
    }
    $stmtCat->close();
}

$totalDocs = 0;
$lockedDocs = 0;
$stmtTotals = $conn->prepare("SELECT COUNT(*) AS total_docs, SUM(CASE WHEN is_locked = 1 THEN 1 ELSE 0 END) AS locked_docs FROM documents WHERE user_id = ?");
if ($stmtTotals) {
    $stmtTotals->bind_param("i", $userId);
    $stmtTotals->execute();
    $row = $stmtTotals->get_result()->fetch_assoc();
    if ($row) {
        $totalDocs = (int)$row["total_docs"];
        $lockedDocs = (int)($row["locked_docs"] ?? 0);
    }
    $stmtTotals->close();
}

$totalTasks = 0;
$completedTasks = 0;
$stmtTasks = $conn->prepare("SELECT COUNT(*) AS total_tasks, SUM(CASE WHEN is_completed = 1 THEN 1 ELSE 0 END) AS completed_tasks FROM tasks WHERE user_id = ?");
if ($stmtTasks) {
    $stmtTasks->bind_param("i", $userId);
    $stmtTasks->execute();
    $row = $stmtTasks->get_result()->fetch_assoc();
    if ($row) {
        $totalTasks = (int)$row["total_tasks"];
        $completedTasks = (int)($row["completed_tasks"] ?? 0);
    }
    $stmtTasks->close();
}

$recentInsights = [];
$stmtIns = $conn->prepare("SELECT id, document_id, doc_type, classification_confidence, is_sensitive, created_at FROM document_insights WHERE user_id = ? ORDER BY id DESC LIMIT 10");
if ($stmtIns) {
    $stmtIns->bind_param("i", $userId);
    $stmtIns->execute();
    $res = $stmtIns->get_result();
    while ($row = $res->fetch_assoc()) {
        $recentInsights[] = [
            "id" => (int)$row["id"],
            "document_id" => $row["document_id"] ? (int)$row["document_id"] : null,
            "doc_type" => $row["doc_type"],
            "confidence" => (float)$row["classification_confidence"],
            "is_sensitive" => (bool)$row["is_sensitive"],
            "created_at" => $row["created_at"]
        ];
    }
    $stmtIns->close();
}

$conn->close();

echo json_encode([
    "success" => true,
    "user_id" => $userId,
    "total_documents" => $totalDocs,
    "sensitive_or_locked_documents" => $lockedDocs,
    "total_tasks" => $totalTasks,
    "completed_tasks" => $completedTasks,
    "completion_rate" => $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100, 1) : 0.0,
    "documents_by_category" => $byCategory,
    "recent_insights" => $recentInsights
], JSON_UNESCAPED_UNICODE);
