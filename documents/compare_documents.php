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
$data = json_decode($rawInput, true);
if (!is_array($data)) {
    $data = $_POST;
}

$userId = filter_var($data["user_id"] ?? 0, FILTER_VALIDATE_INT);
$docIdA = filter_var($data["doc_id_a"] ?? 0, FILTER_VALIDATE_INT);
$docIdB = filter_var($data["doc_id_b"] ?? 0, FILTER_VALIDATE_INT);

$docA = $data["doc_a"] ?? null;
$docB = $data["doc_b"] ?? null;

if ($docIdA > 0 && $docIdB > 0) {
    if ($userId <= 0) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Valid user_id is required when comparing saved documents"]);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, document_title, category, raw_ocr_text FROM documents WHERE id IN (?, ?) AND user_id = ?");
    $stmt->bind_param("iii", $docIdA, $docIdB, $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    while ($r = $res->fetch_assoc()) {
        $rows[(int)$r["id"]] = $r;
    }
    $stmt->close();

    if (empty($rows[$docIdA]) || empty($rows[$docIdB])) {
        http_response_code(404);
        echo json_encode(["success" => false, "message" => "One or both documents were not found for this user"]);
        $conn->close();
        exit;
    }

    $docA = [
        "title" => $rows[$docIdA]["document_title"],
        "doc_type" => $rows[$docIdA]["category"],
        "text" => $rows[$docIdA]["raw_ocr_text"]
    ];
    $docB = [
        "title" => $rows[$docIdB]["document_title"],
        "doc_type" => $rows[$docIdB]["category"],
        "text" => $rows[$docIdB]["raw_ocr_text"]
    ];
}

if (!is_array($docA) || !is_array($docB)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Provide (user_id, doc_id_a, doc_id_b) or (doc_a, doc_b)"]);
    $conn->close();
    exit;
}

$pyResult = call_python_ai([
    "mode" => "compare",
    "doc_a" => $docA,
    "doc_b" => $docB
]);

$conn->close();

if (is_array($pyResult) && !empty($pyResult["success"])) {
    echo json_encode($pyResult, JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(503);
echo json_encode(["success" => false, "message" => "Comparison AI engine unavailable"]);
