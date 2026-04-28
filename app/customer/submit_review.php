<?php
require_once "../config/database.php";
session_start();

header('Content-Type: application/json');

try {

    if (!isset($_SESSION["user"])) {
        echo json_encode(["success" => false, "message" => "Not logged in"]);
        exit;
    }

    $user = $_SESSION["user"];
    $room_id = $_POST["room_id"] ?? null;
    $rating = $_POST["rating"] ?? null;
    $comment = $_POST["comment"] ?? '';

    // 🔥 VALIDATION
    if (!$room_id || !$rating) {
        echo json_encode(["success" => false, "message" => "Missing data"]);
        exit;
    }

    // 🔥 PREVENT DUPLICATE REVIEWS
    $check = $pdo->prepare("
        SELECT COUNT(*) FROM reviews 
        WHERE user_id = ? AND room_id = ?
    ");
    $check->execute([$user["id"], $room_id]);

    if ($check->fetchColumn() > 0) {
        echo json_encode([
            "success" => false,
            "message" => "You already reviewed this room"
        ]);
        exit;
    }

    // ✅ INSERT
    $stmt = $pdo->prepare("
        INSERT INTO reviews (user_id, room_id, rating, comment)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$user["id"], $room_id, $rating, $comment]);

    // ✅ GET UPDATED STATS
    $stmt = $pdo->prepare("
        SELECT AVG(rating) as avg_rating,
               COUNT(*) as total_reviews
        FROM reviews
        WHERE room_id = ?
    ");
    $stmt->execute([$room_id]);
    $stats = $stmt->fetch();

    // 🔥 BONUS: SEND BREAKDOWN (for your animated bars)
    $breakdownStmt = $pdo->prepare("
        SELECT rating, COUNT(*) as count
        FROM reviews
        WHERE room_id = ?
        GROUP BY rating
    ");
    $breakdownStmt->execute([$room_id]);
    $breakdown = $breakdownStmt->fetchAll(PDO::FETCH_KEY_PAIR);

    echo json_encode([
        "success" => true,
        "username" => $user["username"],
        "rating" => (int)$rating,
        "comment" => htmlspecialchars($comment),
        "avg_rating" => (float)$stats["avg_rating"],
        "total_reviews" => (int)$stats["total_reviews"],
        "breakdown" => $breakdown
    ]);

} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage() // 🔥 shows real error
    ]);
}