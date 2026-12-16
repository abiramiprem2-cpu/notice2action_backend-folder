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

// Support both JSON body and form-urlencoded / multipart POST
$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput, true);
if (!is_array($data)) {
    $data = $_POST;
}

$name = trim($data["name"] ?? "");
$email = strtolower(trim($data["email"] ?? ""));
$password = trim($data["password"] ?? "");
$role = trim($data["role"] ?? "");

if ($name === "" || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Enter a valid name, valid email, and password of at least 6 characters"
    ]);
    exit;
}

// Check if email already registered case-insensitively
$checkStmt = $conn->prepare("SELECT id FROM users WHERE LOWER(TRIM(email)) = LOWER(?) LIMIT 1");
$checkStmt->bind_param("s", $email);
$checkStmt->execute();
$checkRes = $checkStmt->get_result();
if ($checkRes->num_rows > 0) {
    http_response_code(409);
    echo json_encode([
        "success" => false,
        "message" => "Email is already registered"
    ]);
    $checkStmt->close();
    $conn->close();
    exit;
}
$checkStmt->close();

$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

$stmt = $conn->prepare(
    "INSERT INTO users (name, email, password) VALUES (?, ?, ?)"
);
$stmt->bind_param("sss", $name, $email, $hashedPassword);

if ($stmt->execute()) {
    $userId = (int) $conn->insert_id;

    // Create corresponding default profile record
    $profStmt = $conn->prepare("INSERT INTO profiles (user_id, role) VALUES (?, ?) ON DUPLICATE KEY UPDATE role = VALUES(role)");
    $profStmt->bind_param("is", $userId, $role);
    $profStmt->execute();
    $profStmt->close();

    http_response_code(201);
    echo json_encode([
        "success" => true,
        "message" => "Registration successful",
        "user" => [
            "id" => $userId,
            "name" => $name,
            "email" => $email,
            "role" => $role
        ]
    ]);
} else {
    if ($stmt->errno === 1062) {
        http_response_code(409);
        echo json_encode([
            "success" => false,
            "message" => "Email is already registered"
        ]);
    } else {
        http_response_code(500);
        echo json_encode([
            "success" => false,
            "message" => "Registration failed: " . $stmt->error
        ]);
    }
}

$stmt->close();
$conn->close();
