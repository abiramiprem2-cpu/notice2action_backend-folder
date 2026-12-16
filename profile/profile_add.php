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

$user_id = filter_var($data["user_id"] ?? $_POST["user_id"] ?? null, FILTER_VALIDATE_INT);

if (!$user_id || $user_id < 1) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "A valid user_id is required"
    ]);
    exit;
}

// Verify user exists
$checkUser = $conn->prepare("SELECT id FROM users WHERE id = ?");
$checkUser->bind_param("i", $user_id);
$checkUser->execute();
if ($checkUser->get_result()->num_rows === 0) {
    http_response_code(404);
    echo json_encode([
        "success" => false,
        "message" => "User not found"
    ]);
    $checkUser->close();
    $conn->close();
    exit;
}
$checkUser->close();

$role = trim($data["role"] ?? "");
$phone = isset($data["phone"]) ? trim($data["phone"]) : null;
$address = isset($data["address"]) ? trim($data["address"]) : null;
$image_path = null;

if (isset($_FILES["image"]) && $_FILES["image"]["error"] === UPLOAD_ERR_OK) {
    $folder = __DIR__ . "/../uploads/profiles/";
    if (!file_exists($folder)) {
        mkdir($folder, 0777, true);
    }

    $ext = strtolower(pathinfo($_FILES["image"]["name"], PATHINFO_EXTENSION));
    $allowed = ["jpg", "jpeg", "png", "gif", "webp"];

    if (!in_array($ext, $allowed)) {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Only JPG, PNG, GIF, and WEBP image files are allowed"
        ]);
        $conn->close();
        exit;
    }

    $filename = time() . "_" . preg_replace("/[^a-zA-Z0-9._-]/", "", basename($_FILES["image"]["name"]));
    $target = $folder . $filename;

    if (move_uploaded_file($_FILES["image"]["tmp_name"], $target)) {
        $image_path = "uploads/profiles/" . $filename;
    }
}

$stmt = $conn->prepare("
    INSERT INTO profiles (user_id, image_path, role, phone, address)
    VALUES (?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        image_path = COALESCE(VALUES(image_path), image_path),
        role = VALUES(role),
        phone = COALESCE(VALUES(phone), phone),
        address = COALESCE(VALUES(address), address)
");
$stmt->bind_param("issss", $user_id, $image_path, $role, $phone, $address);

if ($stmt->execute()) {
    http_response_code(201);
    echo json_encode([
        "success" => true,
        "message" => "Profile saved successfully",
        "profile" => [
            "user_id" => $user_id,
            "image_path" => $image_path,
            "role" => $role,
            "phone" => $phone,
            "address" => $address
        ]
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Failed to save profile: " . $stmt->error
    ]);
}

$stmt->close();
$conn->close();
