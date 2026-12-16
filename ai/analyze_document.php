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
require_once __DIR__ . "/python_bridge.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Only POST requests are allowed"]);
    exit;
}

$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput, true);
if (!is_array($data)) {
    $data = $_POST;
}

$docText = trim($data["document_text"] ?? $data["raw_ocr_text"] ?? "");
$docTitle = trim($data["document_title"] ?? "Uploaded Document");
$docType = trim($data["doc_type"] ?? "");
$userId = filter_var($data["user_id"] ?? 0, FILTER_VALIDATE_INT);
$documentId = filter_var($data["document_id"] ?? 0, FILTER_VALIDATE_INT);

if ($docText === "") {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "document_text is required"]);
    exit;
}

$pyResult = call_python_ai([
    "mode" => "analyze_document",
    "document_title" => $docTitle,
    "document_text" => $docText,
    "doc_type" => $docType
]);

if (!is_array($pyResult) || empty($pyResult["success"])) {
    http_response_code(503);
    echo json_encode(["success" => false, "message" => "Document analysis AI engine unavailable"]);
    exit;
}

if ($userId > 0) {
    $resolvedType = (string)($pyResult["doc_type"] ?? "Notices");
    $confidence = (float)($pyResult["confidence"] ?? 0.5);
    $needsConf = !empty($pyResult["needs_confirmation"]) ? 1 : 0;
    $isSensitive = !empty($pyResult["is_sensitive"]) ? 1 : 0;
    $analysisJson = json_encode($pyResult["structured_insights"] ?? [], JSON_UNESCAPED_UNICODE);
    $evidenceJson = json_encode($pyResult["evidence_snippets"] ?? [], JSON_UNESCAPED_UNICODE);

    if ($documentId > 0) {
        $upd = $conn->prepare("UPDATE documents SET category = ?, simple_explanation = ?, primary_deadline = ? WHERE id = ? AND user_id = ?");
        if ($upd) {
            $summaryStr = (string)($pyResult["summary"] ?? "");
            $dlStr = (string)($pyResult["primary_deadline"] ?? "");
            $upd->bind_param("sssii", $resolvedType, $summaryStr, $dlStr, $documentId, $userId);
            $upd->execute();
            $upd->close();
        }
    }

    $docIdVal = $documentId > 0 ? $documentId : null;
    $ins = $conn->prepare("
        INSERT INTO document_insights
        (document_id, user_id, doc_type, classification_confidence, needs_confirmation, is_sensitive, analysis_json, evidence_json)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    if ($ins) {
        $ins->bind_param("iisdiiss", $docIdVal, $userId, $resolvedType, $confidence, $needsConf, $isSensitive, $analysisJson, $evidenceJson);
        $ins->execute();
        $pyResult["insight_id"] = (int)$conn->insert_id;
        $ins->close();
    }
}

$conn->close();
echo json_encode($pyResult, JSON_UNESCAPED_UNICODE);
