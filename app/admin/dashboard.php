<?php
require_once __DIR__ . "/../helpers/auth.php";
require_once __DIR__ . "/../config/database.php";

admin_required();
$user = $_SESSION["user"];

/* AUTO RELEASE ROOMS AFTER CHECKOUT */
date_default_timezone_set('Asia/Manila');
$today = date("Y-m-d");

// Get bookings that already passed checkout
$stmt = $pdo->prepare("
    SELECT id, room_id 
    FROM bookings
    WHERE status = 'approved'
    AND check_out <= ?
");

$stmt->execute([$today]);
$expiredBookings = $stmt->fetchAll();

foreach ($expiredBookings as $booking) {

    // 1️⃣ Mark booking as completed
    $updateBooking = $pdo->prepare("
        UPDATE bookings
        SET status = 'completed'
        WHERE id = ?
    ");
    $updateBooking->execute([$booking['id']]);

    // 2️⃣ Set room back to available
    $updateRoom = $pdo->prepare("
        UPDATE rooms
        SET status = 'available'
        WHERE id = ?
    ");
    $updateRoom->execute([$booking['room_id']]);
}

$page = $_GET["page"] ?? "home";

/* DASHBOARD STATS */
$totalUsers = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$totalRooms = $pdo->query("SELECT COUNT(*) FROM rooms")->fetchColumn();
$totalBookings = $pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
$todayCheckins = $pdo->query("
    SELECT COUNT(*) FROM bookings
    WHERE check_in = CURDATE()
")->fetchColumn();

/* TOTAL REVENUE (Approved Bookings Only, Based on Nights Stayed) */
$totalRevenue = $pdo->query("
    SELECT SUM(DATEDIFF(b.check_out, b.check_in) * rt.price)
    FROM bookings b
    JOIN rooms r ON b.room_id = r.id
    JOIN room_types rt ON r.type_id = rt.id
    WHERE b.status IN ('approved', 'completed')
")->fetchColumn();

/* BOOKINGS PER MONTH */
$monthlyBookings = $pdo->query("
    SELECT MONTH(check_in) as month, COUNT(*) as total
    FROM bookings
    GROUP BY MONTH(check_in)
")->fetchAll(PDO::FETCH_KEY_PAIR);


/* DELETE USER */
if (isset($_GET["delete_user"])) {
    $stmt = $pdo->prepare("DELETE FROM users WHERE id=?");
    $stmt->execute([$_GET["delete_user"]]);
    header("Location: dashboard.php?page=users");
    exit;
}

/* ADD ROOM */
if (isset($_POST['add_room'])) {

    $room_number = trim($_POST['room_number']);
    $type_id = $_POST['type_id'];
    $status = 'available';
    $image = null;

    // Handle image upload
    if (isset($_FILES['room_image']) && $_FILES['room_image']['error'] === 0) {
        $uploadDir = __DIR__ . "/../../assets/images/rooms/";
        
        // Create directory if it doesn't exist
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $ext = strtolower(pathinfo($_FILES['room_image']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        
        if (in_array($ext, $allowed)) {
            $image = "room_" . time() . "_" . rand(1000, 9999) . "." . $ext;
            move_uploaded_file($_FILES['room_image']['tmp_name'], $uploadDir . $image);
        }
    }

    if (!empty($room_number) && !empty($type_id)) {

        // Check if room number already exists
        $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM rooms WHERE room_number = ?");
        $checkStmt->execute([$room_number]);

        if ($checkStmt->fetchColumn() > 0) {
            echo "<script>alert('Room number already exists!');</script>";
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO rooms (room_number, type_id, status, image)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$room_number, $type_id, $status, $image]);
            echo "<script>alert('Room added successfully!');</script>";
            echo "<script>window.location.href='?page=rooms';</script>";
        }
    }
}

/* ADD ROOM TYPE */
if (isset($_POST['add_type'])) {

    $name = $_POST['type_name'];
    $price = $_POST['price'];

    if (!empty($name) && !empty($price)) {

        $stmt = $pdo->prepare("
            INSERT INTO room_types (name, price)
            VALUES (?, ?)
        ");
        $stmt->execute([$name, $price]);

        echo "<script>alert('Room type added successfully!');</script>";
    }
}

/* UPDATE BOOKING */
if (isset($_POST['update_booking'])) {

    $booking_id = $_POST['booking_id'];
    $user_id = $_POST['user_id'];
    $room_id = $_POST['room_id'];
    $check_in = $_POST['check_in'];
    $check_out = $_POST['check_out'];

    $today = date("Y-m-d");

    if (!$user_id || !$room_id || !$check_in || !$check_out) {
        die("All fields are required.");
    }

    if ($check_in < $today) {
        die("Check-in date cannot be in the past.");
    }

    if ($check_out <= $check_in) {
        die("Check-out must be after check-in.");
    }

    // Prevent overlap (exclude current booking)
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM bookings
        WHERE room_id = ?
        AND id != ?
        AND status != 'cancelled'
        AND (
            check_in < ?
            AND check_out > ?
        )
    ");

    $stmt->execute([$room_id, $booking_id, $check_out, $check_in]);

    if ($stmt->fetchColumn() > 0) {
        die("Room is already booked for those dates.");
    }

    $stmt = $pdo->prepare("
        UPDATE bookings
        SET user_id = ?, room_id = ?, check_in = ?, check_out = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $user_id,
        $room_id,
        $check_in,
        $check_out,
        $booking_id
    ]);

    header("Location: dashboard.php?page=bookings");
    exit();
}   

/* UPDATE ROOM */
if (isset($_POST['update_room'])) {

    $room_id = $_POST['room_id'];
    $room_number = trim($_POST['room_number']);
    $type_id = $_POST['type_id'];
    $status = $_POST['status'];
    $image = $_POST['existing_image'] ?? null;

    // Handle new image upload
    if (isset($_FILES['room_image']) && $_FILES['room_image']['error'] === 0) {
        $uploadDir = __DIR__ . "/../../assets/images/rooms/";
        
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $ext = strtolower(pathinfo($_FILES['room_image']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        
        if (in_array($ext, $allowed)) {
            // Delete old image if exists
            if (!empty($_POST['existing_image']) && file_exists($uploadDir . $_POST['existing_image'])) {
                unlink($uploadDir . $_POST['existing_image']);
            }
            
            $image = "room_" . time() . "_" . rand(1000, 9999) . "." . $ext;
            move_uploaded_file($_FILES['room_image']['tmp_name'], $uploadDir . $image);
        }
    }

    if (!empty($room_number) && !empty($type_id)) {

        // Check duplicate
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM rooms
            WHERE room_number = ? AND id != ?
        ");
        $stmt->execute([$room_number, $room_id]);

        if ($stmt->fetchColumn() > 0) {
            echo "<script>alert('Room number already exists.');</script>";
        } else {
            $stmt = $pdo->prepare("
                UPDATE rooms
                SET room_number = ?, type_id = ?, status = ?, image = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $room_number,
                $type_id,
                $status,
                $image,
                $room_id
            ]);
            echo "<script>alert('Room updated successfully!');</script>";
            echo "<script>window.location.href='?page=rooms';</script>";
        }
    }
}
/* DELETE ROOM (FROM EDIT MODE) */
if (isset($_POST['delete_room'])) {

    $stmt = $pdo->prepare("DELETE FROM rooms WHERE id = ?");
    $stmt->execute([$_POST['room_id']]);

    header("Location: dashboard.php?page=rooms");
    exit();
}

/* ADD BOOKING */
if (isset($_POST["add_booking"])) {

    $user_id   = $_POST["user_id"] ?? null;
    $room_id   = $_POST["room_id"] ?? null;
    $check_in  = $_POST["check_in"] ?? null;
    $check_out = $_POST["check_out"] ?? null;

    $today = date("Y-m-d");

    if (!$user_id || !$room_id || !$check_in || !$check_out) {
        die("All fields are required.");
    }

    if ($check_in < $today) {
        die("Check-in date cannot be in the past.");
    }

    if ($check_out <= $check_in) {
        die("Check-out date must be after check-in date.");
    }

    // Prevent double booking
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM bookings
        WHERE room_id = ?
        AND status != 'cancelled'
        AND (
            check_in < ?
            AND check_out > ?
        )
    ");

    $stmt->execute([$room_id, $check_out, $check_in]);

    if ($stmt->fetchColumn() > 0) {
        die("Room is already booked for those dates.");
    }

    $stmt = $pdo->prepare("
        INSERT INTO bookings (user_id, room_id, check_in, check_out, status)
        VALUES (?, ?, ?, ?, 'pending')
    ");

    $stmt->execute([
        $user_id,
        $room_id,
        $check_in,
        $check_out
    ]);

    header("Location: dashboard.php?page=bookings");
    exit();
}

if (isset($_POST['delete_booking'])) {

    $booking_id = $_POST['booking_id'];

    $stmt = $pdo->prepare("SELECT room_id, status FROM bookings WHERE id=?");
    $stmt->execute([$booking_id]);
    $booking = $stmt->fetch();

    if ($booking && $booking['status'] === 'approved') {
        $pdo->prepare("UPDATE rooms SET status='available' WHERE id=?")
            ->execute([$booking['room_id']]);
    }

    $pdo->prepare("DELETE FROM bookings WHERE id=?")
        ->execute([$booking_id]);

    header("Location: dashboard.php?page=bookings");
    exit();
}


/* APPROVE BOOKING */
if (isset($_GET["approve"])) {

    $stmt = $pdo->prepare("SELECT room_id FROM bookings WHERE id=?");
    $stmt->execute([$_GET["approve"]]);
    $roomId = $stmt->fetchColumn();

    $stmt = $pdo->prepare("UPDATE bookings SET status='approved' WHERE id=?");
    $stmt->execute([$_GET["approve"]]);

    $stmt = $pdo->prepare("UPDATE rooms SET status='occupied' WHERE id=?");
    $stmt->execute([$roomId]);

    header("Location: dashboard.php?page=bookings");
    exit;
}


/* CANCEL BOOKING */
if (isset($_GET["cancel"])) {

    $stmt = $pdo->prepare("SELECT room_id, status FROM bookings WHERE id=?");
    $stmt->execute([$_GET["cancel"]]);
    $booking = $stmt->fetch();

    if ($booking && $booking['status'] === 'approved') {
        $pdo->prepare("UPDATE rooms SET status='available' WHERE id=?")
            ->execute([$booking['room_id']]);
    }

    $stmt = $pdo->prepare("UPDATE bookings SET status='cancelled' WHERE id=?");
    $stmt->execute([$_GET["cancel"]]);

    header("Location: dashboard.php?page=bookings");
    exit;
}

/* UPDATE PROFILE - FIXED FOR IMAGE UPLOAD */
if (isset($_POST["update_profile"])) {
    $newUsername = trim($_POST["username"]);
    $newEmail = trim($_POST["email"]);
    $newPassword = $_POST["password"];
    $imageName = $user["image"] ?? null;

    // Debugging - remove after testing
    error_log("=== PROFILE UPDATE START ===");
    error_log("File upload present: " . (isset($_FILES["profile_image"]) ? "Yes" : "No"));
    if (isset($_FILES["profile_image"])) {
        error_log("File error code: " . $_FILES["profile_image"]["error"]);
        error_log("File name: " . $_FILES["profile_image"]["name"]);
        error_log("File tmp name: " . $_FILES["profile_image"]["tmp_name"]);
    }

    // Handle image upload
    if (isset($_FILES["profile_image"]) && $_FILES["profile_image"]["error"] === 0) {
        
        // CORRECTED PATH - absolute path from this file's location
        // dashboard.php is in: app/admin/
        // images should go to: app/assets/images/
        $uploadDir = __DIR__ . "/../assets/images/";
        
        error_log("Upload directory: " . $uploadDir);
        
        // Create directory if it doesn't exist
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
            error_log("Created directory: " . $uploadDir);
        }
        
        // Check if directory is writable
        if (!is_writable($uploadDir)) {
            error_log("Directory NOT writable: " . $uploadDir);
            chmod($uploadDir, 0777);
        }
        
        $ext = strtolower(pathinfo($_FILES["profile_image"]["name"], PATHINFO_EXTENSION));
        $allowed = ["jpg", "jpeg", "png", "gif", "webp"];
        
        error_log("File extension: " . $ext);
        
        if (in_array($ext, $allowed)) {
            // Delete old image if exists
            if (!empty($user["image"]) && file_exists($uploadDir . $user["image"])) {
                unlink($uploadDir . $user["image"]);
                error_log("Deleted old image: " . $user["image"]);
            }
            
            // Generate unique filename
            $imageName = "profile_" . time() . "_" . rand(1000, 9999) . "." . $ext;
            $targetFile = $uploadDir . $imageName;
            
            error_log("Target file: " . $targetFile);
            
            // Move uploaded file
            if (move_uploaded_file($_FILES["profile_image"]["tmp_name"], $targetFile)) {
                error_log("SUCCESS: File uploaded to " . $targetFile);
            } else {
                error_log("FAILED: Could not move uploaded file");
                $imageName = $user["image"] ?? null;
            }
        } else {
            error_log("Invalid file type: " . $ext);
            $imageName = $user["image"] ?? null;
        }
    } else {
        error_log("No file uploaded or upload error");
    }

    // Update database
    try {
        if (!empty($newPassword)) {
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET username = ?, email = ?, password = ?, image = ? WHERE id = ?");
            $result = $stmt->execute([$newUsername, $newEmail, $hashedPassword, $imageName, $user["id"]]);
            error_log("Database update with password: " . ($result ? "Success" : "Failed"));
        } else {
            $stmt = $pdo->prepare("UPDATE users SET username = ?, email = ?, image = ? WHERE id = ?");
            $result = $stmt->execute([$newUsername, $newEmail, $imageName, $user["id"]]);
            error_log("Database update without password: " . ($result ? "Success" : "Failed"));
        }

        // Update session data
        $_SESSION["user"]["username"] = $newUsername;
        $_SESSION["user"]["email"] = $newEmail;
        $_SESSION["user"]["image"] = $imageName;

        error_log("Session updated - image: " . $imageName);
        error_log("=== PROFILE UPDATE END ===");

        header("Location: dashboard.php?page=profile&success=1");
        exit();
    } catch (PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        die("Database error: " . $e->getMessage());
    }
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Grand Haven</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>

<div class="sidebar">
    <div class="sidebar-brand">
        <i class="fas fa-hotel"></i>
        <span>Grand Haven</span>
    </div>
    <div class="sidebar-nav">
        <a href="?page=home" class="<?= $page === 'home' ? 'active' : '' ?>"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="?page=users" class="<?= $page === 'users' ? 'active' : '' ?>"><i class="fas fa-users"></i> Users</a>
        <a href="?page=rooms" class="<?= $page === 'rooms' ? 'active' : '' ?>"><i class="fas fa-bed"></i> Rooms</a>
        <a href="?page=bookings" class="<?= $page === 'bookings' ? 'active' : '' ?>"><i class="fas fa-calendar-check"></i> Bookings</a>
        <a href="?page=profile" class="<?= $page === 'profile' ? 'active' : '' ?>"><i class="fas fa-user-cog"></i> Profile</a>
        <a href="../public/logout.php" class="logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
</div>

<div class="main-content">
    <div class="top-bar">
        <div class="welcome">
            <h2>Welcome back, <?= htmlspecialchars($user["username"]) ?>!</h2>
            <p>Here's what's happening with your hotel today.</p>
        </div>
        <div class="admin-badge">
            <i class="fas fa-shield-alt"></i> Admin Access
        </div>
    </div>

    <div class="content-wrapper">
        <?php if ($page === "home"): ?>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-info">
                        <h3>Total Users</h3>
                        <p><?= $totalUsers ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon green">
                        <i class="fas fa-bed"></i>
                    </div>
                    <div class="stat-info">
                        <h3>Total Rooms</h3>
                        <p><?= $totalRooms ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon orange">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div class="stat-info">
                        <h3>Total Bookings</h3>
                        <p><?= $totalBookings ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon purple">
                        <i class="fas fa-dollar-sign"></i>
                    </div>
                    <div class="stat-info">
                        <h3>Total Revenue</h3>
                        <p>$<?= number_format($totalRevenue ?? 0, 2) ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon red">
                        <i class="fas fa-calendar-day"></i>
                    </div>
                    <div class="stat-info">
                        <h3>Today's Check-ins</h3>
                        <p><?= $todayCheckins ?></p>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-chart-bar"></i> Bookings Per Month</h3>
                </div>
                <div class="card-body">
                    <canvas id="bookingChart" height="100"></canvas>
                </div>
            </div>

            <script>
            new Chart(document.getElementById('bookingChart'), {
                type: 'bar',
                data: {
                    labels: ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'],
                    datasets: [{
                        label: 'Bookings',
                        data: [
                            <?= $monthlyBookings[1] ?? 0 ?>,
                            <?= $monthlyBookings[2] ?? 0 ?>,
                            <?= $monthlyBookings[3] ?? 0 ?>,
                            <?= $monthlyBookings[4] ?? 0 ?>,
                            <?= $monthlyBookings[5] ?? 0 ?>,
                            <?= $monthlyBookings[6] ?? 0 ?>,
                            <?= $monthlyBookings[7] ?? 0 ?>,
                            <?= $monthlyBookings[8] ?? 0 ?>,
                            <?= $monthlyBookings[9] ?? 0 ?>,
                            <?= $monthlyBookings[10] ?? 0 ?>,
                            <?= $monthlyBookings[11] ?? 0 ?>,
                            <?= $monthlyBookings[12] ?? 0 ?>
                        ],
                        backgroundColor: '#4f46e5',
                        borderRadius: 8,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    plugins: {
                        legend: {
                            display: false
                        }
                    }
                }
            });
            </script>

        <?php elseif ($page === "users"): 

        $search = $_GET["search"] ?? "";

        if ($search) {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username LIKE :search");
            $stmt->execute(["search" => "%$search%"]);
            $users = $stmt->fetchAll();
        } else {
            $users = $pdo->query("SELECT * FROM users")->fetchAll();
        }
        ?>

      <div class="card">
    <div class="card-header">
        <h3><i class="fas fa-users"></i> Users Management</h3>
        <div style="display: flex; gap: 15px; align-items: center; margin-left: auto;">
            <button class="btn-primary" onclick="location.href='user_create.php'">
                <i class="fas fa-plus"></i> Add User
            </button>
            <form method="GET" class="search-form" style="margin: 0;">
                <input type="hidden" name="page" value="users">
                <div class="search-wrapper">
                    <i class="fas fa-search"></i>
                    <input type="text" name="search" placeholder="Search by username..." value="<?= htmlspecialchars($search ?? "") ?>">
                </div>
                <button type="submit" class="btn-primary">Search</button>
                <a href="?page=users" class="btn-secondary">Reset</a>
            </form>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr><th>ID</th><th>Username</th><th>Role</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $u): ?>
                            <tr>
                                <td><?= $u["id"] ?></td>
                                <td><?= htmlspecialchars($u["username"]) ?></td>
                                <td><span class="badge <?= $u['role'] === 'admin' ? 'badge-primary' : 'badge-secondary' ?>"><?= $u["role"] ?></span></td>
                                <td>
                                    <a href="?page=users&delete_user=<?= $u["id"] ?>" class="btn-icon delete" onclick="return confirm('Delete this user?')"><i class="fas fa-trash-alt"></i> Delete</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

       <?php elseif ($page === "rooms"): 

    $rooms = $pdo->query("
        SELECT r.*, rt.name AS type_name, rt.price AS price
        FROM rooms r
        JOIN room_types rt ON r.type_id = rt.id
        ORDER BY r.id DESC
    ")->fetchAll();

    $roomTypes = $pdo->query("
        SELECT id, name, price FROM room_types
    ")->fetchAll();
    
    // Handle room status filter for rooms page
    $roomStatusFilter = $_GET['room_status'] ?? '';
    $roomSearchFilter = $_GET['room_search'] ?? '';

    $roomQuery = "
        SELECT r.*, rt.name AS type_name, rt.price
        FROM rooms r
        JOIN room_types rt ON r.type_id = rt.id
    ";

    $conditions = [];
    $params = [];

    if (!empty($roomStatusFilter)) {
        $conditions[] = "r.status = ?";
        $params[] = $roomStatusFilter;
    }

    if (!empty($roomSearchFilter)) {
        $conditions[] = "r.room_number LIKE ?";
        $params[] = "%$roomSearchFilter%";
    }

    if (!empty($conditions)) {
        $roomQuery .= " WHERE " . implode(" AND ", $conditions);
    }

    $roomQuery .= " ORDER BY r.id DESC";

    $stmt = $pdo->prepare($roomQuery);
    $stmt->execute($params);
    $rooms = $stmt->fetchAll();
    
    $editRoom = null;
    if (isset($_GET['edit_room'])) {
        $stmt = $pdo->prepare("SELECT * FROM rooms WHERE id = ?");
        $stmt->execute([$_GET['edit_room']]);
        $editRoom = $stmt->fetch();
    }
?>

<style>
    .add-room-btn {
        background: #4f46e5;
        color: white;
        border: none;
        padding: 8px 16px;
        border-radius: 8px;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
    }
    .add-room-btn:hover {
        background: #4338ca;
    }
    .room-modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.5);
        justify-content: center;
        align-items: center;
        z-index: 1000;
    }
    .room-modal-content {
        background: white;
        border-radius: 16px;
        width: 90%;
        max-width: 500px;
        max-height: 90vh;
        overflow-y: auto;
    }
    .room-modal-header {
        padding: 20px;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .room-modal-header h3 {
        margin: 0;
        font-size: 1.25rem;
    }
    .room-modal-close {
        background: none;
        border: none;
        font-size: 24px;
        cursor: pointer;
        color: #94a3b8;
    }
    .room-modal-body {
        padding: 20px;
    }
    .room-modal-footer {
        padding: 16px 20px;
        border-top: 1px solid #e2e8f0;
        display: flex;
        gap: 12px;
        justify-content: flex-end;
    }
    .form-group {
        margin-bottom: 16px;
    }
    .form-group label {
        display: block;
        margin-bottom: 6px;
        font-size: 13px;
        font-weight: 500;
        color: #475569;
    }
    .form-group input, .form-group select {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        font-size: 14px;
    }
    .form-group input:focus, .form-group select:focus {
        outline: none;
        border-color: #4f46e5;
    }
    .btn-cancel {
        background: #f1f5f9;
        color: #475569;
        border: none;
        padding: 8px 20px;
        border-radius: 8px;
        cursor: pointer;
    }
    .btn-save {
        background: #4f46e5;
        color: white;
        border: none;
        padding: 8px 20px;
        border-radius: 8px;
        cursor: pointer;
    }
    .btn-save:hover {
        background: #4338ca;
    }
    .delete-btn {
        background: none;
        border: none;
        color: #ef4444;
        cursor: pointer;
        margin-left: 10px;
    }
    .delete-btn:hover {
        color: #dc2626;
    }
</style>

<div class="card">
    <div class="card-header">
        <h3><i class="fas fa-bed"></i> Rooms Management</h3>
        <button class="add-room-btn" onclick="openAddRoomModal()">
            <i class="fas fa-plus"></i> Add Room
        </button>
    </div>
    <div class="card-body">
        <!-- Edit Room Form -->
        <?php if ($editRoom): ?>
            <div class="form-container" style="margin-bottom: 20px; background: #f8fafc; padding: 20px; border-radius: 8px;">
                <h4>Edit Room</h4>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="room_id" value="<?= $editRoom['id'] ?>">
                    <input type="hidden" name="existing_image" value="<?= $editRoom['image'] ?? '' ?>">
                    
                    <div class="form-group">
                        <label>Room Number</label>
                        <input type="text" name="room_number" value="<?= htmlspecialchars($editRoom['room_number']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Room Type</label>
                        <select name="type_id" required>
                            <?php foreach ($roomTypes as $type): ?>
                                <option value="<?= $type['id'] ?>" <?= $type['id'] == $editRoom['type_id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($type['name']) ?> - $<?= number_format($type['price'], 2) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <?php if (!empty($editRoom['image'])): ?>
                        <div class="form-group">
                            <label>Current Image</label>
                            <div style="margin-top: 5px;">
                                <img src="../../assets/images/rooms/<?= $editRoom['image'] ?>" alt="Room Image" style="width: 150px; height: 100px; object-fit: cover; border-radius: 8px;">
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label>New Image (optional)</label>
                        <input type="file" name="room_image" accept="image/jpeg,image/png,image/webp,image/gif">
                        <small style="font-size: 11px; color: var(--text-secondary);">Leave empty to keep current image</small>
                    </div>
                    
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status">
                            <option value="available" <?= $editRoom['status'] == 'available' ? 'selected' : '' ?>>Available</option>
                            <option value="occupied" <?= $editRoom['status'] == 'occupied' ? 'selected' : '' ?>>Occupied</option>
                            <option value="maintenance" <?= $editRoom['status'] == 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
                        </select>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" name="update_room" class="btn-primary"><i class="fas fa-save"></i> Update Room</button>
                        <a href="?page=rooms" class="btn-secondary"><i class="fas fa-times"></i> Cancel</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>
        
        <!-- Room Filter Form -->
        <div style="margin-bottom: 20px;">
            <form method="GET" class="filter-form">
                <input type="hidden" name="page" value="rooms">
                <div class="filter-group">
                    <input type="text" name="room_search" placeholder="Search room number..." value="<?= htmlspecialchars($roomSearchFilter) ?>">
                    <select name="room_status">
                        <option value="">All Status</option>
                        <option value="available" <?= $roomStatusFilter == 'available' ? 'selected' : '' ?>>Available</option>
                        <option value="occupied" <?= $roomStatusFilter == 'occupied' ? 'selected' : '' ?>>Occupied</option>
                        <option value="maintenance" <?= $roomStatusFilter == 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
                    </select>
                    <button type="submit" class="btn-primary">Filter Rooms</button>
                    <a href="?page=rooms" class="btn-secondary">Reset</a>
                </div>
            </form>
        </div>

        <!-- Rooms Table -->
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Room Number</th>
                        <th>Type</th>
                        <th>Price</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($rooms) > 0): ?>
                        <?php foreach ($rooms as $r): ?>
                        <tr>
                            <td><?= $r["id"] ?></td>
                            <td><?= htmlspecialchars($r["room_number"]) ?></td>
                            <td><?= htmlspecialchars($r["type_name"]) ?></td>
                            <td>$<?= number_format($r["price"], 2) ?></td>
                            <td><span class="badge <?= $r['status'] === 'available' ? 'badge-success' : ($r['status'] === 'occupied' ? 'badge-warning' : 'badge-danger') ?>"><?= ucfirst($r["status"]) ?></span></td>
                            <td>
                                <a href="?page=rooms&edit_room=<?= $r["id"] ?>" class="btn-icon edit"><i class="fas fa-edit"></i> Edit</a>
                                <button onclick="deleteRoom(<?= $r['id'] ?>)" class="delete-btn" title="Delete Room">
                                    <i class="fas fa-trash"></i> Delete
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" style="text-align: center;">No rooms found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add Room Modal -->
<div id="addRoomModal" class="room-modal">
    <div class="room-modal-content">
        <div class="room-modal-header">
            <h3><i class="fas fa-plus-circle"></i> Add New Room</h3>
            <button class="room-modal-close" onclick="closeAddRoomModal()">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <div class="room-modal-body">
                <div class="form-group">
                    <label>Room Number *</label>
                    <input type="text" name="room_number" placeholder="e.g., 101, 202, 301" required>
                </div>
                <div class="form-group">
                    <label>Room Type *</label>
                    <select name="type_id" required>
                        <option value="">-- Select Room Type --</option>
                        <?php foreach ($roomTypes as $type): ?>
                            <option value="<?= $type['id'] ?>">
                                <?= htmlspecialchars($type['name']) ?> - $<?= number_format($type['price'], 2) ?> per night
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Room Image (optional)</label>
                    <input type="file" name="room_image" accept="image/jpeg,image/png,image/webp,image/gif">
                    <small style="font-size: 11px; color: #64748b;">Recommended: JPG, PNG, or WEBP, max 2MB</small>
                </div>
            </div>
            <div class="room-modal-footer">
                <button type="button" class="btn-cancel" onclick="closeAddRoomModal()">Cancel</button>
                <button type="submit" name="add_room" class="btn-save">Add Room</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddRoomModal() {
    document.getElementById('addRoomModal').style.display = 'flex';
}

function closeAddRoomModal() {
    document.getElementById('addRoomModal').style.display = 'none';
}

function deleteRoom(roomId) {
    if (confirm('Are you sure you want to delete this room? This action cannot be undone.')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = '<input type="hidden" name="room_id" value="' + roomId + '"><input type="hidden" name="delete_room" value="1">';
        document.body.appendChild(form);
        form.submit();
    }
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById('addRoomModal');
    if (event.target === modal) {
        closeAddRoomModal();
    }
}

// Close modal with Escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        const modal = document.getElementById('addRoomModal');
        if (modal.style.display === 'flex') {
            closeAddRoomModal();
        }
    }
});
</script>





        

        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-bed"></i> Rooms Management</h3>
            </div>
            <div class="card-body">
                <?php if ($editRoom): ?>
    <h4>Edit Room</h4>
    <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="room_id" value="<?= $editRoom['id'] ?>">
        <input type="hidden" name="existing_image" value="<?= $editRoom['image'] ?? '' ?>">
        
        <div class="form-group">
            <label>Room Number</label>
            <input type="text" name="room_number" value="<?= htmlspecialchars($editRoom['room_number']) ?>" required>
        </div>
        <div class="form-group">
            <label>Room Type</label>
            <select name="type_id" required>
                <?php foreach ($roomTypes as $type): ?>
                    <option value="<?= $type['id'] ?>" <?= $type['id'] == $editRoom['type_id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($type['name']) ?> - $<?= number_format($type['price'], 2) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <!-- Current Image Preview -->
        <?php if (!empty($editRoom['image'])): ?>
            <div class="form-group">
                <label>Current Image</label>
                <div style="margin-top: 5px;">
                    <img src="../../assets/images/rooms/<?= $editRoom['image'] ?>" alt="Room Image" style="width: 150px; height: 100px; object-fit: cover; border-radius: 8px;">
                </div>
            </div>
        <?php endif; ?>
        
        <div class="form-group">
            <label>New Image (optional)</label>
            <input type="file" name="room_image" accept="image/jpeg,image/png,image/webp,image/gif">
            <small style="font-size: 11px; color: var(--text-secondary);">Leave empty to keep current image</small>
        </div>
        
        <div class="form-group">
            <label>Status</label>
            <select name="status">
                <option value="available" <?= $editRoom['status'] == 'available' ? 'selected' : '' ?>>Available</option>
                <option value="occupied" <?= $editRoom['status'] == 'occupied' ? 'selected' : '' ?>>Occupied</option>
                <option value="maintenance" <?= $editRoom['status'] == 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
            </select>
        </div>
        
        <div class="form-actions">
            <button type="submit" name="update_room" class="btn-primary"><i class="fas fa-save"></i> Update Room</button>
            <a href="?page=rooms" class="btn-secondary"><i class="fas fa-times"></i> Cancel</a>
        </div>
    </form>
<?php endif; ?>
                
                <!-- Room Filter Form -->
                <div style="margin-bottom: 20px;">
                    <form method="GET" class="filter-form">
                        <input type="hidden" name="page" value="rooms">
                        <div class="filter-group">
                            <input type="text" name="room_search" placeholder="Search room number..." value="<?= htmlspecialchars($roomSearchFilter) ?>">
                            <select name="room_status">
                                <option value="">All Status</option>
                                <option value="available" <?= $roomStatusFilter == 'available' ? 'selected' : '' ?>>Available</option>
                                <option value="occupied" <?= $roomStatusFilter == 'occupied' ? 'selected' : '' ?>>Occupied</option>
                                <option value="maintenance" <?= $roomStatusFilter == 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
                            </select>
                            <button type="submit" class="btn-primary">Filter Rooms</button>
                            <a href="?page=rooms" class="btn-secondary">Reset</a>
                        </div>
                    </form>
                </div>

                <div class="table-responsive">
                   <table class="data-table">
    <thead>
        <tr>
            <th>Image</th>
            <th>ID</th>
            <th>Room Number</th>
            <th>Type</th>
            <th>Price</th>
            <th>Status</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        <?php if (count($rooms) > 0): ?>
            <?php foreach ($rooms as $r): ?>
            <tr>
                <td>
                    <?php if (!empty($r['image']) && file_exists(__DIR__ . "/../../assets/images/rooms/" . $r['image'])): ?>
                        <img src="../../assets/images/rooms/<?= $r['image'] ?>" alt="Room" style="width: 50px; height: 40px; object-fit: cover; border-radius: 6px;">
                    <?php else: ?>
                        <div style="width: 50px; height: 40px; background: #e2e8f0; border-radius: 6px; display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-bed" style="color: #94a3b8;"></i>
                        </div>
                    <?php endif; ?>
                 </sc>
                 <td><?= $r["id"] ?></td>
                 <td><?= htmlspecialchars($r["room_number"]) ?></td>
                 <td><?= htmlspecialchars($r["type_name"]) ?></td>
                 <td>$<?= number_format($r["price"], 2) ?></td>
                 <td><span class="badge <?= $r['status'] === 'available' ? 'badge-success' : ($r['status'] === 'occupied' ? 'badge-warning' : 'badge-danger') ?>"><?= ucfirst($r["status"]) ?></span></td>
                 <td><a href="?page=rooms&edit_room=<?= $r["id"] ?>" class="btn-icon edit"><i class="fas fa-edit"></i> Edit</a></td>
            </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr>
                <td colspan="7" style="text-align: center;">No rooms found</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>
                </div>
            </div>
        </div>

        <?php elseif ($page === "bookings"): 

        // FIXED: Proper booking filters
        $bookingSearch = $_GET['booking_search'] ?? '';
        $bookingStatusFilter = $_GET['booking_status'] ?? '';
        
        // Active Bookings Query with filters
        $activeQuery = "
            SELECT b.*, u.username, r.room_number, rt.price
            FROM bookings b
            JOIN users u ON b.user_id = u.id
            JOIN rooms r ON b.room_id = r.id
            JOIN room_types rt ON r.type_id = rt.id
            WHERE b.status IN ('pending', 'approved')
        ";
        
        $activeParams = [];
        
        if (!empty($bookingSearch)) {
            $activeQuery .= " AND r.room_number LIKE ?";
            $activeParams[] = "%$bookingSearch%";
        }
        
        if (!empty($bookingStatusFilter)) {
            $activeQuery .= " AND b.status = ?";
            $activeParams[] = $bookingStatusFilter;
        }
        
        $activeQuery .= " ORDER BY b.check_in ASC";
        
        $stmt = $pdo->prepare($activeQuery);
        $stmt->execute($activeParams);
        $activeBookings = $stmt->fetchAll();

        // History Bookings Query with filters
        $historyQuery = "
            SELECT b.*, u.username, r.room_number, rt.price
            FROM bookings b
            JOIN users u ON b.user_id = u.id
            JOIN rooms r ON b.room_id = r.id
            JOIN room_types rt ON r.type_id = rt.id
            WHERE b.status IN ('completed', 'cancelled')
        ";
        
        $historyParams = [];
        
        if (!empty($bookingSearch)) {
            $historyQuery .= " AND r.room_number LIKE ?";
            $historyParams[] = "%$bookingSearch%";
        }
        
        if (!empty($bookingStatusFilter)) {
            $historyQuery .= " AND b.status = ?";
            $historyParams[] = $bookingStatusFilter;
        }
        
        $historyQuery .= " ORDER BY b.check_out DESC";
        
        $stmt = $pdo->prepare($historyQuery);
        $stmt->execute($historyParams);
        $historyBookings = $stmt->fetchAll();

        $usersList = $pdo->query("SELECT id, username FROM users")->fetchAll();

        $editBooking = null;

        if (isset($_GET['edit_booking'])) {
            $stmt = $pdo->prepare("
                SELECT * FROM bookings WHERE id = ?
            ");
            $stmt->execute([$_GET['edit_booking']]);
            $editBooking = $stmt->fetch();
        }

        /* SMART ROOM LIST */
        if ($editBooking) {
            $stmt = $pdo->prepare("
                SELECT id, room_number
                FROM rooms
                WHERE status = 'available'
                OR id = ?
            ");
            $stmt->execute([$editBooking['room_id']]);
            $roomsList = $stmt->fetchAll();
        } else {
            $roomsList = $pdo->query("
                SELECT id, room_number 
                FROM rooms 
                WHERE status = 'available'
            ")->fetchAll();
        }
        ?>


        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-calendar-check"></i> Bookings Management</h3>
            </div>
            <div class="card-body">
                <div class="form-container">
                    <?php if ($editBooking): ?>
                        <h4>Edit Booking</h4>
                        <form method="POST">
                            <input type="hidden" name="booking_id" value="<?= $editBooking['id'] ?>">
                            <div class="form-group">
                                <label>User</label>
                                <select name="user_id" required>
                                    <?php foreach ($usersList as $u): ?>
                                        <option value="<?= $u["id"] ?>" <?= $u["id"] == $editBooking["user_id"] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($u["username"]) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Room</label>
                                <select name="room_id" required>
                                    <?php foreach ($roomsList as $r): ?>
                                        <option value="<?= $r["id"] ?>" <?= $r["id"] == $editBooking["room_id"] ? 'selected' : '' ?>>
                                            Room <?= htmlspecialchars($r["room_number"]) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Check In</label>
                                <input type="date" name="check_in" value="<?= $editBooking['check_in'] ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Check Out</label>
                                <input type="date" name="check_out" value="<?= $editBooking['check_out'] ?>" required>
                            </div>
                            <div class="form-actions">
                               <button type="submit" name="update_room">Update</button>
                                <button type="submit" name="delete_booking" class="btn-danger" onclick="return confirm('Delete this booking?')">Delete Booking</button>
                                <a href="?page=bookings" class="btn-secondary">Cancel</a>
                            </div>
                        </form>
                    <?php else: ?>
                        <h4>Add New Booking</h4>
                        <form method="POST">
                            <div class="form-group">
                                <label>User</label>
                                <select name="user_id" required>
                                    <option value="">Select User</option>
                                    <?php foreach ($usersList as $u): ?>
                                        <option value="<?= $u["id"] ?>"><?= htmlspecialchars($u["username"]) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Room</label>
                                <select name="room_id" required>
                                    <option value="">Select Room</option>
                                    <?php foreach ($roomsList as $r): ?>
                                        <option value="<?= $r["id"] ?>">Room <?= htmlspecialchars($r["room_number"]) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Check In</label>
                                <input type="date" name="check_in" min="<?= date('Y-m-d') ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Check Out</label>
                                <input type="date" name="check_out" required>
                            </div>
                            <button type="submit" name="add_booking" class="btn-primary">Add Booking</button>
                        </form>
                    <?php endif; ?>
                </div>

                <!-- FIXED: Booking Filter Form - Now properly points to bookings page -->
                <h4>Filter Bookings</h4>
                <form method="GET" class="filter-form" style="margin-bottom: 20px;">
                    <input type="hidden" name="page" value="bookings">
                    <div class="filter-group">
                        <input type="text" name="booking_search" placeholder="Search by room number..." value="<?= htmlspecialchars($bookingSearch) ?>">
                        <select name="booking_status">
                            <option value="">All Booking Status</option>
                            <option value="pending" <?= $bookingStatusFilter == 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="approved" <?= $bookingStatusFilter == 'approved' ? 'selected' : '' ?>>Approved</option>
                            <option value="completed" <?= $bookingStatusFilter == 'completed' ? 'selected' : '' ?>>Completed</option>
                            <option value="cancelled" <?= $bookingStatusFilter == 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                        </select>
                        <button type="submit" class="btn-primary">Filter Bookings</button>
                        <a href="?page=bookings" class="btn-secondary">Reset</a>
                    </div>
                </form>

                <h4>Active Bookings</h4>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr><th>ID</th><th>User</th><th>Room</th><th>Total Price</th><th>Status</th><th>Check In</th><th>Check Out</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                        <?php if (count($activeBookings) > 0): ?>
                            <?php foreach ($activeBookings as $b): ?>
                            <tr>
                                <td><?= $b["id"] ?></td>
                                <td><?= htmlspecialchars($b["username"]) ?></td>
                                <td><?= htmlspecialchars($b["room_number"]) ?></td>
                                <?php
                                $nights = (strtotime($b["check_out"]) - strtotime($b["check_in"])) / (60*60*24);
                                $total = $nights * $b["price"];
                                ?>
                                <td>$<?= number_format($total, 2) ?></td>
                                <td><span class="badge <?= $b["status"] === 'approved' ? 'badge-success' : 'badge-warning' ?>"><?= ucfirst($b["status"]) ?></span></td>
                                <td><?= $b["check_in"] ?></td>
                                <td><?= $b["check_out"] ?></td>
                                <td>
                                    <a href="?page=bookings&edit_booking=<?= $b['id'] ?>" class="btn-icon edit"><i class="fas fa-edit"></i> Edit</a>
                                    <?php if ($b["status"] === "pending"): ?>
                                        | <a href="?page=bookings&approve=<?= $b["id"] ?>" class="btn-icon approve" onclick="return confirm('Approve this booking?')"><i class="fas fa-check-circle"></i> Approve</a>
                                        | <a href="?page=bookings&cancel=<?= $b["id"] ?>" class="btn-icon cancel" onclick="return confirm('Cancel this booking?')"><i class="fas fa-times-circle"></i> Cancel</a>
                                    <?php endif; ?>
                                    <?php if ($b["status"] === "approved"): ?>
                                        | <a href="?page=bookings&cancel=<?= $b["id"] ?>" class="btn-icon cancel" onclick="return confirm('Cancel this booking?')"><i class="fas fa-times-circle"></i> Cancel</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" style="text-align: center;">No active bookings found</td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <h4 style="margin-top: 30px;">Booking History (Completed & Cancelled)</h4>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr><th>ID</th><th>User</th><th>Room</th><th>Price / Night</th><th>Status</th><th>Check In</th><th>Check Out</th></tr>
                        </thead>
                        <tbody>
                        <?php if (count($historyBookings) > 0): ?>
                            <?php foreach ($historyBookings as $b): ?>
                            <tr>
                                <td><?= $b["id"] ?></td>
                                <td><?= htmlspecialchars($b["username"]) ?></td>
                                <td><?= htmlspecialchars($b["room_number"]) ?></td>
                                <td>$<?= number_format($b["price"], 2) ?> per night</td>
                                <td><span class="badge <?= $b["status"] === 'completed' ? 'badge-info' : 'badge-danger' ?>"><?= ucfirst($b["status"]) ?></span></td>
                                <td><?= $b["check_in"] ?></td>
                                <td><?= $b["check_out"] ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" style="text-align: center;">No booking history found</td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <?php elseif ($page === "profile"): 

// Get user's booking stats for the profile
$userTotalBookings = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE user_id = ?");
$userTotalBookings->execute([$user["id"]]);
$userBookingsCount = $userTotalBookings->fetchColumn();

$userCompletedBookings = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE user_id = ? AND status = 'completed'");
$userCompletedBookings->execute([$user["id"]]);
$userCompletedCount = $userCompletedBookings->fetchColumn();

// Get member since date
$memberSince = date('F Y', strtotime($user['created_at'] ?? 'now'));
?>

<div class="profile-container">
    <div class="profile-card">
        <!-- Cover Image -->
        <div class="profile-cover"></div>
        
        <!-- Avatar Section -->
        <div class="profile-avatar-wrapper">
            <div class="profile-avatar">
                <?php
                $profileImage = !empty($user['image']) ? "../assets/images/" . $user['image'] : null;
                if ($profileImage && file_exists(__DIR__ . "/../assets/images/" . $user['image'])): ?>
                    <img src="<?= $profileImage ?>" alt="Profile">
                <?php else: ?>
                    <div class="avatar-placeholder">
                        <?= strtoupper(substr($user['username'], 0, 1)) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Profile Info -->
        <div class="profile-info-section">
            <div class="profile-name">
                <?= htmlspecialchars($user["username"]) ?>
                <?php if ($user["role"] === 'admin'): ?>
                    <span class="verified-badge">
                        <i class="fas fa-check-circle"></i> Admin
                    </span>
                <?php endif; ?>
            </div>
            <div class="role-tag">
                <i class="fas fa-shield-alt"></i> <?= ucfirst($user["role"]) ?> Role
            </div>
            <div class="member-since">
                <i class="far fa-calendar-alt"></i> Member since <?= $memberSince ?>
            </div>
        </div>
        
        <!-- Stats -->
        <div class="profile-stats">
            <div class="stat-item">
                <span class="stat-number"><?= $userBookingsCount ?></span>
                <span class="stat-label">Total Bookings</span>
            </div>
            <div class="stat-item">
                <span class="stat-number"><?= $userCompletedCount ?></span>
                <span class="stat-label">Completed</span>
            </div>
            <div class="stat-item">
                <span class="stat-number"><?= $totalBookings ?></span>
                <span class="stat-label">System Bookings</span>
            </div>
        </div>
        
        <!-- Details Section -->
        <div class="profile-details-section">
            <div class="detail-group">
                <h4><i class="fas fa-user-circle"></i> Account Information</h4>
                <div class="detail-item">
                    <span class="detail-label">
                        <i class="fas fa-user"></i> Username
                    </span>
                    <span class="detail-value"><?= htmlspecialchars($user["username"]) ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">
                        <i class="fas fa-tag"></i> Role
                    </span>
                    <span class="detail-value">
                        <span class="badge <?= $user['role'] === 'admin' ? 'badge-primary' : 'badge-secondary' ?>">
                            <?= ucfirst($user["role"]) ?>
                        </span>
                    </span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">
                        <i class="fas fa-envelope"></i> Email
                    </span>
                    <span class="detail-value"><?= htmlspecialchars($user["email"] ?? $user["username"] . "@example.com") ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">
                        <i class="fas fa-calendar"></i> Member Since
                    </span>
                    <span class="detail-value"><?= $memberSince ?></span>
                </div>
            </div>
        </div>
        
        <!-- Actions -->
        <div class="profile-actions-section">
            <button class="btn-edit-profile" onclick="openEditModal()">
                <i class="fas fa-edit"></i> Edit Profile
            </button>
        </div>
    </div>
</div>

<!-- Edit Profile Modal -->
<div id="editProfileModal" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header">
            <h2>
                <i class="fas fa-user-edit"></i> 
                Edit Profile
            </h2>
            <button type="button" class="modal-close" onclick="closeEditModal()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <form method="POST" enctype="multipart/form-data" id="editProfileForm">
            <div class="modal-image-section">
                <div class="modal-avatar" onclick="document.getElementById('profile_image_input').click()">
                    <?php 
                    $profileImagePath = !empty($user['image']) ? "../assets/images/" . $user['image'] : null;
                    if ($profileImagePath && file_exists(__DIR__ . "/../assets/images/" . $user['image'])): ?>
                        <img id="modalProfilePreview" src="<?= $profileImagePath ?>" alt="Profile">
                        <div id="modalProfilePlaceholder" style="display:none;"></div>
                    <?php else: ?>
                        <div id="modalProfilePlaceholder" class="modal-avatar-placeholder">
                            <?= strtoupper(substr($user['username'], 0, 1)) ?>
                        </div>
                        <img id="modalProfilePreview" style="display:none;">
                    <?php endif; ?>
                </div>
                <label class="upload-btn">
                    <i class="fas fa-camera"></i> Change Profile Photo
                    <input type="file" id="profile_image_input" name="profile_image" accept="image/*" onchange="previewModalImage(event)">
                </label>
                <p style="font-size: 11px; color: var(--text-secondary); margin-top: 10px;">
                    <i class="fas fa-info-circle"></i> Recommended: Square image, max 2MB
                </p>
            </div>
            
            <div class="modal-form">
                <div class="form-group">
                    <label><i class="fas fa-user"></i> Username</label>
                    <input type="text" name="username" value="<?= htmlspecialchars($user['username']) ?>" required>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-envelope"></i> Email Address</label>
                    <input type="email" name="email" value="<?= htmlspecialchars($user['email'] ?? $user['username'] . '@example.com') ?>" required>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-lock"></i> New Password <span style="font-size: 11px; font-weight: normal;">(optional)</span></label>
                    <input type="password" name="password" placeholder="Leave blank to keep current password">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-shield-alt"></i> Role</label>
                    <input type="text" value="<?= ucfirst($user['role']) ?>" disabled>
                    <small style="font-size: 11px; color: var(--text-secondary);">Role cannot be changed</small>
                </div>
            </div>
            
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="closeEditModal()">
                    <i class="fas fa-times"></i> Cancel
                </button>
                <button type="submit" name="update_profile" class="btn-save">
                    <i class="fas fa-save"></i> Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Profile Modal Functions
function openEditModal() {
    const modal = document.getElementById("editProfileModal");
    if (modal) {
        modal.style.display = "flex";
        document.body.style.overflow = "hidden";
    }
}

function closeEditModal() {
    const modal = document.getElementById("editProfileModal");
    if (modal) {
        modal.style.display = "none";
        document.body.style.overflow = "auto";
    }
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById("editProfileModal");
    if (event.target === modal) {
        closeEditModal();
    }
}

// Close modal with Escape key
document.addEventListener("keydown", function(event) {
    if (event.key === "Escape") {
        closeEditModal();
    }
});

function previewModalImage(event) {
    const input = event.target;
    const preview = document.getElementById("modalProfilePreview");
    const placeholder = document.getElementById("modalProfilePlaceholder");

    if (input.files && input.files[0]) {
        const reader = new FileReader();
        
        reader.onload = function(e) {
            if (preview) {
                preview.src = e.target.result;
                preview.style.display = "block";
                if (placeholder) {
                    placeholder.style.display = "none";
                }
            }
        };
        
        reader.readAsDataURL(input.files[0]);
    }
}

// Add loading state when form is submitted
document.getElementById("editProfileForm")?.addEventListener("submit", function(e) {
    const submitBtn = this.querySelector(".btn-save");
    if (submitBtn) {
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
        submitBtn.disabled = true;
    }
});

// Auto-hide success message after 3 seconds
document.addEventListener('DOMContentLoaded', function() {
    const alert = document.querySelector('.alert-success');
    if (alert) {
        setTimeout(function() {
            alert.style.display = 'none';
        }, 3000);
    }
});

</script>

<?php endif; ?>

</body>
</html>