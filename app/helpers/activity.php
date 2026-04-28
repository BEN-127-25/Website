<?php 
 function logActivity($pdo, $adminId, $action)
{
    $stmt = $pdo->prepare("
        INSERT INTO activity_logs (admin_id, action)
        VALUES (?,?)
    ");
    $stmt->execute([$adminId, $action]);
}
logActivity($pdo, $user["id"], "Deleted user ID: ".$_GET["delete_user"]);

$logs = $pdo->query("
SELECT a.*, u.username
FROM activity_logs a
JOIN users u ON a.admin_id = u.id
ORDER BY a.created_at DESC
")->fetchAll();
