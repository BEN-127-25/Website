<?php
require_once __DIR__ . "/../helpers/auth.php";
require_once __DIR__ . "/../config/database.php";

// Check if user is receptionist or admin
$user = $_SESSION["user"];
if ($user["role"] !== 'receptionist' && $user["role"] !== 'admin') {
    header("Location: ../public/index.php");
    exit;
}

date_default_timezone_set('Asia/Manila');
$today = date("Y-m-d");

// Get search parameters
$searchTerm = $_GET['search'] ?? '';
$searchType = $_GET['search_type'] ?? 'name'; // name, email, room, booking_id
$statusFilter = $_GET['status'] ?? 'all';

// Initialize variables
$searchResults = [];
$selectedGuest = null;
$guestBookings = [];

// Handle guest search
if (!empty($searchTerm)) {
    $query = "
        SELECT DISTINCT u.id, u.username, u.email, u.created_at as member_since,
               (SELECT COUNT(*) FROM bookings WHERE user_id = u.id) as total_bookings,
               (SELECT COUNT(*) FROM bookings WHERE user_id = u.id AND status = 'completed') as completed_bookings,
               (SELECT COUNT(*) FROM bookings WHERE user_id = u.id AND status = 'approved') as active_bookings
        FROM users u
        WHERE 1=1
    ";
    
    $params = [];
    
    switch ($searchType) {
        case 'name':
            $query .= " AND u.username LIKE ?";
            $params[] = "%$searchTerm%";
            break;
        case 'email':
            $query .= " AND u.email LIKE ?";
            $params[] = "%$searchTerm%";
            break;
        case 'room':
            $query .= " AND EXISTS (SELECT 1 FROM bookings b JOIN rooms r ON b.room_id = r.id WHERE b.user_id = u.id AND r.room_number LIKE ?)";
            $params[] = "%$searchTerm%";
            break;
        case 'booking_id':
            $query .= " AND EXISTS (SELECT 1 FROM bookings b WHERE b.user_id = u.id AND b.id = ?)";
            $params[] = $searchTerm;
            break;
    }
    
    $query .= " ORDER BY u.username ASC";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $searchResults = $stmt->fetchAll();
}

