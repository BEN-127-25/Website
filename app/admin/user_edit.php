<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/auth.php";
admin_required();

$id = $_GET["id"] ?? null;
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();

if (!$user) die("User not found");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $role   = $_POST["role"];
    $status = $_POST["status"];

    $update = $pdo->prepare(
        "UPDATE users SET role = ?, status = ? WHERE id = ?"
    );
    $update->execute([$role, $status, $id]);

    header("Location: users.php");
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Edit User</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<div class="admin-layout">
    <aside class="sidebar">
        <h2 class="logo">Hotel Admin</h2>
        <nav>
            <a href="users.php" class="active">Users</a>
            <a href="../public/logout.php" class="logout">Logout</a>
        </nav>
    </aside>

    <main class="admin-content">
        <h1>Edit User</h1>

        <div class="card" style="max-width:420px;">
            <form method="POST">
                <p><strong><?= htmlspecialchars($user["username"]) ?></strong></p>
                <p><?= htmlspecialchars($user["email"]) ?></p>

                <label>Role</label>
                <select name="role">
                    <option value="user" <?= $user["role"]=="user"?"selected":"" ?>>User</option>
                    <option value="admin" <?= $user["role"]=="admin"?"selected":"" ?>>Admin</option>
                </select>

                <label>Status</label>
                <select name="status">
                    <option value="1" <?= $user["status"]?"selected":"" ?>>Active</option>
                    <option value="0" <?= !$user["status"]?"selected":"" ?>>Disabled</option>
                </select>

                <button class="btn">Save</button>
            </form>
        </div>
    </main>
</div>

</body>
</html>
