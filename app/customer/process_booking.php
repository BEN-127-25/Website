<?php
require_once __DIR__ . "/../config/database.php";

$pdo->exec("
    UPDATE bookings 
    SET status = 'cancelled'
    WHERE status = 'pending'
    AND created_at < NOW() - INTERVAL 10 MINUTE
");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

// ===============================
// 🔐 AUTH CHECK
// ===============================
if (!isset($_SESSION["user"])) {
    echo json_encode(["success" => false, "message" => "Not logged in"]);
    exit();
}

$user_id = $_SESSION["user"]["id"];
$room_id = $_POST["room_id"] ?? null;
$check_in = $_POST["check_in"] ?? null;
$check_out = $_POST["check_out"] ?? null;
$payment_option = $_POST["payment_option"] ?? "pay_later";

// ===============================
// ✅ VALIDATION
// ===============================
if (!$room_id || !$check_in || !$check_out) {
    echo json_encode(["success" => false, "message" => "Invalid input"]);
    exit();
}

if ($check_out <= $check_in) {
    echo json_encode(["success" => false, "message" => "Invalid date range"]);
    exit();
}

// ===============================
// 🚫 CHECK ROOM AVAILABILITY
// ===============================
$stmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM bookings 
    WHERE room_id = ? 
    AND status IN ('pending', 'confirmed', 'reserved')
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

if ($stmt->fetchColumn() > 0) {
    echo json_encode(["success" => false, "message" => "Room already booked"]);
    exit();
}

// ===============================
// 💰 GET ROOM PRICE
// ===============================
$stmt = $pdo->prepare("
    SELECT price 
    FROM room_types 
    JOIN rooms ON rooms.type_id = room_types.id 
    WHERE rooms.id = ?
");
$stmt->execute([$room_id]);
$room = $stmt->fetch();

if (!$room) {
    echo json_encode(["success" => false, "message" => "Room not found"]);
    exit();
}

$days = (strtotime($check_out) - strtotime($check_in)) / (60 * 60 * 24);
$total_price = $room["price"] * $days;

// ===============================
// 💳 PAY NOW (GCash via PayMongo)
// ===============================
if ($payment_option === "pay_now") {

    $amount = $total_price * 100; // cents

    $payload = json_encode([
        "data" => [
            "attributes" => [
                "amount" => $amount,
                "description" => "Hotel Booking",
                "remarks" => "Room booking",
                "redirect" => [
                    "success" => "http://localhost/hotelbookingsystem/app/customer/payment_success.php",
                    "failed" => "http://localhost/hotelbookingsystem/app/customer/payment_failed.php"
                ]
            ]
        ]
    ]);

    $ch = curl_init("https://api.paymongo.com/v1/links");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Content-Type: application/json",
        "Authorization: Basic " . base64_encode("YOUR_SECRET_KEY:")
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    $result = json_decode($response, true);

    if (!isset($result["data"]["attributes"]["checkout_url"])) {
        echo json_encode(["success" => false, "message" => "Payment error"]);
        exit();
    }

    $checkout_url = $result["data"]["attributes"]["checkout_url"];

    // Save booking as pending payment
    $stmt = $pdo->prepare("
        INSERT INTO bookings 
        (user_id, room_id, check_in, check_out, total_price, status, payment_status, payment_method) 
        VALUES (?, ?, ?, ?, ?, 'pending', 'pending', 'gcash')
    ");

    $stmt->execute([
        $user_id, $room_id, $check_in, $check_out, $total_price
    ]);

    echo json_encode([
        "success" => true,
        "redirect" => $checkout_url
    ]);
    exit();
}

// ===============================
// 🏨 PAY LATER (RESERVE)
// ===============================
else {

    $stmt = $pdo->prepare("
        INSERT INTO bookings 
        (user_id, room_id, check_in, check_out, total_price, status, payment_status, payment_method) 
        VALUES (?, ?, ?, ?, ?, 'reserved', 'pending', 'pay_later')
    ");

    $stmt->execute([
        $user_id, $room_id, $check_in, $check_out, $total_price
    ]);

    echo json_encode([
        "success" => true,
        "message" => "Room reserved successfully"
    ]);
    exit();
}