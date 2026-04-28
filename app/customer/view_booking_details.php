<?php
require_once __DIR__ . "/../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION["user"])) {
    http_response_code(401);
    exit();
}

$user = $_SESSION["user"];
$userId = $user["id"];
$bookingId = $_GET["booking_id"] ?? 0;

if (!$bookingId) {
    http_response_code(400);
    exit();
}

// Get booking details with room and payment info
$stmt = $pdo->prepare("
    SELECT 
        b.*,
        r.room_number,
        r.image as room_image,
        rt.name as room_type,
        rt.description as room_description,
        rt.price as room_price,
        rt.max_guests,
        u.username,
        u.email
    FROM bookings b
    JOIN rooms r ON b.room_id = r.id
    JOIN room_types rt ON r.type_id = rt.id
    JOIN users u ON b.user_id = u.id
    WHERE b.id = ? AND b.user_id = ?
");
$stmt->execute([$bookingId, $userId]);
$booking = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$booking) {
    http_response_code(404);
    exit();
}

// Calculate nights
$checkIn = new DateTime($booking["check_in"]);
$checkOut = new DateTime($booking["check_out"]);
$nights = $checkIn->diff($checkOut)->days;
$totalPrice = $booking["room_price"] * $nights;

// Status and payment labels
$statusLabels = [
    'reserved' => ['label' => 'Pending', 'class' => 'status-pending'],
    'approved' => ['label' => 'Confirmed', 'class' => 'status-approved'],
    'cancelled' => ['label' => 'Cancelled', 'class' => 'status-cancelled'],
    'completed' => ['label' => 'Completed', 'class' => 'status-completed'],
    'checked_in' => ['label' => 'Checked In', 'class' => 'status-checked-in'],
    'checked_out' => ['label' => 'Checked Out', 'class' => 'status-completed']
];

$paymentLabels = [
    'paid' => ['label' => 'Paid', 'class' => 'payment-paid'],
    'pending' => ['label' => 'Pending', 'class' => 'payment-pending'],
    'unpaid' => ['label' => 'Due at Hotel', 'class' => 'payment-unpaid']
];

$statusInfo = $statusLabels[$booking["status"]] ?? ['label' => ucfirst($booking["status"]), 'class' => 'status-pending'];
$paymentInfo = $paymentLabels[$booking["payment_status"]] ?? ['label' => ucfirst($booking["payment_status"]), 'class' => 'payment-pending'];
?>

