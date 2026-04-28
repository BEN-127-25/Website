<?php
require_once __DIR__ . "/../helpers/auth.php";
require_once __DIR__ . "/../config/database.php";

// Check if user is receptionist or admin
$user = $_SESSION["user"];
if ($user["role"] !== 'receptionist' && $user["role"] !== 'admin') {
    header("Location: ../public/index.php");
    exit;
}

date_default_timezone_set('Asia/Manila');
$today = date("Y-m-d");

// Get all approved bookings that are checking in today or future (not checked in yet)
$upcomingCheckins = $pdo->prepare("
    SELECT b.*, u.username, u.email, r.room_number, rt.name as room_type, rt.price
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN rooms r ON b.room_id = r.id
    JOIN room_types rt ON r.type_id = rt.id
    WHERE b.status = 'approved' 
    AND b.check_in <= ?
    AND r.status = 'available'
    ORDER BY b.check_in ASC
");
$upcomingCheckins->execute([$today]);
$checkinList = $upcomingCheckins->fetchAll();

// Get all pending bookings
$pendingBookings = $pdo->prepare("
    SELECT b.*, u.username, u.email, r.room_number, rt.name as room_type, rt.price
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN rooms r ON b.room_id = r.id
    JOIN room_types rt ON r.type_id = rt.id
    WHERE b.status = 'pending'
    ORDER BY b.check_in ASC
");
$pendingBookings->execute();
$pendingList = $pendingBookings->fetchAll();

// Handle check-in
if (isset($_POST['check_in'])) {
    $booking_id = $_POST['booking_id'];
    $room_id = $_POST['room_id'];
    
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE bookings SET status = 'approved' WHERE id = ?")->execute([$booking_id]);
        $pdo->prepare("UPDATE rooms SET status = 'occupied' WHERE id = ?")->execute([$room_id]);
        $pdo->commit();
        $success = "Guest checked in successfully!";
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Check-in failed: " . $e->getMessage();
    }
    header("Location: checkin.php?success=" . urlencode($success ?? '') . "&error=" . urlencode($error ?? ''));
    exit;
}

// Handle approve pending booking
if (isset($_POST['approve_booking'])) {
    $booking_id = $_POST['booking_id'];
    $room_id = $_POST['room_id'];
    
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE bookings SET status = 'approved' WHERE id = ?")->execute([$booking_id]);
        $pdo->prepare("UPDATE rooms SET status = 'occupied' WHERE id = ?")->execute([$room_id]);
        $pdo->commit();
        $success = "Booking approved and guest checked in!";
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Approval failed: " . $e->getMessage();
    }
    header("Location: checkin.php?success=" . urlencode($success ?? '') . "&error=" . urlencode($error ?? ''));
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Check In | Receptionist</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/receptionist.css">
    <style>
        .checkin-container {
            max-width: 1200px;
            margin: 0 auto;
        }
        .section-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--primary);
            display: inline-block;
        }
        .guest-card {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px;
            background: white;
            border-radius: 12px;
            margin-bottom: 16px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            transition: transform 0.2s;
        }
        .guest-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .guest-info h4 {
            font-size: 1.1rem;
            margin-bottom: 8px;
            color: var(--gray-800);
        }
        .guest-info p {
            margin: 5px 0;
            font-size: 0.85rem;
            color: var(--gray-600);
        }
        .guest-info p i {
            width: 20px;
            color: var(--primary);
        }
        .booking-details {
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px dashed var(--gray-200);
        }
        .price-tag {
            background: var(--primary);
            color: white;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
            display: inline-block;
        }
        .empty-state {
            text-align: center;
            padding: 60px;
            background: white;
            border-radius: 12px;
            color: var(--gray-500);
        }
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 16px;
            opacity: 0.5;
        }
        .two-columns {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
        }
        @media (max-width: 768px) {
            .two-columns {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

<div class="receptionist-layout">
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-brand">
            <i class="fas fa-hotel"></i>
            <span>Hotelio</span>
            <small>Reception</small>
        </div>
        <nav class="sidebar-nav">
            <a href="dashboard.php">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
            <a href="checkin.php" class="active">
                <i class="fas fa-sign-in-alt"></i>
                <span>Check In</span>
            </a>
            <a href="checkout.php">
                <i class="fas fa-sign-out-alt"></i>
                <span>Check Out</span>
            </a>
            <a href="rooms.php">
                <i class="fas fa-bed"></i>
                <span>Room Status</span>
            </a>
            <a href="bookings.php">
                <i class="fas fa-calendar-alt"></i>
                <span>All Bookings</span>
            </a>
            <a href="walkin.php">
                <i class="fas fa-user-plus"></i>
                <span>Walk-in Guest</span>
            </a>
            <a href="guests.php">
                <i class="fas fa-users"></i>
                <span>Guest Search</span>
            </a>
        </nav>
        <div class="sidebar-footer">
            <div class="user-info">
                <i class="fas fa-user-circle"></i>
                <span><?= htmlspecialchars($user['username']) ?></span>
            </div>
            <a href="../public/logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <div class="top-bar">
            <div class="welcome">
                <h1>Check In Guests</h1>
                <p>Process guest check-ins and approve pending bookings</p>
            </div>
            <div class="receptionist-badge">
                <i class="fas fa-concierge-bell"></i>
                Check In Mode
            </div>
        </div>

        <!-- Messages -->
        <?php if (isset($_GET['success']) && $_GET['success']): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?= htmlspecialchars($_GET['success']) ?>
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['error']) && $_GET['error']): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?= htmlspecialchars($_GET['error']) ?>
            </div>
        <?php endif; ?>

        <div class="checkin-container">
            <div class="two-columns">
                <!-- Ready to Check In Column -->
                <div>
                    <h3 class="section-title">
                        <i class="fas fa-check-circle" style="color: var(--success);"></i> 
                        Ready to Check In
                        <span class="badge-count" style="margin-left: 10px;"><?= count($checkinList) ?></span>
                    </h3>
                    
                    <?php if (count($checkinList) > 0): ?>
                        <?php foreach ($checkinList as $guest): ?>
                            <div class="guest-card">
                                <div class="guest-info">
                                    <h4><?= htmlspecialchars($guest['username']) ?></h4>
                                    <p><i class="fas fa-envelope"></i> <?= htmlspecialchars($guest['email']) ?></p>
                                    <p><i class="fas fa-bed"></i> Room <?= htmlspecialchars($guest['room_number']) ?> - <?= htmlspecialchars($guest['room_type']) ?></p>
                                    <div class="booking-details">
                                        <p><i class="fas fa-calendar-check"></i> Check In: <?= date('M d, Y', strtotime($guest['check_in'])) ?></p>
                                        <p><i class="fas fa-calendar-times"></i> Check Out: <?= date('M d, Y', strtotime($guest['check_out'])) ?></p>
                                        <?php 
                                        $nights = (strtotime($guest['check_out']) - strtotime($guest['check_in'])) / (60*60*24);
                                        $total = $nights * $guest['price'];
                                        ?>
                                        <p><i class="fas fa-dollar-sign"></i> Total: $<?= number_format($total, 2) ?> (<?= $nights ?> night(s))</p>
                                    </div>
                                </div>
                                <div class="guest-action">
                                    <form method="POST">
                                        <input type="hidden" name="booking_id" value="<?= $guest['id'] ?>">
                                        <input type="hidden" name="room_id" value="<?= $guest['room_id'] ?>">
                                        <button type="submit" name="check_in" class="btn-checkin" onclick="return confirm('Check in <?= htmlspecialchars($guest['username']) ?>?')">
                                            <i class="fas fa-check-circle"></i> Check In
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-smile-wink"></i>
                            <p>No guests ready for check-in!</p>
                            <small>All checked-in guests are already in rooms.</small>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Pending Approvals Column -->
                <div>
                    <h3 class="section-title">
                        <i class="fas fa-clock" style="color: var(--warning);"></i> 
                        Pending Approvals
                        <span class="badge-count" style="margin-left: 10px;"><?= count($pendingList) ?></span>
                    </h3>
                    
                    <?php if (count($pendingList) > 0): ?>
                        <?php foreach ($pendingList as $booking): ?>
                            <div class="guest-card">
                                <div class="guest-info">
                                    <h4><?= htmlspecialchars($booking['username']) ?></h4>
                                    <p><i class="fas fa-envelope"></i> <?= htmlspecialchars($booking['email']) ?></p>
                                    <p><i class="fas fa-bed"></i> Room <?= htmlspecialchars($booking['room_number']) ?> - <?= htmlspecialchars($booking['room_type']) ?></p>
                                    <div class="booking-details">
                                        <p><i class="fas fa-calendar-check"></i> Check In: <?= date('M d, Y', strtotime($booking['check_in'])) ?></p>
                                        <p><i class="fas fa-calendar-times"></i> Check Out: <?= date('M d, Y', strtotime($booking['check_out'])) ?></p>
                                        <?php 
                                        $nights = (strtotime($booking['check_out']) - strtotime($booking['check_in'])) / (60*60*24);
                                        $total = $nights * $booking['price'];
                                        ?>
                                        <p><i class="fas fa-dollar-sign"></i> Total: $<?= number_format($total, 2) ?> (<?= $nights ?> night(s))</p>
                                    </div>
                                </div>
                                <div class="guest-action">
                                    <form method="POST">
                                        <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                                        <input type="hidden" name="room_id" value="<?= $booking['room_id'] ?>">
                                        <button type="submit" name="approve_booking" class="btn-approve" onclick="return confirm('Approve and check in <?= htmlspecialchars($booking['username']) ?>?')" style="background: #f59e0b; color: white; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-weight: 600;">
                                            <i class="fas fa-thumbs-up"></i> Approve & Check In
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-check-double"></i>
                            <p>No pending bookings!</p>
                            <small>All bookings have been processed.</small>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Quick Stats -->
            <div class="stats-grid" style="margin-top: 24px; grid-template-columns: repeat(3, 1fr);">
                <div class="stat-card">
                    <div class="stat-icon green"><i class="fas fa-bed"></i></div>
                    <div class="stat-info">
                        <h3>Available Rooms</h3>
                        <p><?= $pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'available'")->fetchColumn() ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon orange"><i class="fas fa-user-check"></i></div>
                    <div class="stat-info">
                        <h3>Checked In Today</h3>
                        <p><?= $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE check_in = ? AND status = 'approved'")->execute([$today]) ? $pdo->query("SELECT FOUND_ROWS()")->fetchColumn() : 0 ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="fas fa-hourglass-half"></i></div>
                    <div class="stat-info">
                        <h3>Pending</h3>
                        <p><?= count($pendingList) ?></p>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

</body>
</html>