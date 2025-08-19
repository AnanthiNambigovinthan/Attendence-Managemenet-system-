<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$db = new mysqli('localhost', 'root', '', 'attendance_db');
$id = intval($_GET['id'] ?? 0);

// Step 1: Delete related records first
$db->query("DELETE FROM attendance WHERE user_id = $id");
$db->query("DELETE FROM employee_shifts WHERE user_id = $id");
$db->query("DELETE FROM scheduled_reports WHERE user_id = $id");

// Step 2: Delete the user
$stmt = $db->prepare("DELETE FROM users WHERE id = ?");
$stmt->bind_param("i", $id);
if ($stmt->execute()) {
    header("Location: manage_users.php?notification=" . urlencode("User deleted successfully"));
    exit();
} else {
    echo "Failed to delete user: " . $db->error;
}
?>
