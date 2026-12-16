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
require_once __DIR__ . "/../ai/python_bridge.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Only POST requests are allowed"]);
    exit;
}

$rawInput = file_get_contents("php://input");
$jsonData = json_decode($rawInput, true);
$data = is_array($jsonData) ? $jsonData : $_POST;

$userId = filter_var($data["user_id"] ?? 0, FILTER_VALIDATE_INT);
if ($userId <= 0) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Valid user_id is required"]);
    exit;
}

$docTitle = trim($data["document_title"] ?? "Uploaded Document");
$clientOcrText = trim($data["raw_ocr_text"] ?? $data["document_text"] ?? "");
$relativeFilePath = "";
$absFilePath = "";
$fileSize = 0;
$mimeType = "";
$ocrEngine = "client-ocr";

if (!empty($_FILES["file"]) && $_FILES["file"]["error"] === UPLOAD_ERR_OK) {
    $file = $_FILES["file"];
    $maxBytes = 15 * 1024 * 1024;
    if ($file["size"] > $maxBytes) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "File exceeds 15 MB limit"]);
        exit;
    }

    $ext = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
    $allowed = ["pdf", "png", "jpg", "jpeg", "webp", "txt"];
    if (!in_array($ext, $allowed, true)) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Unsupported file type. Allowed: pdf, png, jpg, jpeg, webp, txt"]);
        exit;
    }

    if ($docTitle === "Uploaded Document" && !empty($file["name"])) {
        $docTitle = pathinfo($file["name"], PATHINFO_FILENAME);
    }

    $uploadDir = __DIR__ . "/../uploads/documents/" . $userId;
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $safeName = time() . "_" . preg_replace("/[^a-zA-Z0-9._-]/", "_", basename($file["name"]));
    $absFilePath = $uploadDir . "/" . $safeName;
    if (!move_uploaded_file($file["tmp_name"], $absFilePath)) {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Failed to store uploaded file"]);
        exit;
    }

    $relativeFilePath = "uploads/documents/" . $userId . "/" . $safeName;
    $fileSize = (int)$file["size"];
    $mimeType = (string)($file["type"] ?? mime_content_type($absFilePath) ?? "");

    $ocrRes = call_python_ai([
        "mode" => "ocr",
        "file_path" => $absFilePath
    ]);
    if (is_array($ocrRes) && !empty($ocrRes["extracted_text"])) {
        $serverText = trim((string)$ocrRes["extracted_text"]);
        if ($serverText !== "") {
            $clientOcrText = $serverText;
            $ocrEngine = (string)($ocrRes["ocr_engine"] ?? "server-ocr");
        }
    }
}

$classifyRes = call_python_ai([
    "mode" => "classify",
    "document_title" => $docTitle,
    "document_text" => $clientOcrText
]);

$docType = is_array($classifyRes) ? ($classifyRes["doc_type"] ?? "Notices") : "Notices";
$confidence = is_array($classifyRes) ? (float)($classifyRes["confidence"] ?? 0.5) : 0.5;
$needsConfirm = is_array($classifyRes) && !empty($classifyRes["needs_confirmation"]) ? 1 : 0;
$isSensitive = is_array($classifyRes) && !empty($classifyRes["is_sensitive"]) ? 1 : 0;

$stmtDoc = $conn->prepare("
    INSERT INTO documents
    (user_id, document_title, category, simple_explanation, key_summary, primary_deadline, days_remaining, issuing_authority, raw_ocr_text, actions_json, file_path, is_locked, expiry_date)
    VALUES (?, ?, ?, '', '', '', '', '', ?, '[]', ?, ?, '')
");
if (!$stmtDoc) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database error: " . $conn->error]);
    exit;
}

$stmtDoc->bind_param("issssi", $userId, $docTitle, $docType, $clientOcrText, $relativeFilePath, $isSensitive);
if (!$stmtDoc->execute()) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to save document: " . $stmtDoc->error]);
    $stmtDoc->close();
    exit;
}
$documentId = (int)$conn->insert_id;
$stmtDoc->close();

$insightId = 0;
$stmtIns = $conn->prepare("
    INSERT INTO document_insights
    (document_id, user_id, doc_type, classification_confidence, needs_confirmation, is_sensitive, file_path, file_size, mime_type)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
");
if ($stmtIns) {
    $stmtIns->bind_param("iisdiisis", $documentId, $userId, $docType, $confidence, $needsConfirm, $isSensitive, $relativeFilePath, $fileSize, $mimeType);
    if ($stmtIns->execute()) {
        $insightId = (int)$conn->insert_id;
    }
    $stmtIns->close();
}

$conn->close();

echo json_encode([
    "success" => true,
    "message" => "Document uploaded and processed",
    "document_id" => $documentId,
    "insight_id" => $insightId,
    "document_title" => $docTitle,
    "file_path" => $relativeFilePath,
    "ocr_engine" => $ocrEngine,
    "extracted_text" => $clientOcrText,
    "classification" => $classifyRes ?: [
        "doc_type" => $docType,
        "confidence" => $confidence,
        "needs_confirmation" => (bool)$needsConfirm,
        "is_sensitive" => (bool)$isSensitive
    ]
], JSON_UNESCAPED_UNICODE);
