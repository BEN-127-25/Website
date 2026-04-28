<?php
require_once __DIR__ . "/../helpers/auth.php";
require_once __DIR__ . "/../config/database.php";

// Start session for CSRF
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// CSRF Protection Functions
if (!function_exists('generateCSRFToken')) {
    function generateCSRFToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('validateCSRFToken')) {
    function validateCSRFToken($token) {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
}

// Check if user is receptionist or admin
$user = $_SESSION["user"];
if ($user["role"] !== 'receptionist' && $user["role"] !== 'admin') {
    header("Location: ../public/index.php");
    exit;
}

date_default_timezone_set('Asia/Manila');
$today = date("Y-m-d");

// Get available rooms
$availableRooms = $pdo->prepare("
    SELECT r.*, rt.name as type_name, rt.price 
    FROM rooms r 
    JOIN room_types rt ON r.type_id = rt.id 
    WHERE r.status = 'available'
    ORDER BY r.room_number ASC
");
$availableRooms->execute();
$roomsList = $availableRooms->fetchAll();

// Get room types for dropdown
$roomTypes = $pdo->query("SELECT id, name, price FROM room_types ORDER BY price ASC")->fetchAll();

// Get today's walk-ins (for display) - REMOVED u.phone
$todayWalkins = $pdo->prepare("
    SELECT b.*, u.username, u.email, r.room_number, rt.name as room_type, rt.price
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN rooms r ON b.room_id = r.id
    JOIN room_types rt ON r.type_id = rt.id
    WHERE DATE(b.created_at) = ? AND b.status = 'approved'
    ORDER BY b.created_at DESC
    LIMIT 10
");
$todayWalkins->execute([$today]);
$walkinList = $todayWalkins->fetchAll();

// Handle walk-in booking
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_booking'])) {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $error = "Invalid security token. Please try again.";
    } else {
        $user_name = trim($_POST['user_name']);
        $user_email = trim($_POST['user_email']);
        $room_id = $_POST['room_id'];
        $check_in = $_POST['check_in'];
        $check_out = $_POST['check_out'];
        
        // Validation
        if (empty($user_name) || empty($user_email) || empty($room_id) || empty($check_in) || empty($check_out)) {
            $error = "All fields are required.";
        } elseif ($check_in < $today) {
            $error = "Check-in date cannot be in the past.";
        } elseif ($check_out <= $check_in) {
            $error = "Check-out must be after check-in.";
        } elseif (!filter_var($user_email, FILTER_VALIDATE_EMAIL)) {
            $error = "Invalid email format.";
        } else {
            try {
                $pdo->beginTransaction();
                
                // Check if user exists
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->execute([$user_email]);
                $existingUser = $stmt->fetch();
                
                if ($existingUser) {
                    $user_id = $existingUser['id'];
                } else {
                    // Create new user (walk-in customer) - REMOVED phone
                    $password = password_hash("password123", PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("
                        INSERT INTO users (username, email, password, role, status, created_at) 
                        VALUES (?, ?, ?, 'customer', 'active', NOW())
                    ");
                    $stmt->execute([$user_name, $user_email, $password]);
                    $user_id = $pdo->lastInsertId();
                }
                
                // Check if room is still available
                $checkRoom = $pdo->prepare("SELECT status FROM rooms WHERE id = ?");
                $checkRoom->execute([$room_id]);
                $roomStatus = $checkRoom->fetchColumn();
                
                if ($roomStatus !== 'available') {
                    throw new Exception("Room is no longer available.");
                }
                
                // Check for booking overlap
                $overlapCheck = $pdo->prepare("
                    SELECT COUNT(*) FROM bookings 
                    WHERE room_id = ? 
                    AND status != 'cancelled'
                    AND check_in < ? 
                    AND check_out > ?
                ");
                $overlapCheck->execute([$room_id, $check_out, $check_in]);
                
                if ($overlapCheck->fetchColumn() > 0) {
                    throw new Exception("Room is already booked for those dates.");
                }
                
                // Create booking (auto-approved for walk-in)
                $stmt = $pdo->prepare("
                    INSERT INTO bookings (user_id, room_id, check_in, check_out, status, created_at) 
                    VALUES (?, ?, ?, ?, 'approved', NOW())
                ");
                $stmt->execute([$user_id, $room_id, $check_in, $check_out]);
                $booking_id = $pdo->lastInsertId();
                
                // Update room status to occupied
                $pdo->prepare("UPDATE rooms SET status = 'occupied' WHERE id = ?")->execute([$room_id]);
                
                $pdo->commit();
                
                // Clear CSRF token after successful booking
                unset($_SESSION['csrf_token']);
                
                $success = "Walk-in guest checked in successfully! Room is now occupied.";
                
                // Refresh the page to show updated data
                header("Location: walkin.php?success=" . urlencode($success));
                exit;
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = $e->getMessage();
            }
        }
    }
}

// Generate CSRF token
$csrf_token = generateCSRFToken();

// Get stats for the page
$totalAvailable = $pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'available'")->fetchColumn();
$totalWalkinsToday = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE DATE(created_at) = ? AND status = 'approved'");
$totalWalkinsToday->execute([$today]);
$walkinsCount = $totalWalkinsToday->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Walk-in Guest | Receptionist</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/receptionist.css">
    <style>
        .walkin-container {
            max-width: 1400px;
            margin: 0 auto;
        }
        .two-columns {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
        }
        .form-card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        .form-card-header {
            padding: 20px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
        }
        .form-card-header h3 {
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .form-card-body {
            padding: 24px;
        }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-bottom: 16px;
        }
        .form-group {
            margin-bottom: 16px;
        }
        .form-group label {
            display: block;
            margin-bottom: 6px;
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--gray-600);
            text-transform: uppercase;
        }
        .form-group label i {
            margin-right: 6px;
            color: var(--primary);
        }
        .form-group input, .form-group select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid var(--gray-200);
            border-radius: 8px;
            font-size: 0.9rem;
        }
        .form-group input:focus, .form-group select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(79,70,229,0.1);
        }
        .btn-submit {
            width: 100%;
            background: var(--primary);
            color: white;
            border: none;
            padding: 12px;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-submit:hover {
            background: var(--primary-dark);
            transform: translateY(-1px);
        }
        .room-card {
            background: var(--gray-50);
            border: 2px solid var(--gray-200);
            border-radius: 12px;
            padding: 12px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
        }
        .room-card:hover {
            border-color: var(--primary);
            transform: translateY(-2px);
        }
        .room-card.selected {
            border-color: var(--success);
            background: #d1fae5;
        }
        .room-number {
            font-size: 1.2rem;
            font-weight: bold;
        }
        .room-type {
            font-size: 0.7rem;
            color: var(--gray-600);
        }
        .room-price {
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--primary);
            margin-top: 4px;
        }
        .rooms-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(100px, 1fr));
            gap: 12px;
            max-height: 400px;
            overflow-y: auto;
            padding: 4px;
        }
        .walkin-list {
            margin-top: 24px;
        }
        .walkin-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px;
            border-bottom: 1px solid var(--gray-200);
        }
        .walkin-item:last-child {
            border-bottom: none;
        }
        .price-badge {
            background: var(--primary);
            color: white;
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 0.7rem;
        }
        .stats-mini {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
            margin-bottom: 24px;
        }
        .stat-mini-card {
            background: white;
            padding: 16px;
            border-radius: 12px;
            text-align: center;
        }
        .stat-mini-card .number {
            font-size: 1.5rem;
            font-weight: bold;
        }
        @media (max-width: 768px) {
            .two-columns {
                grid-template-columns: 1fr;
            }
            .form-row {
                grid-template-columns: 1fr;
            }
        }
        .required:after {
            content: " *";
            color: var(--danger);
        }
    </style>
