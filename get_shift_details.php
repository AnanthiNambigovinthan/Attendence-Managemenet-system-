<?php
session_start();

// Security check - only admins can access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('HTTP/1.1 403 Forbidden');
    exit();
}

$db = new mysqli('localhost', 'root', '', 'attendance_db');

if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $shift_id = intval($_GET['id']);
    
    $stmt = $db->prepare("SELECT id, name, start_time, end_time FROM shift_types WHERE id = ?");
    $stmt->bind_param("i", $shift_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $shift = $result->fetch_assoc();
        header('Content-Type: application/json');
        echo json_encode($shift);
        exit();
    }
}

// Return empty response if no shift found
header('Content-Type: application/json');
echo json_encode(null);
?>