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

$question = trim($data["question"] ?? "");
$docText = trim($data["document_text"] ?? $data["raw_ocr_text"] ?? "");
$docTitle = trim($data["document_title"] ?? "Document");

if ($question === "") {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "question is required"]);
    exit;
}

$pyResult = call_python_ai([
    "mode" => "ask_document",
    "question" => $question,
    "document_title" => $docTitle,
    "document_text" => $docText
]);

if (is_array($pyResult) && !empty($pyResult["success"])) {
    echo json_encode($pyResult, JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(503);
echo json_encode(["success" => false, "message" => "Document Q&A engine unavailable"]);
