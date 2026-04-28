<?php
require_once __DIR__ . "/../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION["user"])) {
    echo json_encode(["success" => false]);
    exit();
}

$bookingId = $_GET["booking_id"] ?? 0;
$userId = $_SESSION["user"]["id"];

$stmt = $pdo->prepare("SELECT room_id FROM bookings WHERE id = ? AND user_id = ?");
$stmt->execute([$bookingId, $userId]);
$booking = $stmt->fetch();

if ($booking) {
    echo json_encode(["success" => true, "room_id" => $booking["room_id"]]);
} else {
    echo json_encode(["success" => false]);
}
?>