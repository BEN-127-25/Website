<?php
require_once __DIR__ . "/../config/database.php";

$room_id = $_GET['room_id'] ?? null;

if (!$room_id) {
    echo json_encode([]);
    exit();
}

$stmt = $pdo->prepare("
    SELECT check_in, check_out FROM bookings
    WHERE room_id = ?
    AND status IN ('pending', 'confirmed')
");
$stmt->execute([$room_id]);

$dates = [];

while ($row = $stmt->fetch()) {
    $start = strtotime($row['check_in']);
    $end = strtotime($row['check_out']);

    for ($i = $start; $i < $end; $i += 86400) {
        $dates[] = date("Y-m-d", $i);
    }
}

echo json_encode($dates);