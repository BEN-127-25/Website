<?php
require_once __DIR__ . "/../config/database.php";

$where = "WHERE 1=1";
$params = [];

/* SEARCH */
if (!empty($_GET["search"])) {
    $where .= " AND (u.username LIKE ? OR r.room_number LIKE ?)";
    $params[] = "%" . $_GET["search"] . "%";
    $params[] = "%" . $_GET["search"] . "%";
}

/* STATUS */
if (!empty($_GET["status"])) {
    $where .= " AND b.status = ?";
    $params[] = $_GET["status"];
}

$stmt = $pdo->prepare("
    SELECT b.*, u.username, r.room_number, rt.price
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN rooms r ON b.room_id = r.id
    JOIN room_types rt ON r.type_id = rt.id
    $where
    ORDER BY b.check_in ASC
");

$stmt->execute($params);
$bookings = $stmt->fetchAll();

/* RETURN TABLE ONLY */
foreach ($bookings as $b):
    $nights = (strtotime($b["check_out"]) - strtotime($b["check_in"])) / (60*60*24);
    $total = $nights * $b["price"];
?>
<tr>
    <td><?= $b["id"] ?></td>
    <td><?= htmlspecialchars($b["username"]) ?></td>
    <td><?= htmlspecialchars($b["room_number"]) ?></td>
    <td>$<?= number_format($total, 2) ?></td>
    <td><span class="status <?= $b["status"] ?>"><?= ucfirst($b["status"]) ?></span></td>
    <td><?= $b["check_in"] ?></td>
    <td><?= $b["check_out"] ?></td>
    <td>
        <a href="?page=bookings&edit_booking=<?= $b['id'] ?>">Edit</a>

        <?php if ($b["status"] === "pending"): ?>
            | <a href="?page=bookings&approve=<?= $b["id"] ?>">Approve</a>
            | <a href="?page=bookings&cancel=<?= $b["id"] ?>">Cancel</a>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>