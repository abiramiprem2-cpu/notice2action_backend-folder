<?php
header("Content-Type: application/json; charset=UTF-8");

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

$userId = filter_var($data["user_id"] ?? null, FILTER_VALIDATE_INT);

if (!$userId || $userId < 1) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "A valid user_id is required"
    ]);
    exit;
}

// Find existing image to delete if any
$imgStmt = $conn->prepare("SELECT image_path FROM profiles WHERE user_id = ?");
$imgStmt->bind_param("i", $userId);
$imgStmt->execute();
$imgResult = $imgStmt->get_result()->fetch_assoc();
if ($imgResult && !empty($imgResult["image_path"])) {
    $fileToDelete = __DIR__ . "/../" . $imgResult["image_path"];
    if (file_exists($fileToDelete)) {
        @unlink($fileToDelete);
    }
}
$imgStmt->close();

// Delete user (cascade will delete profiles row)
$stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);

if ($stmt->execute()) {
    if ($stmt->affected_rows > 0) {
        http_response_code(200);
        echo json_encode([
            "success" => true,
            "message" => "Account deleted successfully"
        ]);
    } else {
        http_response_code(404);
        echo json_encode([
            "success" => false,
            "message" => "User not found"
        ]);
    }
} else {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Failed to delete account: " . $stmt->error
    ]);
}

$stmt->close();
$conn->close();

