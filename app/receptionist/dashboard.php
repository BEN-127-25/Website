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

// Auto release expired bookings
$stmt = $pdo->prepare("
    SELECT id, room_id 
    FROM bookings
    WHERE status = 'approved'
    AND check_out <= ?
");
$stmt->execute([$today]);
$expiredBookings = $stmt->fetchAll();

foreach ($expiredBookings as $booking) {
    $pdo->prepare("UPDATE bookings SET status = 'completed' WHERE id = ?")->execute([$booking['id']]);
    $pdo->prepare("UPDATE rooms SET status = 'available' WHERE id = ?")->execute([$booking['room_id']]);
}

// Get stats
$availableRooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'available'")->fetchColumn();
$occupiedRooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'occupied'")->fetchColumn();
$maintenanceRooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'maintenance'")->fetchColumn();

$todayCheckins = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE check_in = ? AND status = 'approved'");
$todayCheckins->execute([$today]);
$todayCheckinsCount = $todayCheckins->fetchColumn();

$todayCheckouts = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE check_out = ? AND status = 'approved'");
$todayCheckouts->execute([$today]);
$todayCheckoutsCount = $todayCheckouts->fetchColumn();

$pendingBookings = $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'pending'")->fetchColumn();

// Get today's arrivals
$arrivals = $pdo->prepare("
    SELECT b.*, u.username, u.email, r.room_number, rt.name as room_type, rt.price
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN rooms r ON b.room_id = r.id
    JOIN room_types rt ON r.type_id = rt.id
    WHERE b.check_in = ? AND b.status = 'approved'
    ORDER BY b.created_at DESC
");
$arrivals->execute([$today]);
$arrivalList = $arrivals->fetchAll();

// Get today's departures
$departures = $pdo->prepare("
    SELECT b.*, u.username, u.email, r.room_number, rt.name as room_type
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN rooms r ON b.room_id = r.id
    JOIN room_types rt ON r.type_id = rt.id
    WHERE b.check_out = ? AND b.status = 'approved'
    ORDER BY r.room_number ASC
");
$departures->execute([$today]);
$departureList = $departures->fetchAll();

// Handle check-in
if (isset($_POST['check_in'])) {
    $booking_id = $_POST['booking_id'];
    $room_id = $_POST['room_id'];
    
    try {
        $pdo->prepare("UPDATE bookings SET status = 'approved' WHERE id = ?")->execute([$booking_id]);
        $pdo->prepare("UPDATE rooms SET status = 'occupied' WHERE id = ?")->execute([$room_id]);
        $success = "Guest checked in successfully!";
    } catch (Exception $e) {
        $error = "Check-in failed!";
    }
    header("Location: dashboard.php?success=" . urlencode($success ?? '') . "&error=" . urlencode($error ?? ''));
    exit;
}

// Handle check-out
if (isset($_POST['check_out'])) {
    $booking_id = $_POST['booking_id'];
    $room_id = $_POST['room_id'];
    
    try {
        $pdo->prepare("UPDATE bookings SET status = 'completed' WHERE id = ?")->execute([$booking_id]);
        $pdo->prepare("UPDATE rooms SET status = 'available' WHERE id = ?")->execute([$room_id]);
        $success = "Guest checked out successfully!";
    } catch (Exception $e) {
        $error = "Check-out failed!";
    }
    header("Location: dashboard.php?success=" . urlencode($success ?? '') . "&error=" . urlencode($error ?? ''));
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receptionist Dashboard | Grand Haven</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/receptionist.css">
</head>
<body>

<div class="receptionist-layout">
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-brand">
            <i class="fas fa-hotel"></i>
            <span>Grand Haven</span>
            <small>Reception</small>
        </div>
        <nav class="sidebar-nav">
            <a href="dashboard.php" class="active">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
            <a href="checkin.php">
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
        <!-- Top Bar -->
        <div class="top-bar">
            <div class="welcome">
                <h1>Welcome back, <?= htmlspecialchars($user['username']) ?>!</h1>
                <p><?= date('l, F j, Y') ?> | <?= date('g:i A') ?></p>
            </div>
            <div class="receptionist-badge">
                <i class="fas fa-concierge-bell"></i>
                Receptionist Mode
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

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon green">
                    <i class="fas fa-bed"></i>
                </div>
                <div class="stat-info">
                    <h3>Available Rooms</h3>
                    <p><?= $availableRooms ?></p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon orange">
                    <i class="fas fa-user-friends"></i>
                </div>
                <div class="stat-info">
                    <h3>Occupied Rooms</h3>
                    <p><?= $occupiedRooms ?></p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon blue">
                    <i class="fas fa-sign-in-alt"></i>
                </div>
                <div class="stat-info">
                    <h3>Today's Check-ins</h3>
                    <p><?= $todayCheckinsCount ?></p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon red">
                    <i class="fas fa-sign-out-alt"></i>
                </div>
                <div class="stat-info">
                    <h3>Today's Check-outs</h3>
                    <p><?= $todayCheckoutsCount ?></p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon purple">
                    <i class="fas fa-hourglass-half"></i>
                </div>
                <div class="stat-info">
                    <h3>Pending Approvals</h3>
                    <p><?= $pendingBookings ?></p>
                </div>
            </div>
        </div>

        <!-- Today's Arrivals -->
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-plane-arrival"></i> Today's Arrivals</h3>
                <span class="badge-count"><?= count($arrivalList) ?> guests</span>
            </div>
            <div class="card-body">
                <?php if (count($arrivalList) > 0): ?>
                    <div class="guest-list">
                        <?php foreach ($arrivalList as $guest): ?>
                            <div class="guest-card">
                                <div class="guest-info">
                                    <h4><?= htmlspecialchars($guest['username']) ?></h4>
                                    <p><i class="fas fa-envelope"></i> <?= htmlspecialchars($guest['email']) ?></p>
                                    <p><i class="fas fa-bed"></i> Room <?= htmlspecialchars($guest['room_number']) ?> - <?= htmlspecialchars($guest['room_type']) ?></p>
                                    <p><i class="fas fa-calendar"></i> Staying <?php 
                                        $nights = (strtotime($guest['check_out']) - strtotime($guest['check_in'])) / (60*60*24);
                                        echo $nights . ' night(s)';
                                    ?></p>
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
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-calendar-day"></i>
                        <p>No arrivals scheduled for today.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Today's Departures -->
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-plane-departure"></i> Today's Departures</h3>
                <span class="badge-count"><?= count($departureList) ?> guests</span>
            </div>
            <div class="card-body">
                <?php if (count($departureList) > 0): ?>
                    <div class="guest-list">
                        <?php foreach ($departureList as $guest): ?>
                            <div class="guest-card">
                                <div class="guest-info">
                                    <h4><?= htmlspecialchars($guest['username']) ?></h4>
                                    <p><i class="fas fa-envelope"></i> <?= htmlspecialchars($guest['email']) ?></p>
                                    <p><i class="fas fa-bed"></i> Room <?= htmlspecialchars($guest['room_number']) ?> - <?= htmlspecialchars($guest['room_type']) ?></p>
                                </div>
                                <div class="guest-action">
                                    <form method="POST">
                                        <input type="hidden" name="booking_id" value="<?= $guest['id'] ?>">
                                        <input type="hidden" name="room_id" value="<?= $guest['room_id'] ?>">
                                        <button type="submit" name="check_out" class="btn-checkout" onclick="return confirm('Check out <?= htmlspecialchars($guest['username']) ?>?')">
                                            <i class="fas fa-check-double"></i> Check Out
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-calendar-check"></i>
                        <p>No departures scheduled for today.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>

</body>
</html>