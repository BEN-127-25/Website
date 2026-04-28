<?php
require_once __DIR__ . "/../config/database.php";

header('Content-Type: application/json');

// Check if all inputs exist
if (!isset($_POST['room_id'], $_POST['check_in'], $_POST['check_out'])) {
    echo json_encode([
        "available" => false,
        "message" => "Invalid input"
    ]);
    exit;
}

$room_id = $_POST['room_id'];
$check_in = $_POST['check_in'];
$check_out = $_POST['check_out'];

// Validate dates
if ($check_in >= $check_out) {
    echo json_encode([
        "available" => false,
        "message" => "Invalid date range"
    ]);
    exit;
}

// Check conflict
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM bookings
    WHERE room_id = ?
    AND status != 'cancelled'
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
    echo json_encode([
        "available" => false,
        "message" => "Room already booked"
    ]);
} else {
    echo json_encode([
        "available" => true
    ]);
}