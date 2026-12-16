<?php
// Enable CORS for mobile apps and Postman/web clients
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");

// Handle preflight OPTIONS request
if (isset($_SERVER["REQUEST_METHOD"]) && $_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit;
}

$host = "localhost";
$dbname = "notice2action";
$username = "root";
$password = "";

$conn = new mysqli($host, $username, $password, $dbname);

if ($conn->connect_error) {
    http_response_code(500);
    header("Content-Type: application/json");
    echo json_encode([
        "success" => false,
        "message" => "Database connection failed"
    ]);
    exit;
}

$conn->set_charset("utf8mb4");

// -------------------------------------------------------------
// SMS Gateway Configuration (Optional - for live cellular SMS)
// -------------------------------------------------------------
// For India (+91): Fast2SMS (https://www.fast2sms.com)
// Paste your Fast2SMS API key below to send real cellular SMS messages:
if (!defined("FAST2SMS_API_KEY")) {
    define("FAST2SMS_API_KEY", "");
}

// For Global/India: Twilio (https://www.twilio.com)
if (!defined("TWILIO_ACCOUNT_SID")) {
    define("TWILIO_ACCOUNT_SID", "");
}
if (!defined("TWILIO_AUTH_TOKEN")) {
    define("TWILIO_AUTH_TOKEN", "");
}
if (!defined("TWILIO_PHONE_NUMBER")) {
    define("TWILIO_PHONE_NUMBER", "");
}
