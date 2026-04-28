<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/auth.php";
require_once __DIR__ . "/../helpers/csrf.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // CSRF Protection
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        die("Invalid CSRF token.");
    }

    $username = trim($_POST["username"]);
    $email    = trim($_POST["email"]);
    $password = $_POST["password"];
    $confirm_password = $_POST["confirm_password"] ?? '';

    // Validation
    if ($username === "" || $email === "" || $password === "") {
        $error = "All fields are required";
    } elseif (strlen($username) < 3) {
        $error = "Username must be at least 3 characters";
    } elseif (strlen($username) > 50) {
        $error = "Username must be less than 50 characters";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format";
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        
        // ✅ Force role as 'customer' for public registration
        $role = "customer";
        $status = "active";
        $image = "default-avatar.png";
        
        // Check if email already exists
        $checkStmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $checkStmt->execute([$email]);
        if ($checkStmt->fetch()) {
            $error = "Email already registered. Please login instead.";
        }
        
        // Check if username already exists
        $checkStmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $checkStmt->execute([$username]);
        if ($checkStmt->fetch()) {
            $error = "Username already taken. Please choose another.";
        }
        
        if (empty($error)) {
            $stmt = $pdo->prepare("
                INSERT INTO users (username, email, password, role, status, image, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            
            try {
                $stmt->execute([$username, $email, $hash, $role, $status, $image]);
                $success = "Account created successfully! You can now login.";
                
                // Clear CSRF token after successful registration
                unset($_SESSION['csrf_token']);
                
                // Auto redirect after 3 seconds
                header("refresh:3;url=login.php");
            } catch (PDOException $e) {
                $error = "Registration failed. Please try again later.";
                error_log("Registration error: " . $e->getMessage());
            }
        }
    }
}

// Generate CSRF token for the form
$csrf_token = generateCSRFToken();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Register | Hotel Booking</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .auth-success {
            background: #d1fae5;
            color: #065f46;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 16px;
            text-align: center;
        }
        .password-requirements {
            font-size: 11px;
            color: #6b7280;
            margin-top: 4px;
            display: block;
        }
        .form-group {
            margin-bottom: 20px;
            text-align: left;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            font-size: 14px;
            color: #374151;
        }
        .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.2s;
            box-sizing: border-box;
        }
        .form-group input:focus {
            outline: none;
            border-color: #4f46e5;
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
        }
        .auth-form {
            width: 100%;
        }
        .auth-btn {
            width: 100%;
            padding: 12px;
            background: #4f46e5;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 10px;
        }
        .auth-btn:hover {
            background: #4338ca;
        }
        .auth-footer {
            text-align: center;
            margin-top: 20px;
            font-size: 14px;
        }
        .auth-footer a {
            color: #4f46e5;
            text-decoration: none;
        }
        .auth-footer a:hover {
            text-decoration: underline;
        }
        .auth-error {
            background: #fee2e2;
            color: #991b1b;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 16px;
            text-align: center;
        }
        .auth-logo {
            text-align: center;
            margin-bottom: 24px;
        }
        .auth-logo-circle {
            width: 50px;
            height: 50px;
            background: #4f46e5;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            font-weight: bold;
            margin: 0 auto 12px;
        }
        .auth-logo h2 {
            font-size: 20px;
            margin-bottom: 4px;
        }
        .auth-logo span {
            font-size: 13px;
            color: #6b7280;
        }
        .auth-card {
            background: white;
            padding: 32px;
            border-radius: 16px;
            box-shadow: 0 10px 25px -5px rgba(0,0,0,0.1);
            width: 400px;
            max-width: 90%;
        }
        .auth-wrapper {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            background: #f3f4f6;
        }
    </style>
</head>
<body>

<div class="auth-wrapper">
    <div class="auth-card">
        <div class="auth-logo">
            <div class="auth-logo-circle">GH</div>
            <h2>Grand Horizon Hotel</h2>
            <span>Create Account</span>
        </div>

        <?php if (!empty($error)): ?>
            <div class="auth-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <div class="auth-success">
                <svg style="width:20px;height:20px;display:inline-block;vertical-align:middle;margin-right:8px;" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                <?= htmlspecialchars($success) ?>
                <p style="font-size: 12px; margin-top: 8px;">Redirecting to login...</p>
            </div>
        <?php endif; ?>

        <?php if (empty($success)): ?>
        <form method="POST" class="auth-form" action="">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

            <div class="form-group">
                <label>Username</label>
                <input type="text" name="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" placeholder="Enter username" required>
                <small class="password-requirements">Minimum 3 characters</small>
            </div>

            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" placeholder="Enter email" required>
            </div>

            <div class="form-group">
                <label>Password</label>
                <input type="password" name="password" placeholder="Enter password" required>
                <small class="password-requirements">Minimum 6 characters</small>
            </div>

            <div class="form-group">
                <label>Confirm Password</label>
                <input type="password" name="confirm_password" placeholder="Confirm password" required>
            </div>

            <button type="submit" class="auth-btn">Register</button>
        </form>
        <?php endif; ?>

        <div class="auth-footer">
            Already have an account?
            <a href="login.php">Login here</a>
        </div>

        <div class="auth-footer" style="margin-top: 10px; font-size: 11px;">
            By registering, you agree to our <a href="#">Terms & Conditions</a>
        </div>
    </div>
</div>

</body>
</html>