<?php
require_once __DIR__ . "/../helpers/auth.php";
require_once __DIR__ . "/../config/database.php";

$user = $_SESSION["user"];
if ($user["role"] !== 'receptionist' && $user["role"] !== 'admin') {
    header("Location: ../public/index.php");
    exit;
}

$rooms = $pdo->query("
    SELECT r.*, rt.name as type_name, rt.price 
    FROM rooms r 
    JOIN room_types rt ON r.type_id = rt.id 
    ORDER BY r.room_number ASC
")->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Room Status | Receptionist</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/receptionist.css">
</head>
<body>

<div class="receptionist-layout">
    <aside class="sidebar">
        <div class="sidebar-brand">
            <i class="fas fa-hotel"></i>
            <span>Hotelio</span>
            <small>Reception</small>
        </div>
        <nav class="sidebar-nav">
            <a href="dashboard.php"><i class="fas fa-tachometer-alt"></i><span>Dashboard</span></a>
            <a href="checkin.php"><i class="fas fa-sign-in-alt"></i><span>Check In</span></a>
            <a href="checkout.php"><i class="fas fa-sign-out-alt"></i><span>Check Out</span></a>
            <a href="rooms.php" class="active"><i class="fas fa-bed"></i><span>Room Status</span></a>
            <a href="bookings.php"><i class="fas fa-calendar-alt"></i><span>All Bookings</span></a>
            <a href="walkin.php"><i class="fas fa-user-plus"></i><span>Walk-in Guest</span></a>
            <a href="guests.php"><i class="fas fa-users"></i><span>Guest Search</span></a>
        </nav>
        <div class="sidebar-footer">
            <div class="user-info"><i class="fas fa-user-circle"></i><span><?= htmlspecialchars($user['username']) ?></span></div>
            <a href="../public/logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i><span>Logout</span></a>
        </div>
    </aside>

    <main class="main-content">
        <div class="top-bar">
            <div class="welcome">
                <h1>Room Status</h1>
                <p>View all rooms and their current status</p>
            </div>
            <div class="receptionist-badge"><i class="fas fa-concierge-bell"></i> Receptionist Mode</div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-bed"></i> All Rooms</h3>
            </div>
            <div class="card-body">
                <div class="rooms-grid">
                    <?php foreach ($rooms as $room): ?>
                        <div class="room-card status-<?= $room['status'] ?>">
                            <div class="room-number">Room <?= htmlspecialchars($room['room_number']) ?></div>
                            <div class="room-type"><?= htmlspecialchars($room['type_name']) ?></div>
                            <div class="room-price">$<?= number_format($room['price'], 2) ?> / night</div>
                            <div class="room-status">
                                <span class="badge badge-<?= $room['status'] ?>">
                                    <?= ucfirst($room['status']) ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </main>
</div>

</body>
</html>