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

// Support JSON input or multipart/form-data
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

// Verify user exists in users table
$checkUser = $conn->prepare("SELECT id, name, email FROM users WHERE id = ?");
$checkUser->bind_param("i", $user_id);
$checkUser->execute();
$existingUser = $checkUser->get_result()->fetch_assoc();
$checkUser->close();

if (!$existingUser) {
    http_response_code(404);
    echo json_encode([
        "success" => false,
        "message" => "User not found"
    ]);
    $conn->close();
    exit;
}

// Retrieve existing profile row if present
$stmt = $conn->prepare("SELECT user_id, image_path, role, phone, address FROM profiles WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$oldProfile = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Update users table (name, email) if provided
$name = isset($data["name"]) ? trim($data["name"]) : null;
$email = isset($data["email"]) ? trim($data["email"]) : null;

if ($name !== null && $name !== "") {
    $uStmt = $conn->prepare("UPDATE users SET name = ? WHERE id = ?");
    $uStmt->bind_param("si", $name, $user_id);
    $uStmt->execute();
    $uStmt->close();
}

if ($email !== null && $email !== "") {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Invalid email address format"
        ]);
        $conn->close();
        exit;
    }

    // Check if email is already taken by another user
    $emailCheck = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
    $emailCheck->bind_param("si", $email, $user_id);
    $emailCheck->execute();
    if ($emailCheck->get_result()->num_rows > 0) {
        http_response_code(409);
        echo json_encode([
            "success" => false,
            "message" => "Email address is already in use by another account"
        ]);
        $emailCheck->close();
        $conn->close();
        exit;
    }
    $emailCheck->close();

    $uStmt = $conn->prepare("UPDATE users SET email = ? WHERE id = ?");
    $uStmt->bind_param("si", $email, $user_id);
    $uStmt->execute();
    $uStmt->close();
}

// Handle profile fields (role, phone, address)
$role = isset($data["role"]) ? trim($data["role"]) : ($oldProfile["role"] ?? "");
$phone = isset($data["phone"]) ? trim($data["phone"]) : ($oldProfile["phone"] ?? null);
$address = isset($data["address"]) ? trim($data["address"]) : ($oldProfile["address"] ?? null);
$image_path = $oldProfile["image_path"] ?? null;

// Handle profile image upload if base64 data or multipart file is provided
if (!empty($data["image_base64"])) {
    $folder = __DIR__ . "/../uploads/profiles/";
    if (!file_exists($folder)) {
        mkdir($folder, 0777, true);
    }

    $b64 = $data["image_base64"];
    if (preg_match('/^data:image\/(\w+);base64,/', $b64, $type)) {
        $b64 = substr($b64, strpos($b64, ',') + 1);
        $ext = strtolower($type[1]);
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) $ext = 'jpg';
    } else {
        $ext = 'jpg';
    }

    $decoded = base64_decode($b64);
    if ($decoded !== false) {
        $filename = time() . "_" . uniqid() . "." . $ext;
        if (file_put_contents($folder . $filename, $decoded)) {
            if (!empty($oldProfile["image_path"])) {
                $oldFilePath = __DIR__ . "/../" . $oldProfile["image_path"];
                if (file_exists($oldFilePath) && is_file($oldFilePath)) {
                    @unlink($oldFilePath);
                }
            }
            $image_path = "uploads/profiles/" . $filename;
        }
    }
} else if (isset($_FILES["image"]) && $_FILES["image"]["error"] === UPLOAD_ERR_OK) {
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
        // Delete old image if it exists
        if (!empty($oldProfile["image_path"])) {
            $oldFilePath = __DIR__ . "/../" . $oldProfile["image_path"];
            if (file_exists($oldFilePath) && is_file($oldFilePath)) {
                @unlink($oldFilePath);
            }
        }
        $image_path = "uploads/profiles/" . $filename;
    }
}

// Upsert into profiles
$upsert = $conn->prepare("
    INSERT INTO profiles (user_id, image_path, role, phone, address)
    VALUES (?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        image_path = VALUES(image_path),
        role = VALUES(role),
        phone = VALUES(phone),
        address = VALUES(address)
");
$upsert->bind_param("issss", $user_id, $image_path, $role, $phone, $address);
$upsert->execute();
$upsert->close();

// Fetch latest complete profile
$fetch = $conn->prepare("
    SELECT u.id, u.name, u.email, u.created_at, p.role, p.image_path, p.phone, p.address
    FROM users u
    LEFT JOIN profiles p ON u.id = p.user_id
    WHERE u.id = ?
");
$fetch->bind_param("i", $user_id);
$fetch->execute();
$updated = $fetch->get_result()->fetch_assoc();
$fetch->close();

http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Profile updated successfully",
    "profile" => [
        "id" => (int) $updated["id"],
        "name" => $updated["name"],
        "email" => $updated["email"],
        "role" => $updated["role"] ?? "",
        "image_path" => $updated["image_path"],
        "phone" => $updated["phone"],
        "address" => $updated["address"],
        "created_at" => $updated["created_at"]
    ]
]);

$conn->close();
