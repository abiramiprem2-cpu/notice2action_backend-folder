<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/config.php";

$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput, true);
if (!is_array($data)) {
    $data = $_POST;
}

$user_id = filter_var($data["user_id"] ?? $_GET["user_id"] ?? null, FILTER_VALIDATE_INT);

if (!$user_id || $user_id < 1) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "A valid user_id is required"
    ]);
    exit;
}

$stmt = $conn->prepare("
    SELECT
        u.id,
        u.name,
        u.email,
        u.created_at,
        p.role,
        p.image_path,
        p.phone,
        p.address,
        p.doc_pin,
        p.updated_at
    FROM users u
    LEFT JOIN profiles p ON u.id = p.user_id
    WHERE u.id = ?
    LIMIT 1
");

$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $user = $result->fetch_assoc();
    http_response_code(200);
    echo json_encode([
        "success" => true,
        "message" => "Profile retrieved successfully",
        "profile" => [
            "id" => (int) $user["id"],
            "name" => $user["name"],
            "email" => $user["email"],
            "role" => $user["role"] ?? "",
            "image_path" => $user["image_path"],
            "phone" => $user["phone"],
            "address" => $user["address"],
            "doc_pin" => $user["doc_pin"] ?? "1234",
            "created_at" => $user["created_at"],
            "updated_at" => $user["updated_at"]
        ]
    ]);
} else {
    http_response_code(404);
    echo json_encode([
        "success" => false,
        "message" => "User not found"
    ]);
}

$stmt->close();
$conn->close();
