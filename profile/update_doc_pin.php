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
    echo json_encode([
        "success" => false,
        "message" => "Only POST requests are allowed"
    ]);
    exit;
}

$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput, true);
if (!is_array($data)) {
    $data = $_POST;
}

$userId = filter_var($data["user_id"] ?? 0, FILTER_VALIDATE_INT);
$docPin = trim($data["document_pin"] ?? $data["doc_pin"] ?? $data["password"] ?? "");
$phone = trim($data["phone"] ?? "");

if ($docPin === "") {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "New Document Protection Password / PIN is required"
    ]);
    $conn->close();
    exit;
}

if (strlen($docPin) < 4) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Password must be at least 4 characters/digits"
    ]);
    $conn->close();
    exit;
}

// Make sure doc_pin column exists
$conn->query("ALTER TABLE profiles ADD COLUMN IF NOT EXISTS doc_pin VARCHAR(255) DEFAULT '1234'");

$updated = false;

if ($userId > 0) {
    // Check if profile exists
    $c = $conn->prepare("SELECT user_id FROM profiles WHERE user_id = ?");
    $c->bind_param("i", $userId);
    $c->execute();
    $hasProfile = $c->get_result()->num_rows > 0;
    $c->close();

    if ($hasProfile) {
        if (!empty($phone)) {
            $stmt = $conn->prepare("UPDATE profiles SET doc_pin = ?, phone = ? WHERE user_id = ?");
            $stmt->bind_param("ssi", $docPin, $phone, $userId);
        } else {
            $stmt = $conn->prepare("UPDATE profiles SET doc_pin = ? WHERE user_id = ?");
            $stmt->bind_param("si", $docPin, $userId);
        }
        $updated = $stmt->execute();
        $stmt->close();
    } else {
        $stmt = $conn->prepare("INSERT INTO profiles (user_id, doc_pin, phone) VALUES (?, ?, ?)");
        $stmt->bind_param("iss", $userId, $docPin, $phone);
        $updated = $stmt->execute();
        $stmt->close();
    }
} else if ($phone !== "") {
    $stmt = $conn->prepare("UPDATE profiles SET doc_pin = ? WHERE phone = ? OR RIGHT(phone, 10) = RIGHT(?, 10)");
    $stmt->bind_param("sss", $docPin, $phone, $phone);
    $updated = $stmt->execute();
    $stmt->close();
}

http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Document protection password updated successfully"
]);

$conn->close();
