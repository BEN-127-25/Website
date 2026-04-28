<?php
require_once __DIR__ . "/../../config/database.php";

$id = $_POST['id'] ?? null;

if (!$id) {
    echo json_encode(["success" => false]);
    exit;
}

$stmt = $pdo->prepare("DELETE FROM rooms WHERE id=?");
$stmt->execute([$id]);

echo json_encode(["success" => true]);