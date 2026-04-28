<?php
require_once __DIR__ . "/../../config/database.php";

$id = $_POST['id'] ?? null;
$room_number = $_POST['room_number'];
$type_id = $_POST['type_id'];

if (!$room_number || !$type_id) {
    echo json_encode(["success" => false, "message" => "Missing fields"]);
    exit;
}

if ($id) {
    // UPDATE
    $stmt = $pdo->prepare("UPDATE rooms SET room_number=?, type_id=? WHERE id=?");
    $stmt->execute([$room_number, $type_id, $id]);
} else {
    // INSERT
    $stmt = $pdo->prepare("INSERT INTO rooms (room_number, type_id) VALUES (?, ?)");
    $stmt->execute([$room_number, $type_id]);
}

echo json_encode(["success" => true]);