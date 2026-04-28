<?php
require_once __DIR__ . "/../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION["user"])) {
    echo json_encode(["success" => false, "message" => "Not authenticated"]);
    exit();
}

$user = $_SESSION["user"];
$userId = $user["id"];
$bookingId = $_POST["booking_id"] ?? 0;

if (!$bookingId) {
    echo json_encode(["success" => false, "message" => "Invalid booking ID"]);
    exit();
}

// Verify booking belongs to this user
$stmt = $pdo->prepare("SELECT id, status FROM bookings WHERE id = ? AND user_id = ?");
$stmt->execute([$bookingId, $userId]);
$booking = $stmt->fetch();

if (!$booking) {
    echo json_encode(["success" => false, "message" => "Booking not found"]);
    exit();
}

// Check if booking can be cancelled (only pending/approved bookings)
if (!in_array($booking["status"], ["reserved", "approved", "pending"])) {
    echo json_encode(["success" => false, "message" => "This booking cannot be cancelled"]);
    exit();
}

// Update booking status
$stmt = $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ?");
$result = $stmt->execute([$bookingId]);

if ($result) {
    echo json_encode(["success" => true, "message" => "Booking cancelled successfully"]);
} else {
    echo json_encode(["success" => false, "message" => "Failed to cancel booking"]);
}
?>