</head>
<body>

<div class="receptionist-layout">
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-brand">
            <i class="fas fa-hotel"></i>
            <span>Hotelio</span>
            <small>Reception</small>
        </div>
        <nav class="sidebar-nav">
            <a href="dashboard.php">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
            <a href="checkin.php">
                <i class="fas fa-sign-in-alt"></i>
                <span>Check In</span>
            </a>
            <a href="checkout.php">
                <i class="fas fa-sign-out-alt"></i>
                <span>Check Out</span>
            </a>
            <a href="rooms.php">
                <i class="fas fa-bed"></i>
                <span>Room Status</span>
            </a>
            <a href="bookings.php">
                <i class="fas fa-calendar-alt"></i>
                <span>All Bookings</span>
            </a>
            <a href="walkin.php" class="active">
                <i class="fas fa-user-plus"></i>
                <span>Walk-in Guest</span>
            </a>
            <a href="guests.php">
                <i class="fas fa-users"></i>
                <span>Guest Search</span>
            </a>
        </nav>
        <div class="sidebar-footer">
            <div class="user-info">
                <i class="fas fa-user-circle"></i>
                <span><?= htmlspecialchars($user['username']) ?></span>
            </div>
            <a href="../public/logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <div class="top-bar">
            <div class="welcome">
                <h1>Walk-in Guest Registration</h1>
                <p>Quickly register and check-in guests without prior reservation</p>
            </div>
            <div class="receptionist-badge">
                <i class="fas fa-user-plus"></i>
                Walk-in Mode
            </div>
        </div>

        <!-- Messages -->
        <?php if (isset($_GET['success']) && $_GET['success']): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?= htmlspecialchars($_GET['success']) ?>
            </div>
        <?php endif; ?>
        <?php if (isset($error) && $error): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- Mini Stats -->
        <div class="stats-mini">
            <div class="stat-mini-card">
                <div class="number"><?= $totalAvailable ?></div>
                <div class="label">Available Rooms</div>
            </div>
            <div class="stat-mini-card">
                <div class="number"><?= $walkinsCount ?></div>
                <div class="label">Walk-ins Today</div>
            </div>
        </div>

        <div class="walkin-container">
            <div class="two-columns">
                <!-- Registration Form -->
                <div class="form-card">
                    <div class="form-card-header">
                        <h3><i class="fas fa-edit"></i> New Walk-in Guest</h3>
                    </div>
                    <div class="form-card-body">
                        <form method="POST" id="walkinForm">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="required"><i class="fas fa-user"></i> Full Name</label>
                                    <input type="text" name="user_name" placeholder="Enter guest name" required>
                                </div>
                                <div class="form-group">
                                    <label class="required"><i class="fas fa-envelope"></i> Email</label>
                                    <input type="email" name="user_email" placeholder="guest@example.com" required>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="required"><i class="fas fa-bed"></i> Select Room</label>
                                    <select name="room_id" id="roomSelect" required>
                                        <option value="">-- Select a room --</option>
                                        <?php foreach ($roomsList as $room): ?>
                                            <option value="<?= $room['id'] ?>" data-price="<?= $room['price'] ?>" data-type="<?= htmlspecialchars($room['type_name']) ?>">
                                                Room <?= $room['room_number'] ?> - <?= $room['type_name'] ?> - $<?= $room['price'] ?>/night
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="required"><i class="fas fa-calendar-check"></i> Check In</label>
                                    <input type="date" name="check_in" id="checkIn" min="<?= $today ?>" required>
                                </div>
                                <div class="form-group">
                                    <label class="required"><i class="fas fa-calendar-times"></i> Check Out</label>
                                    <input type="date" name="check_out" id="checkOut" required>
                                </div>
                            </div>
                            
                            <div id="pricePreview" class="alert alert-info" style="display: none; background: #e0e7ff; color: #4f46e5; margin-top: 16px;">
                                <i class="fas fa-dollar-sign"></i>
                                <span id="pricePreviewText"></span>
                            </div>
                            
                            <button type="submit" name="create_booking" class="btn-submit" onclick="return confirm('Confirm walk-in registration for this guest?')">
                                <i class="fas fa-save"></i> Register & Check In
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Available Rooms Preview -->
                <div>
                    <div class="form-card">
                        <div class="form-card-header" style="background: linear-gradient(135deg, var(--success) 0%, #059669 100%);">
                            <h3><i class="fas fa-bed"></i> Available Rooms</h3>
                        </div>
                        <div class="form-card-body">
                            <div class="rooms-grid" id="roomsGrid">
                                <?php if (count($roomsList) > 0): ?>
                                    <?php foreach ($roomsList as $room): ?>
                                        <div class="room-card" data-room-id="<?= $room['id'] ?>" data-room-number="<?= $room['room_number'] ?>" onclick="selectRoom(<?= $room['id'] ?>, '<?= $room['room_number'] ?>')">
                                            <div class="room-number"><?= $room['room_number'] ?></div>
                                            <div class="room-type"><?= htmlspecialchars($room['type_name']) ?></div>
                                            <div class="room-price">$<?= number_format($room['price'], 0) ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div style="text-align: center; padding: 40px; color: var(--gray-500);">
                                        <i class="fas fa-bed" style="font-size: 2rem; margin-bottom: 10px; display: block;"></i>
                                        No available rooms at the moment.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Walk-ins -->
                    <?php if (count($walkinList) > 0): ?>
                        <div class="form-card walkin-list" style="margin-top: 24px;">
                            <div class="form-card-header" style="background: linear-gradient(135deg, var(--info) 0%, #2563eb 100%);">
                                <h3><i class="fas fa-history"></i> Recent Walk-ins Today</h3>
                            </div>
                            <div class="form-card-body" style="padding: 0;">
                                <?php foreach ($walkinList as $walkin): ?>
                                    <div class="walkin-item">
                                        <div>
                                            <strong><?= htmlspecialchars($walkin['username']) ?></strong>
                                            <div style="font-size: 0.75rem; color: var(--gray-500);">
                                                Room <?= $walkin['room_number'] ?> | <?= date('g:i A', strtotime($walkin['created_at'])) ?>
                                            </div>
                                        </div>
                                        <div class="price-badge">$<?= number_format($walkin['price'], 0) ?>/night</div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
