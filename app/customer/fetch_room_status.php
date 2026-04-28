<?php
require_once __DIR__ . "/../config/database.php";

$check_in = $_GET['check_in'] ?? null;
$check_out = $_GET['check_out'] ?? null;

$query = "
    SELECT 
        r.id,
        CASE 
            WHEN EXISTS (
                SELECT 1 FROM bookings b 
                WHERE b.room_id = r.id 
                AND b.status IN ('reserved', 'approved', 'pending', 'checked_in')
                AND (
                    (b.check_in <= CURDATE() AND b.check_out >= CURDATE())
                    OR (b.check_in <= ? AND b.check_out >= ?)
                )
            ) THEN 'occupied'
            ELSE 'available'
        END as status
    FROM rooms r
";

$stmt = $pdo->prepare($query);
$stmt->execute([$check_out ?? date('Y-m-d'), $check_in ?? date('Y-m-d')]);
$rooms = $stmt->fetchAll();

header('Content-Type: application/json');
echo json_encode($rooms);
?>