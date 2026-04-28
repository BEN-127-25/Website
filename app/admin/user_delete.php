<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/auth.php";
admin_only();

$id = $_GET["id"] ?? null;

if ($id) {
    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
    $stmt->execute([$id]);
}

header("Location: users.php");
exit;
