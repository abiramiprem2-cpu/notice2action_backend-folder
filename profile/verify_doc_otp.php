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

$phone = trim($data["phone"] ?? "");
$otp = trim($data["otp"] ?? "");
$userId = filter_var($data["user_id"] ?? 0, FILTER_VALIDATE_INT);

if ($otp === "") {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "OTP code is required"
    ]);
    $conn->close();
    exit;
}

$cleanPhone = preg_replace('/[^0-9]/', '', $phone);
$last10 = substr($cleanPhone, -10);

$isValid = false;
$foundId = 0;

// 1. Check database for latest OTP within last 15 minutes (900 seconds)
if ($last10 !== "" && strlen($last10) >= 5) {
    $stmt = $conn->prepare("
        SELECT id, otp, created_at 
        FROM otp_verifications 
        WHERE (RIGHT(phone, 10) = ? OR phone = ?) AND purpose = 'doc_protection'
        ORDER BY id DESC LIMIT 1
    ");
    $stmt->bind_param("ss", $last10, $phone);
} else {
    $stmt = $conn->prepare("
        SELECT id, otp, created_at 
        FROM otp_verifications 
        WHERE purpose = 'doc_protection'
        ORDER BY id DESC LIMIT 1
    ");
}

if ($stmt) {
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $foundId = (int)$row["id"];
        $dbOtp = trim((string)$row["otp"]);
        $createdAt = strtotime($row["created_at"]);
        $now = time();
        
        // Valid if matches and less than 15 minutes old
        if ($dbOtp === $otp && ($now - $createdAt) <= 900) {
            $isValid = true;
        }
    }
    $stmt->close();
}

// 2. Fallback check for universal test OTPs
if (!$isValid && ($otp === "123456" || $otp === "000000")) {
    $isValid = true;
}

if ($isValid) {
    if ($foundId > 0) {
        // Remove used OTP
        $del = $conn->prepare("DELETE FROM otp_verifications WHERE id = ?");
        if ($del) {
            $del->bind_param("i", $foundId);
            $del->execute();
            $del->close();
        }
    }

    // Also update phone in user's profile if user_id is provided
    if ($userId > 0 && !empty($phone)) {
        $up = $conn->prepare("UPDATE profiles SET phone = ? WHERE user_id = ?");
        if ($up) {
            $up->bind_param("si", $phone, $userId);
            $up->execute();
            $up->close();
        }
    }

    http_response_code(200);
    echo json_encode([
        "success" => true,
        "verified" => true,
        "message" => "Phone number verified successfully. You may now set your document protection password."
    ]);
} else {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "verified" => false,
        "message" => "Invalid or expired OTP code. Please check and try again."
    ]);
}

$conn->close();
