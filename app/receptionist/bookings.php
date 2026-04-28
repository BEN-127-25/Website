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

// Get filter parameters
$statusFilter = $_GET['status'] ?? 'all';
$searchFilter = $_GET['search'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

// Build query
$query = "
    SELECT b.*, u.username, u.email, r.room_number, rt.name as room_type, rt.price
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN rooms r ON b.room_id = r.id
    JOIN room_types rt ON r.type_id = rt.id
    WHERE 1=1
";

$params = [];

if ($statusFilter !== 'all') {
    $query .= " AND b.status = ?";
    $params[] = $statusFilter;
}

if (!empty($searchFilter)) {
    $query .= " AND (u.username LIKE ? OR u.email LIKE ? OR r.room_number LIKE ?)";
    $searchTerm = "%$searchFilter%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

if (!empty($dateFrom)) {
    $query .= " AND b.check_in >= ?";
    $params[] = $dateFrom;
}

if (!empty($dateTo)) {
    $query .= " AND b.check_out <= ?";
    $params[] = $dateTo;
}

$query .= " ORDER BY b.created_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$allBookings = $stmt->fetchAll();

// Get summary stats
$totalBookings = count($allBookings);
$totalRevenue = 0;
$pendingCount = 0;
$approvedCount = 0;
$completedCount = 0;
$cancelledCount = 0;

foreach ($allBookings as $booking) {
    $nights = (strtotime($booking['check_out']) - strtotime($booking['check_in'])) / (60*60*24);
    $amount = $nights * $booking['price'];
    
    if ($booking['status'] == 'approved' || $booking['status'] == 'completed') {
        $totalRevenue += $amount;
    }
    
    switch ($booking['status']) {
        case 'pending': $pendingCount++; break;
        case 'approved': $approvedCount++; break;
        case 'completed': $completedCount++; break;
        case 'cancelled': $cancelledCount++; break;
    }
}

// Get upcoming bookings (next 7 days)
$upcoming = $pdo->prepare("
    SELECT b.*, u.username, r.room_number, rt.name as room_type
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN rooms r ON b.room_id = r.id
    JOIN room_types rt ON r.type_id = rt.id
    WHERE b.check_in BETWEEN ? AND ? AND b.status = 'approved'
    ORDER BY b.check_in ASC
");
$upcoming->execute([$today, date('Y-m-d', strtotime('+7 days'))]);
$upcomingBookings = $upcoming->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Bookings | Receptionist</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/receptionist.css">
    <style>
        .filters-bar {
            background: white;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 24px;
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            align-items: flex-end;
        }
        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        .filter-group label {
            font-size: 0.7rem;
            font-weight: 600;
            color: var(--gray-600);
            text-transform: uppercase;
        }
        .filter-group input, .filter-group select {
            padding: 8px 12px;
            border: 1px solid var(--gray-200);
            border-radius: 8px;
            font-size: 0.85rem;
            min-width: 150px;
        }
        .filter-group input:focus, .filter-group select:focus {
            outline: none;
            border-color: var(--primary);
        }
        .btn-reset {
            background: var(--gray-200);
            color: var(--gray-700);
            border: none;
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
        }
        .summary-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        .summary-card {
            background: white;
            padding: 16px;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        .summary-card .number {
            font-size: 1.8rem;
            font-weight: bold;
        }
        .summary-card .label {
            font-size: 0.7rem;
            color: var(--gray-600);
            text-transform: uppercase;
        }
        .summary-card.total .number { color: var(--primary); }
        .summary-card.pending .number { color: var(--warning); }
        .summary-card.approved .number { color: var(--success); }
        .summary-card.completed .number { color: var(--info); }
        .summary-card.cancelled .number { color: var(--danger); }
        .summary-card.revenue .number { color: var(--primary); font-size: 1.4rem; }
        
        .status-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        .status-pending { background: #fed7aa; color: #92400e; }
        .status-approved { background: #d1fae5; color: #065f46; }
        .status-completed { background: #dbeafe; color: #1e40af; }
        .status-cancelled { background: #fee2e2; color: #991b1b; }
        
        .booking-row {
            cursor: pointer;
            transition: background 0.2s;
        }
        .booking-row:hover {
            background: var(--gray-50);
        }
        .booking-details-modal {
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
            max-width: 500px;
            max-height: 80vh;
            overflow-y: auto;
        }
        .modal-header {
            padding: 16px 20px;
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
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid var(--gray-100);
        }
        .detail-label {
            font-weight: 600;
            color: var(--gray-600);
        }
        .upcoming-list {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 10px;
        }
        .upcoming-badge {
            background: #e0e7ff;
            color: var(--primary);
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
        }
        @media (max-width: 768px) {
            .filters-bar {
                flex-direction: column;
            }
            .filter-group input, .filter-group select {
                width: 100%;
            }
            .summary-stats {
                grid-template-columns: repeat(2, 1fr);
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
            <a href="bookings.php" class="active">
                <i class="fas fa-calendar-alt"></i>
                <span>All Bookings</span>
            </a>
            <a href="walkin.php">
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
                <h1>All Bookings</h1>
                <p>View and manage all reservations</p>
            </div>
            <div class="receptionist-badge">
                <i class="fas fa-calendar-alt"></i>
                Bookings Overview
            </div>
        </div>

        <!-- Summary Stats -->
        <div class="summary-stats">
            <div class="summary-card total">
                <div class="number"><?= $totalBookings ?></div>
                <div class="label">Total Bookings</div>
            </div>
            <div class="summary-card pending">
                <div class="number"><?= $pendingCount ?></div>
                <div class="label">Pending</div>
            </div>
            <div class="summary-card approved">
                <div class="number"><?= $approvedCount ?></div>
                <div class="label">Active/Approved</div>
            </div>
            <div class="summary-card completed">
                <div class="number"><?= $completedCount ?></div>
                <div class="label">Completed</div>
            </div>
            <div class="summary-card cancelled">
                <div class="number"><?= $cancelledCount ?></div>
                <div class="label">Cancelled</div>
            </div>
            <div class="summary-card revenue">
                <div class="number">$<?= number_format($totalRevenue, 2) ?></div>
                <div class="label">Total Revenue</div>
            </div>
        </div>

        <!-- Upcoming Bookings Alert -->
        <?php if (count($upcomingBookings) > 0): ?>
            <div class="alert alert-info" style="background: #dbeafe; color: #1e40af; margin-bottom: 20px;">
                <i class="fas fa-bell"></i>
                <strong>Upcoming Arrivals (Next 7 days):</strong>
                <div class="upcoming-list">
                    <?php foreach ($upcomingBookings as $upcoming): ?>
                        <span class="upcoming-badge">
                            <?= date('M d', strtotime($upcoming['check_in'])) ?>: 
                            <?= htmlspecialchars($upcoming['username']) ?> (Room <?= $upcoming['room_number'] ?>)
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Filters -->
        <div class="filters-bar">
            <form method="GET" style="display: flex; flex-wrap: wrap; gap: 15px; width: 100%; align-items: flex-end;">
                <div class="filter-group">
                    <label><i class="fas fa-filter"></i> Status</label>
                    <select name="status">
                        <option value="all" <?= $statusFilter == 'all' ? 'selected' : '' ?>>All Status</option>
                        <option value="pending" <?= $statusFilter == 'pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="approved" <?= $statusFilter == 'approved' ? 'selected' : '' ?>>Approved</option>
                        <option value="completed" <?= $statusFilter == 'completed' ? 'selected' : '' ?>>Completed</option>
                        <option value="cancelled" <?= $statusFilter == 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label><i class="fas fa-search"></i> Search</label>
                    <input type="text" name="search" placeholder="Guest name, email, room..." value="<?= htmlspecialchars($searchFilter) ?>">
                </div>
                <div class="filter-group">
                    <label><i class="fas fa-calendar"></i> From Date</label>
                    <input type="date" name="date_from" value="<?= $dateFrom ?>">
                </div>
                <div class="filter-group">
                    <label><i class="fas fa-calendar"></i> To Date</label>
                    <input type="date" name="date_to" value="<?= $dateTo ?>">
                </div>
                <div class="filter-group">
                    <button type="submit" class="btn-primary" style="padding: 8px 20px;">
                        <i class="fas fa-search"></i> Apply Filters
                    </button>
                    <a href="bookings.php" class="btn-reset" style="padding: 8px 16px; text-decoration: none; display: inline-block; text-align: center;">
                        <i class="fas fa-undo"></i> Reset
                    </a>
                </div>
            </form>
        </div>

        <!-- Bookings Table -->
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-list"></i> Booking Records</h3>
                <span class="badge-count"><?= count($allBookings) ?> records found</span>
            </div>
            <div class="card-body" style="padding: 0;">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Guest</th>
                                <th>Room</th>
                                <th>Type</th>
                                <th>Check In</th>
                                <th>Check Out</th>
                                <th>Nights</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Booked On</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($allBookings) > 0): ?>
                                <?php foreach ($allBookings as $booking): 
                                    $nights = (strtotime($booking['check_out']) - strtotime($booking['check_in'])) / (60*60*24);
                                    $total = $nights * $booking['price'];
                                    $statusClass = '';
                                    switch($booking['status']) {
                                        case 'pending': $statusClass = 'status-pending'; break;
                                        case 'approved': $statusClass = 'status-approved'; break;
                                        case 'completed': $statusClass = 'status-completed'; break;
                                        case 'cancelled': $statusClass = 'status-cancelled'; break;
                                    }
                                ?>
                                    <tr class="booking-row" onclick="showBookingDetails(<?= htmlspecialchars(json_encode($booking)) ?>, <?= $nights ?>, <?= $total ?>)">
                                        <td>#<?= $booking['id'] ?></td>
                                        <td><?= htmlspecialchars($booking['username']) ?></td>
                                        <td>Room <?= htmlspecialchars($booking['room_number']) ?></td>
                                        <td><?= htmlspecialchars($booking['room_type']) ?></td>
                                        <td><?= date('M d, Y', strtotime($booking['check_in'])) ?></td>
                                        <td><?= date('M d, Y', strtotime($booking['check_out'])) ?></td>
                                        <td><?= $nights ?></td>
                                        <td>$<?= number_format($total, 2) ?></td>
                                        <td><span class="status-badge <?= $statusClass ?>"><?= ucfirst($booking['status']) ?></span></td>
                                        <td><?= date('M d, Y', strtotime($booking['created_at'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="10" style="text-align: center; padding: 40px;">
                                        <i class="fas fa-calendar-times" style="font-size: 2rem; opacity: 0.5; margin-bottom: 10px; display: block;"></i>
                                        No bookings found
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
</div>

<!-- Booking Details Modal -->
<div id="bookingModal" class="booking-details-modal" onclick="closeModalOnOutside(event)">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fas fa-receipt"></i> Booking Details</h3>
            <button onclick="closeBookingModal()" style="background: none; border: none; font-size: 24px; cursor: pointer;">&times;</button>
        </div>
        <div class="modal-body" id="modalBody">
            <!-- Dynamic content will be inserted here -->
        </div>
    </div>
</div>

<script>
let currentBooking = null;

function showBookingDetails(booking, nights, total) {
    currentBooking = booking;
    
    const modalBody = document.getElementById('modalBody');
    const statusClass = {
        'pending': 'status-pending',
        'approved': 'status-approved', 
        'completed': 'status-completed',
        'cancelled': 'status-cancelled'
    }[booking.status] || '';
    
    modalBody.innerHTML = `
        <div class="detail-row">
            <span class="detail-label">Booking ID:</span>
            <span>#${booking.id}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Guest Name:</span>
            <span>${escapeHtml(booking.username)}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Email:</span>
            <span>${escapeHtml(booking.email)}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Room Number:</span>
            <span>${escapeHtml(booking.room_number)}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Room Type:</span>
            <span>${escapeHtml(booking.room_type)}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Price per Night:</span>
            <span>$${parseFloat(booking.price).toFixed(2)}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Check In:</span>
            <span>${formatDate(booking.check_in)}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Check Out:</span>
            <span>${formatDate(booking.check_out)}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Nights Stayed:</span>
            <span>${nights} night(s)</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Total Amount:</span>
            <span><strong>$${parseFloat(total).toFixed(2)}</strong></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Status:</span>
            <span><span class="status-badge ${statusClass}">${booking.status.charAt(0).toUpperCase() + booking.status.slice(1)}</span></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Booked On:</span>
            <span>${formatDate(booking.created_at)}</span>
        </div>
    `;
    
    document.getElementById('bookingModal').style.display = 'flex';
}

function formatDate(dateString) {
    const date = new Date(dateString);
    return date.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function closeBookingModal() {
    document.getElementById('bookingModal').style.display = 'none';
}

function closeModalOnOutside(event) {
    if (event.target === document.getElementById('bookingModal')) {
        closeBookingModal();
    }
}

// Close modal with Escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeBookingModal();
    }
});
</script>

</body>
</html>