<?php
// update_profile.php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . "/../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Verify user is logged in
if (!isset($_SESSION["user"]) || !isset($_SESSION["user"]["id"])) {
    echo json_encode(["success" => false, "message" => "Not authenticated. Please log in again."]);
    exit();
}

// Get the logged-in user's ID directly from session
$loggedInUserId = (int)$_SESSION["user"]["id"];

// Verify this is a valid user
if ($loggedInUserId <= 0) {
    echo json_encode(["success" => false, "message" => "Invalid user ID"]);
    exit();
}

// Get form data
$username = trim($_POST["username"] ?? "");
$email = trim($_POST["email"] ?? "");
$password = $_POST["password"] ?? "";
$confirmPassword = $_POST["confirm_password"] ?? "";

// Validate input
if (empty($username) || empty($email)) {
    echo json_encode(["success" => false, "message" => "Username and email are required"]);
    exit();
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(["success" => false, "message" => "Invalid email format"]);
    exit();
}

// Check if username exists for OTHER users (not this one)
$stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
$stmt->execute([$username, $loggedInUserId]);
if ($stmt->fetch()) {
    echo json_encode(["success" => false, "message" => "Username already taken by another user"]);
    exit();
}

// Check if email exists for OTHER users
$stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
$stmt->execute([$email, $loggedInUserId]);
if ($stmt->fetch()) {
    echo json_encode(["success" => false, "message" => "Email already registered by another user"]);
    exit();
}

// Get current user data to verify we're updating the right person
$stmt = $pdo->prepare("SELECT image, role, created_at FROM users WHERE id = ?");
$stmt->execute([$loggedInUserId]);
$currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$currentUser) {
    echo json_encode(["success" => false, "message" => "User not found in database"]);
    exit();
}

$image = !empty($currentUser["image"]) ? $currentUser["image"] : "default-avatar.png";

// Handle profile image upload
if (isset($_FILES["profile_image"]) && $_FILES["profile_image"]["error"] === UPLOAD_ERR_OK && $_FILES["profile_image"]["size"] > 0) {
    $uploadDir = __DIR__ . "/../assets/uploads/profiles/";
    
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }
    
    $fileExt = strtolower(pathinfo($_FILES["profile_image"]["name"], PATHINFO_EXTENSION));
    $fileName = "user_" . $loggedInUserId . "_" . time() . "." . $fileExt;
    $uploadPath = $uploadDir . $fileName;
    
    $allowedExts = ["jpg", "jpeg", "png", "gif"];
    
    if (in_array($fileExt, $allowedExts) && $_FILES["profile_image"]["size"] <= 2 * 1024 * 1024) {
        if ($image != "default-avatar.png" && file_exists($uploadDir . $image)) {
            unlink($uploadDir . $image);
        }
        
        if (move_uploaded_file($_FILES["profile_image"]["tmp_name"], $uploadPath)) {
            $image = $fileName;
        } else {
            echo json_encode(["success" => false, "message" => "Failed to upload image"]);
            exit();
        }
    } else {
        echo json_encode(["success" => false, "message" => "Invalid file type or size"]);
        exit();
    }
}

// Update the database
try {
    if (!empty($password)) {
        if ($password !== $confirmPassword) {
            echo json_encode(["success" => false, "message" => "Passwords do not match"]);
            exit();
        }
        if (strlen($password) < 6) {
            echo json_encode(["success" => false, "message" => "Password must be at least 6 characters"]);
            exit();
        }
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        
        $sql = "UPDATE users SET username = ?, email = ?, image = ?, password = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $result = $stmt->execute([$username, $email, $image, $hashedPassword, $loggedInUserId]);
    } else {
        $sql = "UPDATE users SET username = ?, email = ?, image = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $result = $stmt->execute([$username, $email, $image, $loggedInUserId]);
    }
    
    if ($result) {
        // Regenerate session ID to prevent fixation (BEFORE updating session)
        if (!isset($_SESSION['initialized'])) {
            session_regenerate_id(true);
            $_SESSION['initialized'] = true;
        }
        
        // Update session data - PRESERVE ALL FIELDS
        $_SESSION["user"] = [
            "id" => $loggedInUserId,
            "username" => $username,
            "email" => $email,
            "image" => $image,
            "role" => $currentUser["role"] ?? $_SESSION["user"]["role"] ?? 'customer',
            "created_at" => $currentUser["created_at"] ?? $_SESSION["user"]["created_at"] ?? date('Y-m-d H:i:s')
        ];
        
        // Double-check session was updated correctly
        error_log("Profile updated for user ID: " . $loggedInUserId . " to username: " . $username);
        error_log("Session ID after regeneration: " . session_id());
        
        echo json_encode(["success" => true, "message" => "Profile updated successfully"]);
    } else {
        echo json_encode(["success" => false, "message" => "No changes were made to the database"]);
    }
} catch (PDOException $e) {
    error_log("Update error: " . $e->getMessage());
    echo json_encode(["success" => false, "message" => "Database error: " . $e->getMessage()]);
}
?>