<!DOCTYPE html>
<html>
<head>
    <title>Booking Details | Grand Horizon</title>
    <link rel="stylesheet" href="../assets/css/customer.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .details-container {
            max-width: 800px;
            margin: 40px auto;
            padding: 0 20px;
        }
        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: rgba(255,255,255,0.05);
            border-radius: 12px;
            color: #9ca3af;
            text-decoration: none;
            margin-bottom: 24px;
            transition: all 0.3s ease;
        }
        .back-btn:hover {
            background: rgba(99,102,241,0.1);
            color: #6366f1;
        }
        .details-card {
            background: linear-gradient(145deg, #131825, #0f1422);
            border-radius: 28px;
            border: 1px solid rgba(255,255,255,0.05);
            overflow: hidden;
        }
        .details-header {
            padding: 24px 28px;
            background: rgba(99,102,241,0.05);
            border-bottom: 1px solid rgba(255,255,255,0.05);
        }
        .details-header h1 {
            font-size: 24px;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .details-content {
            padding: 28px;
        }
        .info-section {
            margin-bottom: 28px;
        }
        .info-section h3 {
            font-size: 16px;
            color: #6366f1;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }
        .info-item {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px;
            background: rgba(255,255,255,0.02);
            border-radius: 16px;
        }
        .info-item i {
            font-size: 22px;
            color: #6366f1;
        }
        .info-item label {
            font-size: 11px;
            color: #6b7280;
            display: block;
            margin-bottom: 4px;
        }
        .info-item strong {
            font-size: 15px;
            color: white;
        }
        .status-badge, .payment-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
        }
        @media (max-width: 640px) {
            .info-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body style="background: #0a0f1c; min-height: 100vh;">
    <div class="details-container">
        <a href="dashboard.php?page=mybookings" class="back-btn">
            <i class="fas fa-arrow-left"></i>
            <span>Back to My Bookings</span>
        </a>
        
        <div class="details-card">
            <div class="details-header">
                <h1>
                    <i class="fas fa-receipt"></i>
                    Booking #<?= $booking["id"] ?>
                </h1>
                <div style="display: flex; gap: 12px; margin-top: 12px;">
                    <span class="status-badge <?= $statusInfo['class'] ?>">
                        <i class="fas <?= $statusInfo['class'] === 'status-pending' ? 'fa-clock' : ($statusInfo['class'] === 'status-approved' ? 'fa-check-circle' : 'fa-times-circle') ?>"></i>
                        <?= $statusInfo['label'] ?>
                    </span>
                    <span class="payment-badge <?= $paymentInfo['class'] ?>">
                        <i class="fas <?= $paymentInfo['class'] === 'payment-paid' ? 'fa-check-circle' : 'fa-exclamation-triangle' ?>"></i>
                        <?= $paymentInfo['label'] ?>
                    </span>
                </div>
            </div>
            
            <div class="details-content">
                <div class="info-section">
                    <h3><i class="fas fa-door-open"></i> Room Information</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <i class="fas fa-hashtag"></i>
                            <div>
                                <label>Room Number</label>
                                <strong><?= htmlspecialchars($booking["room_number"]) ?></strong>
                            </div>
                        </div>
                        <div class="info-item">
                            <i class="fas fa-tag"></i>
                            <div>
                                <label>Room Type</label>
                                <strong><?= htmlspecialchars($booking["room_type"]) ?></strong>
                            </div>
                        </div>
                        <div class="info-item">
                            <i class="fas fa-users"></i>
                            <div>
                                <label>Max Guests</label>
                                <strong><?= $booking["max_guests"] ?> guests</strong>
                            </div>
                        </div>
                        <div class="info-item">
                            <i class="fas fa-money-bill"></i>
                            <div>
                                <label>Price per Night</label>
                                <strong>₱<?= number_format($booking["room_price"]) ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="info-section">
                    <h3><i class="fas fa-calendar-alt"></i> Stay Details</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <i class="fas fa-calendar-plus"></i>
                            <div>
                                <label>Check-in</label>
                                <strong><?= date('F d, Y', strtotime($booking["check_in"])) ?></strong>
                                <small style="display: block; color: #6b7280;">3:00 PM</small>
                            </div>
                        </div>
                        <div class="info-item">
                            <i class="fas fa-calendar-minus"></i>
                            <div>
                                <label>Check-out</label>
                                <strong><?= date('F d, Y', strtotime($booking["check_out"])) ?></strong>
                                <small style="display: block; color: #6b7280;">11:00 AM</small>
                            </div>
                        </div>
                        <div class="info-item">
                            <i class="fas fa-moon"></i>
                            <div>
                                <label>Duration</label>
                                <strong><?= $nights ?> <?= $nights == 1 ? 'Night' : 'Nights' ?></strong>
                            </div>
                        </div>
                        <div class="info-item">
                            <i class="fas fa-calculator"></i>
                            <div>
                                <label>Total Amount</label>
                                <strong>₱<?= number_format($totalPrice) ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="info-section">
                    <h3><i class="fas fa-user"></i> Guest Information</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <i class="fas fa-user-circle"></i>
                            <div>
                                <label>Guest Name</label>
                                <strong><?= htmlspecialchars($booking["username"]) ?></strong>
                            </div>
                        </div>
                        <div class="info-item">
                            <i class="fas fa-envelope"></i>
                            <div>
                                <label>Email Address</label>
                                <strong><?= htmlspecialchars($booking["email"]) ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>