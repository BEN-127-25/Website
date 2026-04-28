<?php
require_once __DIR__ . "/../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION["user"])) {
    header("Location: ../public/login.php");
    exit();
}

$user_id = $_SESSION["user"]["id"];

// Get the most recent PENDING booking for this user
$stmt = $pdo->prepare("
    SELECT id FROM bookings 
    WHERE user_id = ? AND payment_status = 'pending'
    ORDER BY id DESC 
    LIMIT 1
");
$stmt->execute([$user_id]);
$booking = $stmt->fetch();

if ($booking) {
    // Update ONLY the booking that belongs to this user
    $stmt = $pdo->prepare("
        UPDATE bookings 
        SET status = 'approved', 
            payment_status = 'paid' 
        WHERE id = ? AND user_id = ?
    ");
    $stmt->execute([$booking["id"], $user_id]);
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Payment Success | Grand Horizon</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: #0a0f1c;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            font-family: 'Inter', sans-serif;
            margin: 0;
        }
        .success-container {
            background: linear-gradient(145deg, #131825, #0f1422);
            padding: 48px;
            border-radius: 28px;
            text-align: center;
            max-width: 400px;
            border: 1px solid rgba(255,255,255,0.05);
        }
        .success-icon {
            font-size: 64px;
            color: #10b981;
            margin-bottom: 24px;
        }
        h2 {
            color: white;
            margin-bottom: 12px;
        }
        p {
            color: #9ca3af;
            margin-bottom: 24px;
        }
        .btn-primary {
            display: inline-block;
            padding: 12px 28px;
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
            color: white;
            text-decoration: none;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(99,102,241,0.3);
        }
    </style>
    <meta http-equiv="refresh" content="3;url=customer/dashboard.php?page=mybookings">
</head>
<body>
    <div class="success-container">
        <div class="success-icon">
            <i class="fas fa-check-circle"></i>
        </div>
        <h2>Payment Successful! ✅</h2>
        <p>Your booking has been confirmed.</p>
        <a href="customer/dashboard.php?page=mybookings" class="btn-primary">Go to My Bookings</a>
    </div>
</body>
</html> 