// Handle view guest details
if (isset($_GET['view_guest'])) {
    $guestId = $_GET['view_guest'];
    
    // Get guest info
    $stmt = $pdo->prepare("
        SELECT u.*, 
               (SELECT COUNT(*) FROM bookings WHERE user_id = u.id) as total_bookings,
               (SELECT COUNT(*) FROM bookings WHERE user_id = u.id AND status = 'completed') as completed_bookings,
               (SELECT COUNT(*) FROM bookings WHERE user_id = u.id AND status = 'approved') as active_bookings,
               (SELECT COUNT(*) FROM bookings WHERE user_id = u.id AND status = 'pending') as pending_bookings
        FROM users u
        WHERE u.id = ?
    ");
    $stmt->execute([$guestId]);
    $selectedGuest = $stmt->fetch();
    
    // Get guest's booking history
    $stmt = $pdo->prepare("
        SELECT b.*, r.room_number, rt.name as room_type, rt.price
        FROM bookings b
        JOIN rooms r ON b.room_id = r.id
        JOIN room_types rt ON r.type_id = rt.id
        WHERE b.user_id = ?
        ORDER BY b.created_at DESC
        LIMIT 20
    ");
    $stmt->execute([$guestId]);
    $guestBookings = $stmt->fetchAll();
}

// Get current guests (checked in)
$currentGuests = $pdo->prepare("
    SELECT b.*, u.username, u.email, u.id as user_id, r.room_number, rt.name as room_type, rt.price,
           DATEDIFF(b.check_out, CURDATE()) as days_left
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN rooms r ON b.room_id = r.id
    JOIN room_types rt ON r.type_id = rt.id
    WHERE b.status = 'approved' AND b.check_in <= ? AND b.check_out >= ?
    ORDER BY b.check_out ASC
");
$currentGuests->execute([$today, $today]);
$currentList = $currentGuests->fetchAll();

// Get recent guests (last 30 days)
$recentGuests = $pdo->prepare("
    SELECT DISTINCT u.id, u.username, u.email, MAX(b.created_at) as last_booking
    FROM users u
    JOIN bookings b ON u.id = b.user_id
    WHERE b.created_at >= DATE_SUB(?, INTERVAL 30 DAY)
    GROUP BY u.id
    ORDER BY last_booking DESC
    LIMIT 10
");
$recentGuests->execute([$today]);
$recentList = $recentGuests->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Guest Search | Receptionist</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/receptionist.css">
    <style>
        .search-container {
            max-width: 1400px;
            margin: 0 auto;
        }
        .search-card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            margin-bottom: 24px;
            overflow: hidden;
        }
        .search-card-header {
            padding: 20px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
        }
        .search-card-body {
            padding: 24px;
        }
        .search-form {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            align-items: flex-end;
        }
        .search-group {
            flex: 1;
            min-width: 150px;
        }
        .search-group label {
            display: block;
            margin-bottom: 6px;
            font-size: 0.7rem;
            font-weight: 600;
            color: var(--gray-600);
            text-transform: uppercase;
        }
        .search-group input, .search-group select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid var(--gray-200);
            border-radius: 8px;
            font-size: 0.9rem;
        }
        .search-group input:focus, .search-group select:focus {
            outline: none;
            border-color: var(--primary);
        }
        .btn-search {
            background: var(--primary);
            color: white;
            border: none;
            padding: 10px 24px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
        }
        .btn-reset {
            background: var(--gray-200);
            color: var(--gray-700);
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
        .guest-card {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px;
            background: var(--gray-50);
            border-radius: 12px;
            margin-bottom: 12px;
            transition: all 0.2s;
        }
        .guest-card:hover {
            background: white;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        .guest-name {
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 4px;
        }
        .guest-email {
            font-size: 0.75rem;
            color: var(--gray-600);
        }
        .guest-stats {
            display: flex;
            gap: 16px;
            font-size: 0.7rem;
        }
        .stat-badge {
            background: #e0e7ff;
            color: var(--primary);
            padding: 2px 8px;
            border-radius: 20px;
        }
        .btn-view {
            background: var(--primary);
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-size: 0.75rem;
        }
        .two-columns {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
        }
        .current-guest-card {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px;
            background: #fffbeb;
            border-left: 4px solid var(--warning);
            border-radius: 12px;
            margin-bottom: 12px;
        }
        .urgent {
            background: #fee2e2;
            border-left-color: var(--danger);
        }
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }
        .modal-content {
            background: white;
            border-radius: 16px;
            width: 90%;
            max-width: 800px;
            max-height: 85vh;
            overflow-y: auto;
        }
        .modal-header {
            padding: 20px;
            border-bottom: 1px solid var(--gray-200);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .modal-body {
            padding: 20px;
        }
        .detail-row {
            display: flex;
            padding: 10px 0;
            border-bottom: 1px solid var(--gray-100);
        }
        .detail-label {
            width: 140px;
            font-weight: 600;
            color: var(--gray-600);
        }
        .detail-value {
            flex: 1;
        }
        .booking-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
        }
        .booking-table th, .booking-table td {
            padding: 10px;
            text-align: left;
            border-bottom: 1px solid var(--gray-200);
            font-size: 0.8rem;
        }
        .booking-table th {
            background: var(--gray-100);
            font-weight: 600;
        }
        .status-badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 0.65rem;
            font-weight: 600;
        }
        .status-pending { background: #fed7aa; color: #92400e; }
        .status-approved { background: #d1fae5; color: #065f46; }
        .status-completed { background: #dbeafe; color: #1e40af; }
        .status-cancelled { background: #fee2e2; color: #991b1b; }
        @media (max-width: 768px) {
            .two-columns {
                grid-template-columns: 1fr;
            }
            .search-form {
                flex-direction: column;
            }
            .guest-card {
                flex-direction: column;
                text-align: center;
                gap: 12px;
            }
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
            <a href="walkin.php">
                <i class="fas fa-user-plus"></i>
                <span>Walk-in Guest</span>
            </a>
            <a href="guests.php" class="active">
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
                <h1>Guest Search</h1>
                <p>Find guests by name, email, room number, or booking ID</p>
            </div>
            <div class="receptionist-badge">
                <i class="fas fa-users"></i>
                Guest Directory
            </div>
        </div>

        <div class="search-container">
            <!-- Search Form -->
            <div class="search-card">
                <div class="search-card-header">
                    <h3><i class="fas fa-search"></i> Search Guests</h3>
                </div>
                <div class="search-card-body">
                    <form method="GET" class="search-form">
                        <div class="search-group" style="flex: 2;">
                            <label><i class="fas fa-search"></i> Search Term</label>
                            <input type="text" name="search" placeholder="Enter name, email, room number..." value="<?= htmlspecialchars($searchTerm) ?>">
                        </div>
                        <div class="search-group">
                            <label><i class="fas fa-filter"></i> Search By</label>
                            <select name="search_type">
                                <option value="name" <?= $searchType == 'name' ? 'selected' : '' ?>>Guest Name</option>
                                <option value="email" <?= $searchType == 'email' ? 'selected' : '' ?>>Email Address</option>
                                <option value="room" <?= $searchType == 'room' ? 'selected' : '' ?>>Room Number</option>
                                <option value="booking_id" <?= $searchType == 'booking_id' ? 'selected' : '' ?>>Booking ID</option>
                            </select>
                        </div>
                        <div class="search-group">
                            <label>&nbsp;</label>
                            <button type="submit" class="btn-search"><i class="fas fa-search"></i> Search</button>
                            <a href="guests.php" class="btn-reset"><i class="fas fa-undo"></i> Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Search Results -->
            <?php if (!empty($searchTerm)): ?>
                <div class="search-card">
                    <div class="search-card-header" style="background: linear-gradient(135deg, var(--success) 0%, #059669 100%);">
                        <h3><i class="fas fa-list"></i> Search Results (<?= count($searchResults) ?> guests found)</h3>
                    </div>
                    <div class="search-card-body">
                        <?php if (count($searchResults) > 0): ?>
                            <?php foreach ($searchResults as $guest): ?>
                                <div class="guest-card">
                                    <div>
                                        <div class="guest-name"><?= htmlspecialchars($guest['username']) ?></div>
                                        <div class="guest-email"><i class="fas fa-envelope"></i> <?= htmlspecialchars($guest['email']) ?></div>
                                        <div class="guest-stats" style="margin-top: 8px;">
                                            <span class="stat-badge"><i class="fas fa-calendar"></i> Member since <?= date('M Y', strtotime($guest['member_since'])) ?></span>
                                            <span class="stat-badge"><i class="fas fa-book"></i> <?= $guest['total_bookings'] ?> bookings</span>
                                            <?php if ($guest['active_bookings'] > 0): ?>
                                                <span class="stat-badge" style="background: #d1fae5; color: #065f46;"><i class="fas fa-hotel"></i> Currently staying</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div>
                                        <a href="?view_guest=<?= $guest['id'] ?>" class="btn-view"><i class="fas fa-eye"></i> View Details</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-user-slash" style="font-size: 2rem; opacity: 0.5;"></i>
                                <p>No guests found matching "<?= htmlspecialchars($searchTerm) ?>"</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Two Columns for Current and Recent Guests -->
            <div class="two-columns">
                <!-- Currently Staying -->
                <div class="search-card">
                    <div class="search-card-header" style="background: linear-gradient(135deg, var(--warning) 0%, #d97706 100%);">
                        <h3><i class="fas fa-hotel"></i> Currently Staying (<?= count($currentList) ?>)</h3>
                    </div>
                    <div class="search-card-body" style="max-height: 400px; overflow-y: auto;">
                        <?php if (count($currentList) > 0): ?>
                            <?php foreach ($currentList as $guest): ?>
                                <div class="current-guest-card <?= $guest['days_left'] <= 1 ? 'urgent' : '' ?>">
                                    <div>
                                        <div class="guest-name"><?= htmlspecialchars($guest['username']) ?></div>
                                        <div class="guest-email"><?= htmlspecialchars($guest['email']) ?></div>
                                        <div style="font-size: 0.7rem; margin-top: 5px;">
                                            <i class="fas fa-bed"></i> Room <?= $guest['room_number'] ?> (<?= $guest['room_type'] ?>)
                                        </div>
                                    </div>
                                    <div style="text-align: right;">
                                        <div><span class="stat-badge"><i class="fas fa-calendar-check"></i> <?= date('M d', strtotime($guest['check_in'])) ?></span></div>
                                        <div><span class="stat-badge"><i class="fas fa-calendar-times"></i> <?= date('M d', strtotime($guest['check_out'])) ?></span></div>
                                        <?php if ($guest['days_left'] == 0): ?>
                                            <div style="color: var(--danger); font-size: 0.7rem; font-weight: bold;">Check out today!</div>
                                        <?php elseif ($guest['days_left'] == 1): ?>
                                            <div style="color: var(--warning); font-size: 0.7rem;">Check out tomorrow</div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-bed" style="font-size: 2rem;"></i>
                                <p>No guests currently checked in</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Recent Guests (Last 30 Days) -->
                <div class="search-card">
                    <div class="search-card-header" style="background: linear-gradient(135deg, var(--info) 0%, #2563eb 100%);">
                        <h3><i class="fas fa-clock"></i> Recent Guests (Last 30 Days)</h3>
                    </div>
                    <div class="search-card-body" style="max-height: 400px; overflow-y: auto;">
                        <?php if (count($recentList) > 0): ?>
                            <?php foreach ($recentList as $guest): ?>
                                <div class="guest-card" style="margin-bottom: 8px;">
                                    <div>
                                        <div class="guest-name"><?= htmlspecialchars($guest['username']) ?></div>
                                        <div class="guest-email"><?= htmlspecialchars($guest['email']) ?></div>
                                    </div>
                                    <div>
                                        <span class="stat-badge"><i class="fas fa-calendar"></i> <?= date('M d', strtotime($guest['last_booking'])) ?></span>
                                        <a href="?view_guest=<?= $guest['id'] ?>" class="btn-view" style="margin-left: 8px; padding: 4px 12px; font-size: 0.7rem;">View</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-history" style="font-size: 2rem;"></i>
                                <p>No recent guests</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<!-- Guest Details Modal -->
<div id="guestModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fas fa-user-circle"></i> Guest Details</h3>
            <button onclick="closeGuestModal()" style="background: none; border: none; font-size: 24px; cursor: pointer;">&times;</button>
        </div>
        <div class="modal-body">
            <?php if ($selectedGuest): ?>
                <div class="detail-row">
                    <div class="detail-label">Guest Name:</div>
                    <div class="detail-value"><strong><?= htmlspecialchars($selectedGuest['username']) ?></strong></div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Email:</div>
                    <div class="detail-value"><?= htmlspecialchars($selectedGuest['email']) ?></div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Member Since:</div>
                    <div class="detail-value"><?= date('F j, Y', strtotime($selectedGuest['member_since'])) ?></div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Booking Statistics:</div>
                    <div class="detail-value">
                        <span class="stat-badge">Total: <?= $selectedGuest['total_bookings'] ?></span>
                        <span class="stat-badge" style="background: #d1fae5;">Active: <?= $selectedGuest['active_bookings'] ?></span>
                        <span class="stat-badge" style="background: #dbeafe;">Completed: <?= $selectedGuest['completed_bookings'] ?></span>
                        <span class="stat-badge" style="background: #fed7aa;">Pending: <?= $selectedGuest['pending_bookings'] ?></span>
                    </div>
                </div>
                
                <h4 style="margin: 20px 0 10px 0;">Booking History</h4>
                <table class="booking-table">
                    <thead>
                        <tr>
                            <th>Booking ID</th>
                            <th>Room</th>
                            <th>Check In</th>
                            <th>Check Out</th>
                            <th>Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($guestBookings) > 0): ?>
                            <?php foreach ($guestBookings as $booking): 
                                $nights = (strtotime($booking['check_out']) - strtotime($booking['check_in'])) / (60*60*24);
                                $total = $nights * $booking['price'];
                            ?>
                                <tr>
                                    <td>#<?= $booking['id'] ?></td>
                                    <td>Room <?= $booking['room_number'] ?> (<?= $booking['room_type'] ?>)</td>
                                    <td><?= date('M d, Y', strtotime($booking['check_in'])) ?></td>
                                    <td><?= date('M d, Y', strtotime($booking['check_out'])) ?></td>
                                    <td>$<?= number_format($total, 2) ?></td>
                                    <td><span class="status-badge status-<?= $booking['status'] ?>"><?= ucfirst($booking['status']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="6" style="text-align: center;">No bookings found</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function openGuestModal() {
    <?php if (isset($_GET['view_guest'])): ?>
        document.getElementById('guestModal').style.display = 'flex';
    <?php endif; ?>
}

function closeGuestModal() {
    document.getElementById('guestModal').style.display = 'none';
    // Remove view_guest from URL without reload
    const url = new URL(window.location.href);
    url.searchParams.delete('view_guest');
    window.history.pushState({}, '', url);
}

// Close modal on outside click
window.onclick = function(event) {
    const modal = document.getElementById('guestModal');
    if (event.target === modal) {
        closeGuestModal();
    }
}

// Close modal with Escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeGuestModal();
    }
});

// Auto-open modal if view_guest is set
<?php if (isset($_GET['view_guest'])): ?>
    document.addEventListener('DOMContentLoaded', function() {
        openGuestModal();
    });
<?php endif; ?>
</script>

</body>
</html>