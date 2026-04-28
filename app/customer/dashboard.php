<?php
require_once __DIR__ . "/../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION["user"])) {
    header("Location: ../public/login.php");
    exit();
}
// Debug logging - remove after fixing
error_log("=== DASHBOARD LOADED ===");
error_log("Session ID: " . session_id());
error_log("User ID from session: " . ($_SESSION["user"]["id"] ?? "NOT SET"));
error_log("Username from session: " . ($_SESSION["user"]["username"] ?? "NOT SET"));

$user = $_SESSION["user"];
$page = $_GET["page"] ?? "home";

/* ===============================
   USER BOOKING STATS
================================ */
$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE user_id = ?");
$stmt->execute([$user["id"]]);
$totalBookings = $stmt->fetchColumn();

/* Recent bookings */
$stmt = $pdo->prepare("
   SELECT r.room_number, b.check_in, b.check_out, b.status, b.payment_status, b.id as booking_id
    FROM bookings b
    JOIN rooms r ON b.room_id = r.id
    WHERE b.user_id = ?
    ORDER BY b.check_in DESC
");
$stmt->execute([$user["id"]]);
$allBookings = $stmt->fetchAll();

// Get user's completed bookings for review eligibility
$stmt = $pdo->prepare("
    SELECT DISTINCT room_id FROM bookings 
    WHERE user_id = ? AND status IN ('completed', 'checked_out', 'done')
");
$stmt->execute([$user["id"]]);
$completedBookings = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Get user profile image
$profileImage = !empty($user["image"]) ? $user["image"] : "default-avatar.png";

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");
?>

<!DOCTYPE html>
<html>
<head>
    <title>User Dashboard | Grand Haven</title>
    <link rel="stylesheet" href="../assets/css/customer.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body>
<div class="dashboard">
    <!-- SIDEBAR -->
    <div class="sidebar">
        <div class="sidebar-logo">
            <i class="fas fa-hotel"></i>
            <h2>Grand Haven</h2>
        </div>
        <nav class="sidebar-nav">
            <a href="dashboard.php?page=home" class="<?= $page === 'home' ? 'active' : '' ?>">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
            <a href="dashboard.php?page=rooms" class="<?= $page === 'rooms' ? 'active' : '' ?>">
                <i class="fas fa-bed"></i>
                <span>Rooms</span>
            </a>
            <a href="dashboard.php?page=mybookings" class="<?= $page === 'mybookings' ? 'active' : '' ?>">
                <i class="fas fa-calendar-check"></i>
                <span>My Bookings</span>
            </a>
            <a href="dashboard.php?page=profile" class="<?= $page === 'profile' ? 'active' : '' ?>">
                <i class="fas fa-user-circle"></i>
                <span>Profile</span>
            </a>
            <a href="../public/logout.php">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </nav>
    </div>

    <div class="main-content">

    <?php if ($page === "home"): ?>
        <?php if (isset($_GET["success"])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <span>Booking successful! 🎉</span>
            </div>
        <?php endif; ?>
        
        <div class="dashboard-header">
            <div class="welcome-text">
                <h1>Welcome back, <?= htmlspecialchars($user["username"]) ?> 👋</h1>
                <p>Book your perfect stay. Comfort. Luxury. Experience.</p>
            </div>
            <div class="quick-stats">
                <div class="stat-card">
                    <i class="fas fa-calendar-alt"></i>
                    <div>
                        <h3><?= $totalBookings ?></h3>
                        <span>Total Bookings</span>
                    </div>
                </div>
                <div class="stat-card">
                    <i class="fas fa-star"></i>
                    <div>
                        <h3>Loyalty</h3>
                        <span>Member</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Activity Preview -->
        <?php if (!empty($allBookings)): ?>
        <div class="recent-bookings">
            <h3><i class="fas fa-clock"></i> Recent Bookings</h3>
            <div class="booking-preview">
                <?php foreach (array_slice($allBookings, 0, 3) as $booking): ?>
                <div class="preview-item">
                    <i class="fas fa-door-open"></i>
                    <div>
                        <strong>Room <?= htmlspecialchars($booking["room_number"]) ?></strong>
                        <small><?= date('M j, Y', strtotime($booking["check_in"])) ?> - <?= date('M j, Y', strtotime($booking["check_out"])) ?></small>
                    </div>
                    <span class="status-<?= strtolower($booking["status"]) ?>"><?= ucfirst($booking["status"]) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

    <?php elseif ($page === "rooms"): ?>
        <div class="hero">
            <div>
                <h1>Find Your Perfect Stay</h1>
                <p>Luxury rooms tailored for comfort and experience.</p>
            </div>
        </div>

        <?php
        $search = $_GET['search'] ?? '';
        $type = $_GET['type'] ?? '';
        $guests = $_GET['guests'] ?? '';
        $max_price = $_GET['max_price'] ?? '';
        $sort = $_GET['sort'] ?? '';
        $sql = "
SELECT 
    rooms.id,
    rooms.room_number,
    room_types.name,
    room_types.description,
    room_types.price,
    room_types.max_guests,
    rooms.image AS image,
    IFNULL(AVG(reviews.rating), 0) AS avg_rating,
    COUNT(DISTINCT reviews.id) AS total_reviews,
    COUNT(DISTINCT bookings.id) AS total_bookings,
    IF(
    EXISTS (
        SELECT 1 FROM bookings b
        WHERE b.room_id = rooms.id
        AND b.status IN ('reserved', 'approved', 'pending', 'checked_in')
        AND CURDATE() BETWEEN b.check_in AND b.check_out
    ),
    'occupied',
    'available'
) AS real_status
FROM rooms
JOIN room_types ON rooms.type_id = room_types.id
LEFT JOIN reviews ON reviews.room_id = rooms.id
LEFT JOIN bookings ON bookings.room_id = rooms.id
WHERE 1=1
";

        $params = [];
        if (!empty($search)) {
            $sql .= " AND room_types.name LIKE ?";
            $params[] = "%$search%";
        }
        if (!empty($type)) {
            $sql .= " AND room_types.name = ?";
            $params[] = $type;
        }
        if (!empty($guests)) {
            $sql .= " AND room_types.max_guests >= ?";
            $params[] = $guests;
        }
        if (!empty($max_price)) {
            $sql .= " AND room_types.price <= ?";
            $params[] = $max_price;
        }

        $sql .= " GROUP BY rooms.id, room_types.id ";
        
        switch ($sort) {
            case 'top_rated':
                $sql .= " ORDER BY avg_rating DESC, total_reviews DESC ";
                break;
            case 'trending':
                $sql .= " ORDER BY (avg_rating * 0.6 + total_reviews * 0.2 + total_bookings * 0.2) DESC ";
                break;
            case 'price_low':
                $sql .= " ORDER BY room_types.price ASC ";
                break;
            case 'price_high':
                $sql .= " ORDER BY room_types.price DESC ";
                break;
            default:
                $sql .= " ORDER BY rooms.id DESC ";
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rooms = $stmt->fetchAll();
        ?>

        <form method="GET" class="filter-bar">
            <input type="hidden" name="page" value="rooms">
            <div class="filter-group search-group">
                <i class="fas fa-search"></i>
                <input type="text" name="search" placeholder="Search rooms..." value="<?= htmlspecialchars($search) ?>">
            </div>
            <div class="filter-group">
                <label>Sort By</label>
                <select name="sort">
                    <option value="">Default</option>           
                    <option value="top_rated" <?= ($sort === 'top_rated') ? 'selected' : '' ?>>Top Rated</option>
                    <option value="trending" <?= ($sort === 'trending') ? 'selected' : '' ?>>Trending 🔥</option>
                    <option value="price_low" <?= ($sort === 'price_low') ? 'selected' : '' ?>>Price (Low → High)</option>
                    <option value="price_high" <?= ($sort === 'price_high') ? 'selected' : '' ?>>Price (High → Low)</option>
                </select>
            </div>
            <div class="filter-group">
                <label>Guests</label>
                <select name="guests">
                    <option value="">Any</option>
                    <option value="2" <?= $guests == '2' ? 'selected' : '' ?>>2</option>
                    <option value="3" <?= $guests == '3' ? 'selected' : '' ?>>3</option>
                    <option value="4" <?= $guests == '4' ? 'selected' : '' ?>>4</option>
                </select>
            </div>
            <div class="filter-group">
                <label>Max Price</label>
                <input type="number" name="max_price" placeholder="₱ Price" value="<?= htmlspecialchars($max_price) ?>">
            </div>
            <div class="filter-actions">
                <button type="submit" class="filter-btn">Apply</button>
                <a href="?page=rooms" class="reset-btn">Reset</a>
            </div>
        </form>

        <div class="room-grid">
        <?php foreach ($rooms as $room): 
            $hasBooking = in_array($room['id'], $completedBookings);

            $reviewCheckStmt = $pdo->prepare("
                SELECT COUNT(*) FROM reviews
                WHERE user_id = ? AND room_id = ?
            ");
            $reviewCheckStmt->execute([$user["id"], $room['id']]);
            $alreadyReviewed = $reviewCheckStmt->fetchColumn() > 0;

            $canReview = $hasBooking && !$alreadyReviewed;

            $breakdownStmt = $pdo->prepare("
                SELECT rating, COUNT(*) as count
                FROM reviews WHERE room_id = ?
                GROUP BY rating
            ");
            $breakdownStmt->execute([$room['id']]);
            $data = $breakdownStmt->fetchAll(PDO::FETCH_KEY_PAIR);
            $total = array_sum($data);

            $reviewStmt = $pdo->prepare("
                SELECT users.username, reviews.rating, reviews.comment, reviews.created_at
                FROM reviews JOIN users ON users.id = reviews.user_id
                WHERE reviews.room_id = ?
                ORDER BY reviews.id DESC LIMIT 3
            ");
            $reviewStmt->execute([$room['id']]);
            $reviews = $reviewStmt->fetchAll();
        ?>

            <div class="room-card" data-room-id="<?= $room['id'] ?>">
                <div class="room-status status-available">Available</div>
                <?php if ($sort === 'trending'): ?>
                    <div class="top-badge">🔥 Trending</div>
                <?php endif; ?>
                <div class="room-image">
                   <?php 
$imageFile = !empty($room['image']) ? $room['image'] : 'default-room.jpg';
?>
<img src="/hotelbookingsytem/assets/images/rooms/<?= $imageFile ?>" alt="Room">
                    <span class="badge"><?= htmlspecialchars($room["name"]) ?></span>
                    <?php if ($room['avg_rating'] >= 4.5): ?>
                        <div class="top-badge">Top Rated</div>
                    <?php endif; ?>
                    <div class="rating-badge"><?= number_format($room['avg_rating'], 1) ?></div>
                </div>

                <div class="room-content">
                    <h3><?= htmlspecialchars($room["name"]) ?></h3>
                    <p class="room-desc"><?= htmlspecialchars(substr($room["description"], 0, 100)) ?>...</p>
                    <p class="room-guests"><i class="fas fa-users"></i> Max <?= $room["max_guests"] ?> guests</p>

                    <div class="booking-actions">
                        <button class="book-btn" onclick="openBookingModal(<?= $room['id'] ?>, '<?= htmlspecialchars($room["name"]) ?>', <?= $room["price"] ?>)">
                            <span>Book Now</span>
                            <small>From ₱<?= number_format($room["price"]) ?>/night</small>
                        </button>
                    </div>

                    <div class="rating">
                        <?php
                        $rating = round($room['avg_rating']);
                        for ($i = 1; $i <= 5; $i++) {
                            echo $i <= $rating ? "<span class='star filled'>★</span>" : "<span class='star'>☆</span>";
                        }
                        ?>
                        <span class="review-count-text">(<?= $room['total_reviews'] ?> reviews)</span>
                    </div>

                    <div class="review-section">
                        <div class="review-summary">
                            <div class="big-rating"><?= number_format($room['avg_rating'], 1) ?></div>
                            <div class="avg-stars">
                                <?php
                                $avg = round($room['avg_rating']);
                                echo str_repeat("★", $avg) . str_repeat("☆", 5 - $avg);
                                ?>
                            </div>
                            <p class="review-count"><?= $room['total_reviews'] ?> reviews</p>
                        </div>

                        <div class="rating-bars">
                            <?php for ($i = 5; $i >= 1; $i--): 
                                $count = $data[$i] ?? 0;
                                $percent = $total ? ($count / $total) * 100 : 0;
                            ?>
                                <div class="bar-row">
                                    <span><?= $i ?>★</span>
                                    <div class="bar">
                                        <div class="fill" style="width: <?= $percent ?>%"></div>
                                    </div>
                                    <span class="bar-count"><?= $count ?></span>
                                </div>
                            <?php endfor; ?>
                        </div>

                        <?php if ($canReview): ?>
                        <form class="review-form" data-room-id="<?= $room['id'] ?>">
                            <input type="hidden" name="room_id" value="<?= $room['id'] ?>">
                            <input type="hidden" name="rating" class="rating-value" value="0">
                            <div class="star-input">
                                <span data-value="1">☆</span>
                                <span data-value="2">☆</span>
                                <span data-value="3">☆</span>
                                <span data-value="4">☆</span>
                                <span data-value="5">☆</span>
                            </div>
                            <textarea name="comment" placeholder="Share your experience..." rows="2" required></textarea>
                            <button type="submit">Submit Review</button>
                        </form>
                       <?php elseif ($alreadyReviewed): ?>
                        <div class="no-review-access">
                            <p><i class="fas fa-check-circle"></i> You already reviewed this room</p>
                        </div>
                        <?php else: ?>
                            <div class="no-review-access">
                                <p><i class="fas fa-info-circle"></i> Complete a booking to review this room</p>
                            </div>
                        <?php endif; ?>

                        <div class="review-list">
                            <?php if (!empty($reviews)): ?>
                                <?php foreach ($reviews as $r): 
                                    $ratingStars = (int)$r['rating'];
                                ?>
                                    <div class="review-card">
                                        <div class="review-header">
                                            <div class="avatar"><?= strtoupper(substr($r['username'], 0, 1)) ?></div>
                                            <div>
                                                <strong><?= htmlspecialchars($r['username']) ?></strong>
                                                <div class="stars">
                                                    <?= str_repeat("★", $ratingStars) . str_repeat("☆", 5 - $ratingStars) ?>
                                                </div>
                                            </div>
                                        </div>
                                        <p><?= htmlspecialchars($r['comment']) ?></p>
                                        <small class="review-date"><?= date('M d, Y', strtotime($r['created_at'])) ?></small>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="no-review">No reviews yet. Be the first! ✨</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

        <?php endforeach; ?>
        </div>

   <?php elseif ($page === "mybookings"): ?>
        <div class="bookings-header">
            <div class="header-left">
                <h1><i class="fas fa-calendar-check"></i> My Bookings</h1>
                <p>Manage and track your hotel reservations</p>
            </div>
            <div class="header-right">
                <div class="booking-stats-card">
                    <i class="fas fa-hotel"></i>
                    <div>
                        <strong><?= $totalBookings ?></strong>
                        <span>Total Bookings</span>
                    </div>
                </div>
            </div>
        </div>

        <?php if (empty($allBookings)): ?>
            <!-- Empty State -->
            <div class="empty-bookings">
                <div class="empty-icon">
                    <i class="fas fa-calendar-times"></i>
                </div>
                <h3>No Bookings Yet</h3>
                <p>You haven't made any reservations. Start your luxury experience today!</p>
                <a href="?page=rooms" class="btn-explore">
                    <i class="fas fa-search"></i>
                    <span>Explore Rooms</span>
                </a>
            </div>
        <?php else: ?>
            <!-- Bookings List -->
            <div class="bookings-container">
                <?php foreach ($allBookings as $booking): 
                    $status = $booking["status"];
                    $payment = $booking["payment_status"];
                    
                    // Status configuration
                    $statusConfig = [
                        'reserved' => ['label' => 'Pending', 'class' => 'status-pending', 'icon' => 'fa-clock'],
                        'approved' => ['label' => 'Confirmed', 'class' => 'status-approved', 'icon' => 'fa-check-circle'],
                        'cancelled' => ['label' => 'Cancelled', 'class' => 'status-cancelled', 'icon' => 'fa-times-circle'],
                        'completed' => ['label' => 'Completed', 'class' => 'status-completed', 'icon' => 'fa-check-double'],
                        'checked_in' => ['label' => 'Checked In', 'class' => 'status-checked-in', 'icon' => 'fa-key'],
                        'checked_out' => ['label' => 'Checked Out', 'class' => 'status-completed', 'icon' => 'fa-door-open']
                    ];
                    
                    $statusInfo = $statusConfig[$status] ?? ['label' => ucfirst($status), 'class' => 'status-pending', 'icon' => 'fa-info-circle'];
                    
                    // Payment configuration
                    $paymentConfig = [
                        'paid' => ['label' => 'Paid', 'class' => 'payment-paid', 'icon' => 'fa-check-circle'],
                        'pending' => ['label' => 'Pending', 'class' => 'payment-pending', 'icon' => 'fa-exclamation-triangle'],
                        'unpaid' => ['label' => 'Due at Hotel', 'class' => 'payment-unpaid', 'icon' => 'fa-credit-card']
                    ];
                    
                    $paymentInfo = $paymentConfig[$payment] ?? ['label' => ucfirst($payment), 'class' => 'payment-pending', 'icon' => 'fa-circle-info'];
                    
                    // Calculate nights
                    $checkIn = new DateTime($booking["check_in"]);
                    $checkOut = new DateTime($booking["check_out"]);
                    $nights = $checkIn->diff($checkOut)->days;
                ?>
                    <div class="booking-card">
                        <div class="booking-header">
                            <div class="room-info">
                                <i class="fas fa-door-open"></i>
                                <div>
                                    <h3>Room <?= htmlspecialchars($booking["room_number"]) ?></h3>
                                    <span class="room-badge">Deluxe Suite</span>
                                </div>
                            </div>
                            <div class="booking-status">
                                <span class="status-badge <?= $statusInfo['class'] ?>">
                                    <i class="fas <?= $statusInfo['icon'] ?>"></i>
                                    <?= $statusInfo['label'] ?>
                                </span>
                            </div>
                        </div>
                        
                        <div class="booking-details">
                            <div class="details-grid">
                                <div class="detail-item">
                                    <i class="fas fa-calendar-alt"></i>
                                    <div>
                                        <label>Check-in</label>
                                        <strong><?= date('M d, Y', strtotime($booking["check_in"])) ?></strong>
                                        <span class="time">3:00 PM</span>
                                    </div>
                                </div>
                                <div class="detail-arrow">
                                    <i class="fas fa-arrow-right"></i>
                                </div>
                                <div class="detail-item">
                                    <i class="fas fa-calendar-check"></i>
                                    <div>
                                        <label>Check-out</label>
                                        <strong><?= date('M d, Y', strtotime($booking["check_out"])) ?></strong>
                                        <span class="time">11:00 AM</span>
                                    </div>
                                </div>
                                <div class="detail-item">
                                    <i class="fas fa-moon"></i>
                                    <div>
                                        <label>Duration</label>
                                        <strong><?= $nights ?> <?= $nights == 1 ? 'Night' : 'Nights' ?></strong>
                                    </div>
                                </div>
                                <div class="detail-item">
                                    <i class="fas fa-credit-card"></i>
                                    <div>
                                        <label>Payment</label>
                                        <strong class="payment-text <?= $paymentInfo['class'] ?>">
                                            <i class="fas <?= $paymentInfo['icon'] ?>"></i>
                                            <?= $paymentInfo['label'] ?>
                                        </strong>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="booking-actions">
                            <?php if ($status == 'reserved' || $status == 'approved'): ?>
                                <button class="action-btn cancel-btn" onclick="cancelBooking(<?= $booking['booking_id'] ?>)">
                                    <i class="fas fa-times"></i>
                                    <span>Cancel Booking</span>
                                </button>
                                <button class="action-btn view-btn" onclick="viewBookingDetails(<?= $booking['booking_id'] ?>)">
                                    <i class="fas fa-eye"></i>
                                    <span>View Details</span>
                                </button>
                            <?php elseif ($status == 'cancelled'): ?>
                                <div class="cancelled-message">
                                    <i class="fas fa-info-circle"></i>
                                    <span>This booking has been cancelled</span>
                                </div>
                            <?php elseif ($status == 'completed'): ?>
                                <button class="action-btn review-btn" onclick="writeReview(<?= $booking['booking_id'] ?>)">
                                    <i class="fas fa-star"></i>
                                    <span>Write a Review</span>
                                </button>
                                <button class="action-btn rebook-btn" onclick="rebookRoom(<?= $booking['booking_id'] ?>)">
                                    <i class="fas fa-redo"></i>
                                    <span>Book Again</span>
                                </button>
                            <?php else: ?>
                                <button class="action-btn support-btn" onclick="contactSupport(<?= $booking['booking_id'] ?>)">
                                    <i class="fas fa-headset"></i>
                                    <span>Need Help?</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <!-- Pagination (if needed) -->
            <?php if ($totalBookings > 10): ?>
                <div class="pagination">
                    <button class="page-btn"><i class="fas fa-chevron-left"></i></button>
                    <button class="page-btn active">1</button>
                    <button class="page-btn">2</button>
                    <button class="page-btn">3</button>
                    <button class="page-btn"><i class="fas fa-chevron-right"></i></button>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    

    <?php elseif ($page === "profile"): ?>
    <div class="page-header">
        <h2><i class="fas fa-user-circle"></i> My Profile</h2>
        <p>Manage your account information</p>
    </div>

    <div class="profile-container">
        <div class="profile-sidebar">
            <div class="profile-avatar">
                <div class="avatar-frame">
                    <img src="../assets/uploads/profiles/<?= $profileImage ?>"  
                         alt="Profile" 
                         id="profileAvatar"
                         onerror="this.src='../assets/images/default-avatar.png'">
                    <button class="change-photo-btn" onclick="openEditModal()">
                        <i class="fas fa-camera"></i>
                    </button>
                </div>
                <h3><?= htmlspecialchars($user["username"]) ?></h3>
                <p class="member-since">Member since <?= date('F Y', strtotime($user["created_at"] ?? 'now')) ?></p>
            </div>
            <div class="profile-stats">
                <div class="stat-item">
                    <i class="fas fa-calendar-check"></i>
                    <div>
                        <strong><?= $totalBookings ?></strong>
                        <span>Total Bookings</span>
                    </div>
                </div>
                <div class="stat-item">
                    <i class="fas fa-gem"></i>
                    <div>
                        <strong>Silver</strong>
                        <span>Membership Tier</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="profile-details">
            <div class="info-card">
                <div class="card-header">
                    <h3><i class="fas fa-info-circle"></i> Personal Information</h3>
                    <button class="edit-info-btn" onclick="openEditModal()">
                        <i class="fas fa-edit"></i> Edit Profile
                    </button>
                </div>
                <div class="info-content">
                    <div class="info-row">
                        <label><i class="fas fa-user"></i> Username</label>
                        <p><?= htmlspecialchars($user["username"]) ?></p>
                    </div>
                    <div class="info-row">
                        <label><i class="fas fa-envelope"></i> Email Address</label>
                        <p><?= htmlspecialchars($user["email"]) ?></p>
                    </div>
                </div>
            </div>

            <div class="info-card">
                <div class="card-header">
                    <h3><i class="fas fa-shield-alt"></i> Account Security</h3>
                </div>
                <div class="info-content">
                    <div class="info-row">
                        <label><i class="fas fa-lock"></i> Password</label>
                        <p>••••••••</p>
                        <button class="change-password-link" onclick="openEditModal()">Change Password</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Profile Modal -->
    <div id="editProfileModal" class="modal-overlay">
        <div class="modal-container">
            <div class="modal-header">
                <h3><i class="fas fa-user-edit"></i> Edit Profile</h3>
                <button class="modal-close" onclick="closeEditModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form id="editProfileForm" enctype="multipart/form-data">
                    <div class="avatar-upload-section">
                        <div class="current-avatar">
                            <img id="previewImage" src="../assets/uploads/profiles/<?= $profileImage ?>" 
                                 onerror="this.src='../assets/images/default-avatar.png'">
                        </div>
                        <div class="upload-controls">
                            <label for="imageInput" class="upload-label">
                                <i class="fas fa-upload"></i> Choose New Photo
                            </label>
                            <input type="file" name="profile_image" id="imageInput" accept="image/*" style="display: none;">
                            <small>Recommended: Square image, max 2MB</small>
                        </div>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-user"></i> Username</label>
                        <input type="text" name="username" value="<?= htmlspecialchars($user["username"]) ?>" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-envelope"></i> Email</label>
                        <input type="email" name="email" value="<?= htmlspecialchars($user["email"]) ?>" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-lock"></i> New Password (Optional)</label>
                        <input type="password" name="password" placeholder="Leave blank to keep current password">
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-lock"></i> Confirm Password</label>
                        <input type="password" name="confirm_password" placeholder="Confirm new password">
                    </div>

                    <div class="modal-actions">
                        <button type="button" class="btn-cancel" onclick="closeEditModal()">Cancel</button>
                        <button type="submit" class="btn-save">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

</div>

    <!-- BOOKING MODAL -->
    <div id="bookingModal" class="modal-overlay" style="display: none;">
        <div class="modal-container booking-modal">
            <div class="modal-header">
                <h2><i class="fas fa-suitcase"></i> Complete Your Booking</h2>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>

            <div class="modal-body">
                <div class="booking-summary">
                    <h3 id="roomName">Room Name</h3>
                    <p class="room-price" id="roomPrice">₱0 / night</p>
                </div>

                <div class="date-section">
                    <div class="date-input">
                        <label><i class="fas fa-calendar-plus"></i> Check-in</label>
                        <input type="date" id="check_in">
                    </div>
                    <div class="date-input">
                        <label><i class="fas fa-calendar-minus"></i> Check-out</label>
                        <input type="date" id="check_out">
                    </div>
                </div>
                <div id="availability-msg" class="availability-msg"></div>

                <div class="price-breakdown">
                    <div class="price-row">
                        <span>Subtotal</span>
                        <span id="subtotal">₱0</span>
                    </div>
                    <div class="price-row">
                        <span>Service Fee</span>
                        <span>₱50</span>
                    </div>
                    <div class="price-row total">
                        <span>Total</span>
                        <span id="total">₱0</span>
                    </div>
                </div>

                <div class="payment-methods">
                    <h4>Select Payment Method</h4>
                    <div class="method active" data-value="pay_now">
                        <div class="method-icon">
                            <i class="fab fa-gcash"></i>
                        </div>
                        <div class="method-info">
                            <strong>GCash</strong>
                            <p>Instant mobile payment</p>
                        </div>
                        <span class="check">✓</span>
                    </div>
                    <div class="method" data-value="pay_later">
                        <div class="method-icon">
                            <i class="fas fa-hotel"></i>
                        </div>
                        <div class="method-info">
                            <strong>Pay at Hotel</strong>
                            <p>Reserve now, pay later</p>
                        </div>
                    </div>
                </div>

                <button id="confirm-btn" class="btn-confirm" disabled>Confirm & Pay</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script>
let currentRoomId = null;
let currentRoomPrice = 0;
let selectedPayment = "pay_now";
let flatpickrInstances = {};

function showNotification(message, type = 'success') {
    const notification = document.createElement('div');
    notification.className = `notification-toast ${type}`;
    notification.innerHTML = `<i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i> ${message}`;
    document.body.appendChild(notification);
    setTimeout(() => notification.remove(), 3000);
}

function openBookingModal(roomId, name, price) {
    currentRoomId = roomId;
    currentRoomPrice = price;
    
    document.getElementById("bookingModal").style.display = "flex";
    document.getElementById("roomName").textContent = name;
    document.getElementById("roomPrice").textContent = "₱" + price + " / night";
    
    document.getElementById("check_in").value = "";
    document.getElementById("check_out").value = "";
    document.getElementById("subtotal").textContent = "₱0";
    document.getElementById("total").textContent = "₱0";
    document.getElementById("confirm-btn").disabled = true;
    document.getElementById("availability-msg").innerHTML = "";
    
    loadBookedDates(roomId);
}

function closeModal() {
    document.getElementById("bookingModal").style.display = "none";
    if (flatpickrInstances.checkIn) flatpickrInstances.checkIn.destroy();
    if (flatpickrInstances.checkOut) flatpickrInstances.checkOut.destroy();
    flatpickrInstances = {};
}

document.getElementById("bookingModal").addEventListener("click", function(e) {
    if (e.target === this || e.target.classList.contains('modal-close')) closeModal();
});

document.querySelectorAll(".method").forEach(el => {
    el.addEventListener("click", () => {
        document.querySelectorAll(".method").forEach(m => m.classList.remove("active"));
        el.classList.add("active");
        selectedPayment = el.dataset.value;
        document.getElementById("confirm-btn").textContent = selectedPayment === "pay_now" ? "Confirm & Pay" : "Reserve Now";
    });
});

function calculatePrice() {
    const checkIn = document.getElementById("check_in").value;
    const checkOut = document.getElementById("check_out").value;
    if (!checkIn || !checkOut) return;
    
    const inDate = new Date(checkIn);
    const outDate = new Date(checkOut);
    if (outDate <= inDate) return;
    
    const nights = Math.ceil((outDate - inDate) / (1000 * 60 * 60 * 24));
    const subtotal = nights * currentRoomPrice;
    const total = subtotal + 50;
    
    document.getElementById("subtotal").textContent = "₱" + subtotal.toLocaleString();
    document.getElementById("total").textContent = "₱" + total.toLocaleString();
}

let availabilityCheckTimeout;
function checkAvailability() {
    const checkIn = document.getElementById("check_in").value;
    const checkOut = document.getElementById("check_out").value;
    const msgDiv = document.getElementById("availability-msg");
    const btn = document.getElementById("confirm-btn");
    
    if (!checkIn || !checkOut || !currentRoomId) return;
    if (availabilityCheckTimeout) clearTimeout(availabilityCheckTimeout);
    
    msgDiv.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Checking availability...';
    msgDiv.className = 'availability-msg checking';
    btn.disabled = true;
    
    availabilityCheckTimeout = setTimeout(() => {
        fetch("check_availability.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: `room_id=${currentRoomId}&check_in=${checkIn}&check_out=${checkOut}`
        })
        .then(res => res.json())
        .then(data => {
            if (data.available) {
                msgDiv.innerHTML = '<i class="fas fa-check-circle"></i> Available! Ready for booking.';
                msgDiv.className = 'availability-msg success';
                btn.disabled = false;
            } else {
                msgDiv.innerHTML = '<i class="fas fa-times-circle"></i> ' + (data.message || "Not available for selected dates");
                msgDiv.className = 'availability-msg error';
                btn.disabled = true;
            }
        })
        .catch(() => {
            msgDiv.innerHTML = '<i class="fas fa-exclamation-circle"></i> Error checking availability';
            msgDiv.className = 'availability-msg error';
            btn.disabled = true;
        });
    }, 300);
}

function loadBookedDates(roomId) {
    fetch(`get_booked_dates.php?room_id=${roomId}`)
    .then(res => res.json())
    .then(disabledDates => {
        const today = new Date().toISOString().split("T")[0];
        
        if (flatpickrInstances.checkIn) flatpickrInstances.checkIn.destroy();
        if (flatpickrInstances.checkOut) flatpickrInstances.checkOut.destroy();
        
        flatpickrInstances.checkIn = flatpickr("#check_in", {
            dateFormat: "Y-m-d",
            minDate: today,
            disable: disabledDates,
            onChange: function(selectedDates, dateStr) {
                if (dateStr && flatpickrInstances.checkOut) {
                    flatpickrInstances.checkOut.set("minDate", dateStr);
                }
                calculatePrice();
                checkAvailability();
            }
        });
        
        flatpickrInstances.checkOut = flatpickr("#check_out", {
            dateFormat: "Y-m-d",
            minDate: today,
            disable: disabledDates,
            onChange: function() {
                calculatePrice();
                checkAvailability();
            }
        });
    })
    .catch(() => {
        const today = new Date().toISOString().split("T")[0];
        flatpickrInstances.checkIn = flatpickr("#check_in", {
            dateFormat: "Y-m-d",
            minDate: today,
            onChange: function(selectedDates, dateStr) {
                if (dateStr && flatpickrInstances.checkOut) {
                    flatpickrInstances.checkOut.set("minDate", dateStr);
                }
                calculatePrice();
                checkAvailability();
            }
        });
        flatpickrInstances.checkOut = flatpickr("#check_out", {
            dateFormat: "Y-m-d",
            minDate: today,
            onChange: function() {
                calculatePrice();
                checkAvailability();
            }
        });
    });
}

document.getElementById("confirm-btn").addEventListener("click", function() {
    const checkIn = document.getElementById("check_in").value;
    const checkOut = document.getElementById("check_out").value;
    
    if (!checkIn || !checkOut || !currentRoomId) {
        alert("Please select dates");
        return;
    }
    
    const btn = this;
    const originalText = btn.textContent;
    btn.textContent = '<i class="fas fa-spinner fa-spin"></i> Processing...';
    btn.disabled = true;
    
    const formData = new FormData();
    formData.append("room_id", currentRoomId);
    formData.append("check_in", checkIn);
    formData.append("check_out", checkOut);
    formData.append("payment_option", selectedPayment);

    fetch("process_booking.php", {
        method: "POST",
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            if (data.redirect) {
                window.location.href = data.redirect;
            } else {
                showNotification("Booking confirmed successfully!", "success");
                closeModal();
                setTimeout(() => location.reload(), 1500);
            }
        } else {
            showNotification(data.message || "Booking failed", "error");
            btn.textContent = originalText;
            btn.disabled = false;
        }
    })
    .catch(() => {
        showNotification("Error processing booking", "error");
        btn.textContent = originalText;
        btn.disabled = false;
    });
});

// Review submission
document.querySelectorAll(".review-form").forEach(form => {
    form.addEventListener("submit", function(e) {
        e.preventDefault();
        const ratingInput = form.querySelector(".rating-value");
        
        if (!ratingInput.value || ratingInput.value == 0) {
            alert("Please select a rating");
            return;
        }
        
        const formData = new FormData(form);
        const section = form.closest(".review-section");
        
        fetch("submit_review.php", {
            method: "POST",
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                showNotification("Review submitted!", "success");
                setTimeout(() => location.reload(), 1000);
            } else {
                alert(data.message || "Failed to submit review");
            }
        })
        .catch(() => alert("Error submitting review"));
    });
});

// Star rating
document.querySelectorAll(".star-input").forEach(container => {
    const stars = container.querySelectorAll("span");
    const ratingInput = container.closest(".review-form").querySelector(".rating-value");
    
    stars.forEach(star => {
        star.addEventListener("click", function() {
            const value = parseInt(this.dataset.value);
            ratingInput.value = value;
            stars.forEach((s, index) => {
                s.textContent = index < value ? "★" : "☆";
            });
        });
    });
});

let lastState = {};

function showBookedToast(roomId) {
    const toast = document.createElement("div");
    toast.className = "booking-toast";
    toast.innerHTML = '<i class="fas fa-fire"></i> Room just got booked!';
    document.body.appendChild(toast);
    setTimeout(() => toast.classList.add("show"), 50);
    setTimeout(() => {
        toast.classList.remove("show");
        setTimeout(() => toast.remove(), 300);
    }, 3000);
}

function updateRoomStatus() {
    const checkIn = document.querySelector("#check_in")?.value || "";
    const checkOut = document.querySelector("#check_out")?.value || "";

    fetch(`fetch_room_status.php?check_in=${checkIn}&check_out=${checkOut}`)
        .then(res => res.json())
        .then(data => {
            data.forEach(room => {
                const card = document.querySelector(`.room-card[data-room-id="${room.id}"]`);
                if (!card) return;

                const prevStatus = lastState[room.id];
                const newStatus = room.status;

                if (prevStatus === "available" && newStatus === "occupied") {
                    showBookedToast(room.id);
                    card.classList.add("just-booked");
                    setTimeout(() => card.classList.remove("just-booked"), 2000);
                }

                lastState[room.id] = newStatus;

                const badge = card.querySelector(".room-status");
                const btn = card.querySelector(".book-btn");

                if (newStatus === "occupied") {
                    badge.textContent = "Occupied";
                    badge.className = "room-status status-occupied";
                    if (btn) {
                        btn.disabled = true;
                        btn.innerHTML = '<span>Unavailable</span>';
                    }
                } else {
                    badge.textContent = "Available";
                    badge.className = "room-status status-available";
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = '<span>Book Now</span><small>From ₱' + room.price + '/night</small>';
                    }
                }
            });
        });
}

setInterval(updateRoomStatus, 5000);
updateRoomStatus();

// Profile Edit Functions
function openEditModal() {
    document.getElementById("editProfileModal").style.display = "flex";
    document.body.style.overflow = "hidden";
}

function closeEditModal() {
    document.getElementById("editProfileModal").style.display = "none";
    document.body.style.overflow = "auto";
}

// Close when clicking outside
window.addEventListener("click", function(e) {
    const modal = document.getElementById("editProfileModal");
    if (e.target === modal) closeEditModal();
});

// Image preview
document.getElementById("imageInput").addEventListener("change", function(e) {
    const file = e.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById("previewImage").src = e.target.result;
            document.getElementById("profileAvatar").src = e.target.result;
        };
        reader.readAsDataURL(file);
    }
});

// Submit profile edit via AJAX
document.getElementById("editProfileForm").addEventListener("submit", function(e) {
    e.preventDefault();

    const password = this.querySelector('[name="password"]').value;
    const confirmPassword = this.querySelector('[name="confirm_password"]').value;
    
    if (password !== confirmPassword) {
        alert("Passwords do not match!");
        return;
    }

    const formData = new FormData(this);

    fetch("update_profile.php", {
        method: "POST",
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showNotification("Profile updated successfully!", "success");
            setTimeout(() => location.reload(), 1000);
        } else {
            alert(data.message || "Update failed");
        }
    })
    .catch(() => alert("Error updating profile"));
});

