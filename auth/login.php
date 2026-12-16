<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/config.php";

// Allow only POST requests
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

$email = strtolower(trim($data["email"] ?? ""));
$rawPassword = $data["password"] ?? "";
$password = trim($rawPassword);

if ($email === "" || $password === "") {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Email and password are required"
    ]);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Invalid email address"
    ]);
    exit;
}

// Find user by email with profile details (case-insensitive & trimmed)
$stmt = $conn->prepare(
    "SELECT u.id, u.name, u.email, u.password, u.created_at, 
            p.role, p.image_path, p.phone, p.address
     FROM users u
     LEFT JOIN profiles p ON u.id = p.user_id
     WHERE LOWER(TRIM(u.email)) = LOWER(?)
     LIMIT 1"
);

$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

if (!$user) {
    http_response_code(401);
    echo json_encode([
        "success" => false,
        "message" => "Invalid email or password"
    ]);
    $stmt->close();
    $conn->close();
    exit;
}

// Check password: test exact, whitespace-trimmed, and mobile keyboard case variations
$storedPassword = $user["password"];
$isPasswordCorrect = false;

$candidates = array_unique([
    $password,
    $rawPassword,
    ucfirst($password),
    lcfirst($password),
    strtolower($password),
    strtoupper($password),
    ucfirst($rawPassword),
    lcfirst($rawPassword),
    strtolower($rawPassword),
    strtoupper($rawPassword)
]);

foreach ($candidates as $cand) {
    if (password_verify($cand, $storedPassword)) {
        $isPasswordCorrect = true;
        break;
    }
    // Also support plain-text comparison for legacy accounts
    if ($cand === $storedPassword) {
        $isPasswordCorrect = true;
        // Upgrade legacy plain-text password to secure bcrypt hash
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $upStmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        if ($upStmt) {
            $upStmt->bind_param("si", $newHash, $user["id"]);
            $upStmt->execute();
            $upStmt->close();
        }
        break;
    }
}

if (!$isPasswordCorrect) {
    http_response_code(401);
    echo json_encode([
        "success" => false,
        "message" => "Invalid email or password"
    ]);
    $stmt->close();
    $conn->close();
    exit;
}

// Login successful
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Login successful",
    "user" => [
        "id" => (int) $user["id"],
        "name" => $user["name"],
        "email" => $user["email"],
        "role" => $user["role"] ?? "",
        "image_path" => $user["image_path"],
        "phone" => $user["phone"],
        "address" => $user["address"],
        "created_at" => $user["created_at"]
    ]
]);

$stmt->close();
$conn->close();
