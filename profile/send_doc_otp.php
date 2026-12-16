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
require_once __DIR__ . "/../config/sms_helper.php";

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
$userId = filter_var($data["user_id"] ?? 0, FILTER_VALIDATE_INT);

// If phone not explicitly provided, try fetching from user_id in profiles
if ($phone === "" && $userId > 0) {
    $uStmt = $conn->prepare("SELECT phone FROM profiles WHERE user_id = ? LIMIT 1");
    if ($uStmt) {
        $uStmt->bind_param("i", $userId);
        $uStmt->execute();
        $uRes = $uStmt->get_result();
        if ($row = $uRes->fetch_assoc()) {
            $phone = trim($row["phone"] ?? "");
        }
        $uStmt->close();
    }
}

if ($phone === "") {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Phone number is required to send verification OTP"
    ]);
    $conn->close();
    exit;
}

// Clean phone digits for storage
$cleanPhone = preg_replace('/[^0-9+]/', '', $phone);
if (strlen($cleanPhone) < 5) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Please enter a valid phone number"
    ]);
    $conn->close();
    exit;
}

// Generate secure 6-digit numeric OTP
try {
    $otp = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
} catch (Exception $e) {
    $otp = str_pad((string)rand(100000, 999999), 6, '0', STR_PAD_LEFT);
}

// Ensure otp_verifications table exists with index
$conn->query("CREATE TABLE IF NOT EXISTS otp_verifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    phone VARCHAR(30) NOT NULL,
    otp VARCHAR(10) NOT NULL,
    purpose VARCHAR(50) DEFAULT 'doc_protection',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_phone (phone)
)");

// Clear out old unverified OTPs for this phone to avoid clutter
$delOld = $conn->prepare("DELETE FROM otp_verifications WHERE phone = ? OR RIGHT(phone, 10) = RIGHT(?, 10)");
if ($delOld) {
    $delOld->bind_param("ss", $cleanPhone, $cleanPhone);
    $delOld->execute();
    $delOld->close();
}

// Insert fresh OTP record
$stmt = $conn->prepare("INSERT INTO otp_verifications (phone, otp, purpose) VALUES (?, ?, 'doc_protection')");
if ($stmt) {
    $stmt->bind_param("ss", $cleanPhone, $otp);
    $stmt->execute();
    $stmt->close();
}

// Dispatch SMS via SMS helper (Fast2SMS / Twilio / local notification)
$smsResult = send_sms_notification($cleanPhone, $otp, 'doc_protection');

http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Verification OTP sent successfully to {$phone}",
    "phone" => $phone,
    "clean_phone" => $cleanPhone,
    "otp" => $otp,
    "sms_delivered" => $smsResult["sent"],
    "sms_gateway" => $smsResult["gateway"],
    "sms_details" => $smsResult["details"],
    "expires_in_minutes" => 10
]);

$conn->close();
