<?php
require_once "../config/database.php";
session_start();

$user_id = $_SESSION['user']['id'];

$data = json_decode(file_get_contents("php://input"), true);

$room_id = $data['room_id'];
$check_in = $data['check_in'];
$check_out = $data['check_out'];

/* 🚨 1. CHECK OVERLAP */
$stmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM bookings
    WHERE room_id = ?
    AND status IN ('reserved', 'confirmed')
    AND (
        check_in < ?
        AND check_out > ?
    )
");
$stmt->execute([$room_id, $check_out, $check_in]);

if ($stmt->fetchColumn() > 0) {
    echo json_encode([
        "success" => false,
        "message" => "Room is already booked for selected dates"
    ]);
    exit;
}
if ($check_in >= $check_out) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid date range"
    ]);
    exit;
}

/* ✅ 2. INSERT RESERVATION */
$stmt = $pdo->prepare("
    INSERT INTO bookings
    (user_id, room_id, check_in, check_out, status, payment_status, payment_method)
    VALUES (?, ?, ?, ?, 'reserved', 'pending', 'hotel')
");

$success = $stmt->execute([$user_id, $room_id, $check_in, $check_out]);

echo json_encode(["success" => $success]);
