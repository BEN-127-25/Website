<?php
require_once __DIR__ . "/../config/database.php";

$rooms = $pdo->query("
    SELECT rooms.*, room_types.name 
    FROM rooms 
    JOIN room_types ON rooms.type_id = room_types.id
")->fetchAll();

$types = $pdo->query("SELECT * FROM room_types")->fetchAll();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Admin Rooms</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body>

<h2>Room Management</h2>

<button onclick="openAddModal()">+ Add Room</button>

<table>
    <tr>
        <th>ID</th>
        <th>Room #</th>
        <th>Type</th>
        <th>Actions</th>
    </tr>

    <?php foreach ($rooms as $room): ?>
    <tr>
        <td><?= $room['id'] ?></td>
        <td><?= htmlspecialchars($room['room_number']) ?></td>
        <td><?= htmlspecialchars($room['name']) ?></td>
        <td>
            <button onclick="openEditModal(<?= $room['id'] ?>, '<?= $room['room_number'] ?>', <?= $room['type_id'] ?>)">Edit</button>
            <button onclick="deleteRoom(<?= $room['id'] ?>)">Delete</button>
        </td>
    </tr>
    <?php endforeach; ?>
</table>

<!-- ================= MODAL ================= -->
<div id="roomModal" class="modal" style="display:none;">
    <div class="modal-content">

        <h3 id="modalTitle">Add Room</h3>

        <input type="hidden" id="room_id">

        <input type="text" id="room_number" placeholder="Room Number">

        <select id="type_id">
            <?php foreach ($types as $type): ?>
                <option value="<?= $type['id'] ?>">
                    <?= $type['name'] ?> (₱<?= $type['price'] ?>)
                </option>
            <?php endforeach; ?>
        </select>

        <button onclick="saveRoom()">Save</button>
        <button onclick="closeModal()">Cancel</button>

    </div>
</div>

<script>
function openAddModal() {
    document.getElementById("modalTitle").innerText = "Add Room";
    document.getElementById("room_id").value = "";
    document.getElementById("room_number").value = "";
    document.getElementById("roomModal").style.display = "flex";
}

function openEditModal(id, number, type) {
    document.getElementById("modalTitle").innerText = "Edit Room";
    document.getElementById("room_id").value = id;
    document.getElementById("room_number").value = number;
    document.getElementById("type_id").value = type;
    document.getElementById("roomModal").style.display = "flex";
}

function closeModal() {
    document.getElementById("roomModal").style.display = "none";
}

function saveRoom() {
    const id = document.getElementById("room_id").value;
    const room_number = document.getElementById("room_number").value;
    const type_id = document.getElementById("type_id").value;

    fetch("ajax/save_room.php", {
        method: "POST",
        headers: {"Content-Type": "application/x-www-form-urlencoded"},
        body: `id=${id}&room_number=${room_number}&type_id=${type_id}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) location.reload();
        else alert(data.message);
    });
}

function deleteRoom(id) {
    if (!confirm("Delete this room?")) return;

    fetch("ajax/delete_room.php", {
        method: "POST",
        headers: {"Content-Type": "application/x-www-form-urlencoded"},
        body: `id=${id}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) location.reload();
        else alert("Delete failed");
    });
}
</script>

</body>
</html>