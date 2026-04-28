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

// Get all occupied rooms (guests currently checked in)
$occupiedRoomsList = $pdo->prepare("
    SELECT r.id as room_id, r.room_number, rt.name as room_type, rt.price,
           b.id as booking_id, b.check_in, b.check_out, b.status as booking_status,
           u.id as user_id, u.username, u.email
    FROM rooms r
    JOIN room_types rt ON r.type_id = rt.id
    JOIN bookings b ON b.room_id = r.id
    JOIN users u ON b.user_id = u.id
    WHERE r.status = 'occupied' 
    AND b.status = 'approved'
    ORDER BY r.room_number ASC
");
$occupiedRoomsList->execute();
$occupiedList = $occupiedRoomsList->fetchAll();

// Get today's departures (scheduled check-outs)
$todayDepartures = $pdo->prepare("
    SELECT b.*, u.username, u.email, r.room_number, rt.name as room_type, rt.price
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN rooms r ON b.room_id = r.id
    JOIN room_types rt ON r.type_id = rt.id
    WHERE b.check_out = ? AND b.status = 'approved'
    ORDER BY r.room_number ASC
");
$todayDepartures->execute([$today]);
$departureList = $todayDepartures->fetchAll();

// Get recent check-outs (for history)
$recentCheckouts = $pdo->prepare("
    SELECT b.*, u.username, u.email, r.room_number, rt.name as room_type
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN rooms r ON b.room_id = r.id
    JOIN room_types rt ON r.type_id = rt.id
    WHERE b.status = 'completed'
    ORDER BY b.check_out DESC
    LIMIT 10
");
$recentCheckouts->execute();
$recentList = $recentCheckouts->fetchAll();

// Handle check-out
if (isset($_POST['check_out'])) {
    $booking_id = $_POST['booking_id'];
    $room_id = $_POST['room_id'];
    
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE bookings SET status = 'completed' WHERE id = ?")->execute([$booking_id]);
        $pdo->prepare("UPDATE rooms SET status = 'available' WHERE id = ?")->execute([$room_id]);
        $pdo->commit();
        $success = "Guest checked out successfully! Room is now available.";
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Check-out failed: " . $e->getMessage();
    }
    header("Location: checkout.php?success=" . urlencode($success ?? '') . "&error=" . urlencode($error ?? ''));
    exit;
}

// Get stats
$availableRooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'available'")->fetchColumn();
$occupiedRooms = $pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'occupied'")->fetchColumn();
$todayCheckoutsCount = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE check_out = ? AND status = 'approved'");
$todayCheckoutsCount->execute([$today]);
$todayCheckouts = $todayCheckoutsCount->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Check Out | Receptionist</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/receptionist.css">
    <style>
        .checkout-container {
            max-width: 1400px;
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
        .guest-card.departure-today {
            border-left: 4px solid var(--warning);
            background: #fffbeb;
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
        .nights-badge {
            background: #e0e7ff;
            color: var(--primary);
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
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
        .stats-mini {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-bottom: 24px;
        }
        .stat-mini-card {
            background: white;
            padding: 16px;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        .stat-mini-card .number {
            font-size: 1.8rem;
            font-weight: bold;
        }
        .stat-mini-card .label {
            font-size: 0.7rem;
            color: var(--gray-600);
            text-transform: uppercase;
        }
        .stat-mini-card.total .number { color: var(--primary); }
        .stat-mini-card.occupied .number { color: var(--warning); }
        .stat-mini-card.today .number { color: var(--success); }
        
        @media (max-width: 768px) {
            .two-columns {
                grid-template-columns: 1fr;
            }
            .stats-mini {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        .bill-summary {
            margin-top: 12px;
            background: var(--gray-50);
            padding: 10px;
            border-radius: 8px;
        }
        .bill-summary p {
            margin: 3px 0;
            font-size: 0.8rem;
        }
        .total-amount {
            font-weight: bold;
            color: var(--primary);
            font-size: 1rem !important;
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
            <a href="checkin.php">
                <i class="fas fa-sign-in-alt"></i>
                <span>Check In</span>
            </a>
            <a href="checkout.php" class="active">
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
                <h1>Check Out Guests</h1>
                <p>Process guest check-outs and view billing information</p>
            </div>
            <div class="receptionist-badge">
                <i class="fas fa-concierge-bell"></i>
                Check Out Mode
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

        <!-- Mini Stats -->
        <div class="stats-mini">
            <div class="stat-mini-card total">
                <div class="number"><?= $availableRooms ?></div>
                <div class="label">Available Rooms</div>
            </div>
            <div class="stat-mini-card occupied">
                <div class="number"><?= $occupiedRooms ?></div>
                <div class="label">Occupied Rooms</div>
            </div>
            <div class="stat-mini-card today">
                <div class="number"><?= $todayCheckouts ?></div>
                <div class="label">Scheduled Today</div>
            </div>
        </div>

        <div class="checkout-container">
            <div class="two-columns">
                <!-- Currently Occupied (Ready for Check-out) -->
                <div>
                    <h3 class="section-title">
                        <i class="fas fa-door-open" style="color: var(--warning);"></i> 
                        Currently Occupied
                        <span class="badge-count" style="margin-left: 10px;"><?= count($occupiedList) ?></span>
                    </h3>
                    
                    <?php if (count($occupiedList) > 0): ?>
                        <?php foreach ($occupiedList as $guest): 
                            $nights = (strtotime($guest['check_out']) - strtotime($guest['check_in'])) / (60*60*24);
                            $totalBill = $nights * $guest['price'];
                            $isDepartureToday = ($guest['check_out'] == $today);
                        ?>
                            <div class="guest-card <?= $isDepartureToday ? 'departure-today' : '' ?>">
                                <div class="guest-info">
                                    <h4><?= htmlspecialchars($guest['username']) ?></h4>
                                    <p><i class="fas fa-envelope"></i> <?= htmlspecialchars($guest['email']) ?></p>
                                    <p><i class="fas fa-bed"></i> Room <?= htmlspecialchars($guest['room_number']) ?> - <?= htmlspecialchars($guest['room_type']) ?></p>
                                    <div class="booking-details">
                                        <p><i class="fas fa-calendar-check"></i> Check In: <?= date('M d, Y', strtotime($guest['check_in'])) ?></p>
                                        <p><i class="fas fa-calendar-times"></i> Check Out: <?= date('M d, Y', strtotime($guest['check_out'])) ?></p>
                                        <?php if ($isDepartureToday): ?>
                                            <span class="nights-badge"><i class="fas fa-clock"></i> Departing Today</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="bill-summary">
                                        <p><i class="fas fa-moon"></i> Nights stayed: <?= $nights ?></p>
                                        <p><i class="fas fa-dollar-sign"></i> Rate per night: $<?= number_format($guest['price'], 2) ?></p>
                                        <p class="total-amount"><i class="fas fa-receipt"></i> Total Bill: $<?= number_format($totalBill, 2) ?></p>
                                    </div>
                                </div>
                                <div class="guest-action">
                                    <form method="POST">
                                        <input type="hidden" name="booking_id" value="<?= $guest['booking_id'] ?>">
                                        <input type="hidden" name="room_id" value="<?= $guest['room_id'] ?>">
                                        <button type="submit" name="check_out" class="btn-checkout" onclick="return confirm('Process check-out for <?= htmlspecialchars($guest['username']) ?>?\n\nTotal Bill: $<?= number_format($totalBill, 2) ?>\n\nRoom will become available.')">
                                            <i class="fas fa-check-double"></i> Process Check Out
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-smile-wink"></i>
                            <p>No occupied rooms!</p>
                            <small>All rooms are currently available.</small>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Scheduled Departures Today -->
                <div>
                    <h3 class="section-title">
                        <i class="fas fa-plane-departure" style="color: var(--danger);"></i> 
                        Scheduled Departures Today
                        <span class="badge-count" style="margin-left: 10px;"><?= count($departureList) ?></span>
                    </h3>
                    
                    <?php if (count($departureList) > 0): ?>
                        <?php foreach ($departureList as $guest): 
                            $nights = (strtotime($guest['check_out']) - strtotime($guest['check_in'])) / (60*60*24);
                            $totalBill = $nights * $guest['price'];
                            
                            // Check if already checked in
                            $isCheckedIn = false;
                            foreach ($occupiedList as $occupied) {
                                if ($occupied['booking_id'] == $guest['id']) {
                                    $isCheckedIn = true;
                                    break;
                                }
                            }
                        ?>
                            <div class="guest-card">
                                <div class="guest-info">
                                    <h4><?= htmlspecialchars($guest['username']) ?></h4>
                                    <p><i class="fas fa-envelope"></i> <?= htmlspecialchars($guest['email']) ?></p>
                                    <p><i class="fas fa-bed"></i> Room <?= htmlspecialchars($guest['room_number']) ?> - <?= htmlspecialchars($guest['room_type']) ?></p>
                                    <div class="booking-details">
                                        <p><i class="fas fa-calendar-check"></i> Check In: <?= date('M d, Y', strtotime($guest['check_in'])) ?></p>
                                        <p><i class="fas fa-calendar-times"></i> Check Out: <?= date('M d, Y', strtotime($guest['check_out'])) ?></p>
                                    </div>
                                    <div class="bill-summary">
                                        <p><i class="fas fa-moon"></i> Nights: <?= $nights ?></p>
                                        <p class="total-amount">Total: $<?= number_format($totalBill, 2) ?></p>
                                    </div>
                                </div>
                                <div class="guest-action">
                                    <?php if (!$isCheckedIn): ?>
                                        <span class="warning-text" style="color: var(--warning); font-size: 0.75rem;">
                                            <i class="fas fa-exclamation-triangle"></i> Not checked in yet
                                        </span>
                                    <?php else: ?>
                                        <form method="POST">
                                            <input type="hidden" name="booking_id" value="<?= $guest['id'] ?>">
                                            <input type="hidden" name="room_id" value="<?= $guest['room_id'] ?>">
                                            <button type="submit" name="check_out" class="btn-checkout" onclick="return confirm('Check out <?= htmlspecialchars($guest['username']) ?>?')">
                                                <i class="fas fa-check-double"></i> Check Out
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-calendar-check"></i>
                            <p>No departures scheduled for today.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Check-outs History -->
            <div style="margin-top: 32px;">
                <h3 class="section-title">
                    <i class="fas fa-history"></i> 
                    Recent Check-outs
                    <span class="badge-count" style="margin-left: 10px;"><?= count($recentList) ?></span>
                </h3>
                
                <?php if (count($recentList) > 0): ?>
                    <div style="background: white; border-radius: 12px; overflow: hidden;">
                        <table style="width: 100%; border-collapse: collapse;">
                            <thead style="background: var(--gray-100);">
                                <tr>
                                    <th style="padding: 12px; text-align: left;">Guest</th>
                                    <th style="padding: 12px; text-align: left;">Room</th>
                                    <th style="padding: 12px; text-align: left;">Check In</th>
                                    <th style="padding: 12px; text-align: left;">Check Out</th>
                                    <th style="padding: 12px; text-align: left;">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentList as $recent): ?>
                                    <tr style="border-bottom: 1px solid var(--gray-200);">
                                        <td style="padding: 12px;"><?= htmlspecialchars($recent['username']) ?></td>
                                        <td style="padding: 12px;">Room <?= htmlspecialchars($recent['room_number']) ?></td>
                                        <td style="padding: 12px;"><?= date('M d, Y', strtotime($recent['check_in'])) ?></td>
                                        <td style="padding: 12px;"><?= date('M d, Y', strtotime($recent['check_out'])) ?></td>
                                        <td style="padding: 12px;"><span class="badge badge-success">Completed</span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state" style="margin-top: 0;">
                        <i class="fas fa-receipt"></i>
                        <p>No recent check-outs recorded.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>

</body>
</html>