// Cancel booking function
function cancelBooking(bookingId) {
    if (confirm('Are you sure you want to cancel this booking?')) {
        showNotification('Cancelling booking...', 'info');
        fetch('cancel_booking.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'booking_id=' + bookingId
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                showNotification('Booking cancelled successfully', 'success');
                setTimeout(() => location.reload(), 1500);
            } else {
                showNotification(data.message || 'Failed to cancel booking', 'error');
            }
        })
        .catch(() => showNotification('Error cancelling booking', 'error'));
    }
}

// View booking details
// View booking details
function viewBookingDetails(bookingId) {
    window.location.href = 'view_booking_details.php?booking_id=' + bookingId;
}

// Write review
function writeReview(bookingId) {
    // First get the room ID from the booking
    fetch('get_booking_room.php?booking_id=' + bookingId)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                window.location.href = '?page=rooms&room_id=' + data.room_id + '#reviews';
            } else {
                showNotification('Could not load room details', 'error');
            }
        })
        .catch(() => {
            window.location.href = '?page=rooms#reviews';
        });
}


// Rebook room
function rebookRoom(bookingId) {
    window.location.href = '?page=rooms';
}

// Contact support
function contactSupport(bookingId) {
    showNotification('Please email support@grandhorizon.com', 'info');
}
</script>

</body>
</html>