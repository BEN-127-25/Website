<?php
session_start();
require_once "../config/database.php";

// Check if user is logged in
if (!isset($_SESSION["user"])) {
    header("Location: ../public/login.php");
    exit();
}

$user = $_SESSION["user"];

// Get room_id
if (!isset($_GET["room_id"])) {
    echo "Invalid room.";
    exit();
}

$room_id = $_GET["room_id"];

// Get room details
$stmt = $pdo->prepare("
SELECT rooms.id, rooms.room_number, room_types.name, room_types.price
FROM rooms
JOIN room_types ON rooms.type_id = room_types.id
WHERE rooms.id = ?
");
$stmt->execute([$room_id]);
$room = $stmt->fetch();

if (!$room) {
    echo "Room not found.";
    exit();
}

// Handle booking
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $check_in = $_POST["check_in"];
    $check_out = $_POST["check_out"];

    // Calculate days
    $days = (strtotime($check_out) - strtotime($check_in)) / (60 * 60 * 24);

    // ✅ VALIDATION FIRST
    if ($days <= 0) {
        $error = "Invalid dates selected.";
    } 
    elseif ($check_in < date("Y-m-d")) {
        $error = "Check-in cannot be in the past.";
    } 
    else {

        // ✅ CHECK FOR BOOKING CONFLICT
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM bookings
            WHERE room_id = ?
            AND status IN ('pending', 'confirmed')
            AND (
                (check_in <= ? AND check_out > ?) OR
                (check_in < ? AND check_out >= ?) OR
                (check_in >= ? AND check_out <= ?)
            )
        ");

        $stmt->execute([
            $room_id,
            $check_in, $check_in,
            $check_out, $check_out,
            $check_in, $check_out
        ]);

        $conflict = $stmt->fetchColumn();

        if ($conflict > 0) {
            $error = "Room is already booked for selected dates.";
        } 
        else {
            // ✅ INSERT BOOKING
            $total_price = $room["price"] * $days;

            $stmt = $pdo->prepare("
                INSERT INTO bookings (user_id, room_id, check_in, check_out, total_price, status, created_at)
                VALUES (?, ?, ?, ?, ?, 'pending', NOW())
            ");

            $stmt->execute([
                $user["id"],
                $room_id,
                $check_in,
                $check_out,
                $total_price
            ]);

            header("Location: dashboard.php?success=1");
            exit();
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Book Room</title>
    <link rel="stylesheet" href="../assets/css/customer.css">
</head>

<body>

<div class="booking-container">

    <h2>Book Room</h2>

    <div class="room-summary">
        <p><strong>Room:</strong> <?= $room["name"] ?></p>
        <p><strong>Room Number:</strong> <?= $room["room_number"] ?></p>
        <p><strong>Price per night:</strong> ₱<?= $room["price"] ?></p>
    </div>

    <?php if (isset($error)) { ?>
        <p style="color:red;"><?= $error ?></p>
    <?php } ?>

    <form method="POST">

        <label>Check-in Date</label>
        <input type="date" name="check_in" required>

        <label>Check-out Date</label>
        <input type="date" name="check_out" required>

        <button type="submit">Confirm Booking</button>

    </form>

</div>

</body>
</html>