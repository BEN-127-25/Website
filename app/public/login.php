<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/auth.php";
require_once "../helpers/csrf.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        die("Invalid CSRF token.");
    }

    $email = trim($_POST["email"] ?? '');
    $password = $_POST["password"] ?? '';

    // 🔒 Basic Validation
    if (empty($email) || empty($password)) {
        $error = "Please fill in all fields.";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND status = 'active' LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        $maxAttempts = 5;
        $lockTime = 300; // 5 minutes

        if ($user) {

            // 🔒 Check if locked
            if ($user["failed_attempts"] >= $maxAttempts) {
                $lastAttempt = strtotime($user["last_failed_attempt"]);
                $timePassed = time() - $lastAttempt;

                if ($timePassed < $lockTime) {
                    $remaining = ceil(($lockTime - $timePassed) / 60);
                    $error = "Too many failed attempts. Try again in {$remaining} minute(s).";
                } else {
                    // Reset after lock expires
                    $stmt = $pdo->prepare("UPDATE users SET failed_attempts = 0 WHERE id = ?");
                    $stmt->execute([$user["id"]]);
                }
            }

            // Only continue if not locked
            if (empty($error) && password_verify($password, $user["password"])) {

                // ✅ Reset attempts on successful login
                $stmt = $pdo->prepare("
                    UPDATE users 
                    SET failed_attempts = 0,
                        last_failed_attempt = NULL
                    WHERE id = ?
                ");
                $stmt->execute([$user["id"]]);

                session_regenerate_id(true);

                $_SESSION["user"] = [
                    "id" => $user["id"],
                    "username" => $user["username"],
                    "email" => $user["email"],
                    "role" => $user["role"],
                    "image" => $user["image"] ?? "default-avatar.png",
                    "created_at" => $user["created_at"] ?? date('Y-m-d H:i:s')
                ];

                // 🚀 UPDATED: Route based on role (now includes receptionist)
                if ($user["role"] === "admin") {
                    header("Location: ../admin/dashboard.php");
                } elseif ($user["role"] === "receptionist") {
                    header("Location: ../receptionist/dashboard.php");
                } else {
                    header("Location: ../customer/dashboard.php");
                }
                exit();

            } elseif (empty($error)) {

                // ❌ Wrong password → increase attempts
                $stmt = $pdo->prepare("
                    UPDATE users 
                    SET failed_attempts = failed_attempts + 1,
                        last_failed_attempt = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([$user["id"]]);

                $error = "Invalid email or password.";
            }

        } else {
            $error = "Invalid email or password.";
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
  <title>Login | Hotel Booking</title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body>

<div class="auth-wrapper">
  <div class="auth-card">

    <div class="auth-logo">
      <div class="auth-logo-circle">GH</div>
      <h2>Grand Horizon Hotel</h2>
      <span>Welcome Back</span>
    </div>

    <?php if (!empty($error)): ?>
      <div class="auth-error"><?= $error ?></div>
    <?php endif; ?>

    <form method="POST" class="auth-form">
      <input type="hidden" name="csrf_token" value="<?= generateCSRFToken(); ?>">

      <label>Email</label>
      <input type="email" name="email" required>

      <label>Password</label>
      <input type="password" name="password" required>

      <button type="submit" class="auth-btn">Login</button>
    </form>

    <div class="auth-footer">
      Don't have an account?
      <a href="register.php">Register here</a>
    </div>

  </div>
</div>

</body>
</html>