// Set min check-out date when check-in changes
document.getElementById('checkIn').addEventListener('change', function() {
    const checkOut = document.getElementById('checkOut');
    checkOut.min = this.value;
    if (checkOut.value <= this.value) {
        checkOut.value = '';
    }
    updatePricePreview();
});

document.getElementById('checkOut').addEventListener('change', function() {
    updatePricePreview();
});

document.getElementById('roomSelect').addEventListener('change', function() {
    updatePricePreview();
    // Highlight selected room in grid
    const selectedId = this.value;
    document.querySelectorAll('.room-card').forEach(card => {
        if (card.dataset.roomId == selectedId) {
            card.classList.add('selected');
        } else {
            card.classList.remove('selected');
        }
    });
});

function selectRoom(roomId, roomNumber) {
    const select = document.getElementById('roomSelect');
    select.value = roomId;
    
    // Trigger change event
    const event = new Event('change');
    select.dispatchEvent(event);
    
    // Scroll to show selection
    document.querySelector('.form-card').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function updatePricePreview() {
    const roomSelect = document.getElementById('roomSelect');
    const checkIn = document.getElementById('checkIn').value;
    const checkOut = document.getElementById('checkOut').value;
    const pricePreview = document.getElementById('pricePreview');
    const pricePreviewText = document.getElementById('pricePreviewText');
    
    if (roomSelect.value && checkIn && checkOut) {
        const selectedOption = roomSelect.options[roomSelect.selectedIndex];
        const price = parseFloat(selectedOption.dataset.price);
        const roomType = selectedOption.dataset.type;
        const roomNumber = selectedOption.text.match(/Room (\d+)/)?.[1];
        
        const checkInDate = new Date(checkIn);
        const checkOutDate = new Date(checkOut);
        const nights = Math.ceil((checkOutDate - checkInDate) / (1000 * 60 * 60 * 24));
        
        if (nights > 0) {
            const total = price * nights;
            pricePreviewText.innerHTML = `Room ${roomNumber} (${roomType}): ${nights} night(s) × $${price} = <strong>$${total.toFixed(2)}</strong> total`;
            pricePreview.style.display = 'block';
        } else {
            pricePreview.style.display = 'none';
        }
    } else {
        pricePreview.style.display = 'none';
    }
}

// Set default check-in to today
document.getElementById('checkIn').value = '<?= $today ?>';
</script>

</body>
</html>