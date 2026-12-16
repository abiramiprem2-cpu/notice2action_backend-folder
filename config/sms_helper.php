<?php
/**
 * Notice2Action SMS Gateway Helper
 * Supports Fast2SMS, Twilio, 2Factor, and local development fallback with logging.
 */

require_once __DIR__ . "/config.php";

// Default Gateway Configurations (can be overridden in config.php or environment variables)
if (!defined("FAST2SMS_API_KEY")) {
    define("FAST2SMS_API_KEY", getenv("FAST2SMS_API_KEY") ?: "");
}
if (!defined("TWILIO_ACCOUNT_SID")) {
    define("TWILIO_ACCOUNT_SID", getenv("TWILIO_ACCOUNT_SID") ?: "");
}
if (!defined("TWILIO_AUTH_TOKEN")) {
    define("TWILIO_AUTH_TOKEN", getenv("TWILIO_AUTH_TOKEN") ?: "");
}
if (!defined("TWILIO_PHONE_NUMBER")) {
    define("TWILIO_PHONE_NUMBER", getenv("TWILIO_PHONE_NUMBER") ?: "");
}

/**
 * Send SMS verification OTP to the target phone number.
 * 
 * @param string $phone Target phone number (e.g. +916379195158 or 6379195158)
 * @param string $otp 6-digit numeric OTP
 * @param string $purpose Context/purpose for verification
 * @return array Result of SMS dispatch
 */
function send_sms_notification($phone, $otp, $purpose = 'doc_protection') {
    $rawDigits = preg_replace('/[^0-9]/', '', $phone);
    $tenDigit = substr($rawDigits, -10);
    $e164 = str_starts_with($phone, '+') ? $phone : (strlen($rawDigits) === 10 ? "+91" . $rawDigits : "+" . $rawDigits);

    $message = "Notice2Action Security: Your OTP verification code is {$otp}. Valid for 10 minutes. Do not share this OTP.";

    $gatewayUsed = "in_app_notification";
    $isSent = false;
    $details = "Logged locally and passed to Android notification shade";

    // 1. Try Fast2SMS (Preferred for Indian mobile numbers)
    if (!empty(FAST2SMS_API_KEY) && strlen($tenDigit) === 10) {
        $ch = curl_init();
        $payload = json_encode([
            "route" => "otp",
            "variables_values" => (string)$otp,
            "numbers" => $tenDigit
        ]);
        curl_setopt_array($ch, [
            CURLOPT_URL => "https://www.fast2sms.com/dev/bulkV2",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => "POST",
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => [
                "authorization: " . FAST2SMS_API_KEY,
                "Content-Type: application/json"
            ],
            CURLOPT_TIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => false
        ]);
        $response = curl_exec($ch);
        $err = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!$err && $httpCode >= 200 && $httpCode < 300) {
            $isSent = true;
            $gatewayUsed = "fast2sms";
            $details = "Delivered via Fast2SMS API to {$tenDigit}";
        } else {
            $details = "Fast2SMS attempt failed (HTTP {$httpCode}: " . ($err ?: $response) . ")";
        }
    }

    // 2. Try Twilio if Fast2SMS was not sent and Twilio credentials exist
    if (!$isSent && !empty(TWILIO_ACCOUNT_SID) && !empty(TWILIO_AUTH_TOKEN) && !empty(TWILIO_PHONE_NUMBER)) {
        $url = "https://api.twilio.com/2010-04-01/Accounts/" . TWILIO_ACCOUNT_SID . "/Messages.json";
        $data = [
            "To" => $e164,
            "From" => TWILIO_PHONE_NUMBER,
            "Body" => $message
        ];

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($data),
            CURLOPT_USERPWD => TWILIO_ACCOUNT_SID . ":" . TWILIO_AUTH_TOKEN,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => false
        ]);
        $response = curl_exec($ch);
        $err = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!$err && ($httpCode === 200 || $httpCode === 201)) {
            $isSent = true;
            $gatewayUsed = "twilio";
            $details = "Delivered via Twilio SMS to {$e164}";
        } else {
            $details = "Twilio attempt failed (HTTP {$httpCode}: " . ($err ?: $response) . ")";
        }
    }

    // Ensure logs directory exists
    $logDir = dirname(__DIR__) . "/logs";
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0777, true);
    }

    // Log the SMS dispatch event
    $logEntry = sprintf(
        "[%s] Phone: %s (10-digit: %s) | OTP: %s | Purpose: %s | Gateway: %s | Sent: %s | Details: %s\n",
        date("Y-m-d H:i:s"),
        $phone,
        $tenDigit,
        $otp,
        $purpose,
        $gatewayUsed,
        $isSent ? "YES" : "NO (In-App Delivered)",
        $details
    );
    @file_put_contents($logDir . "/sms_history.log", $logEntry, FILE_APPEND);

    // Save latest OTP snapshot for instant debugging/verification
    @file_put_contents($logDir . "/latest_otp.json", json_encode([
        "phone" => $phone,
        "clean_phone" => $e164,
        "ten_digit" => $tenDigit,
        "otp" => $otp,
        "purpose" => $purpose,
        "sent" => $isSent,
        "gateway" => $gatewayUsed,
        "details" => $details,
        "timestamp" => date("Y-m-d H:i:s")
    ], JSON_PRETTY_PRINT));

    return [
        "sent" => $isSent,
        "gateway" => $gatewayUsed,
        "details" => $details,
        "phone" => $phone,
        "otp" => $otp
    ];
}
