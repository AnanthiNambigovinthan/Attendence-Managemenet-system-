<?php
session_start();

// Security check - only admins can access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

$db = new mysqli('localhost', 'root', '', 'attendance_db');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $shift_id = intval($_POST['shift_id']);
    $present_start = $_POST['present_start'];
    $present_end = $_POST['present_end'];
    $late_start = $_POST['late_start'];
    $late_end = $_POST['late_end'];
    
    // Check if settings already exist for this shift
    $stmt = $db->prepare("SELECT id FROM attendance_settings WHERE shift_id = ?");
    $stmt->bind_param("i", $shift_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        // Update existing settings
        $row = $result->fetch_assoc();
        $update = $db->prepare("UPDATE attendance_settings SET 
                                present_start = ?, present_end = ?, 
                                late_start = ?, late_end = ? 
                                WHERE id = ?");
        $update->bind_param("ssssi", $present_start, $present_end, $late_start, $late_end, $row['id']);
        $update->execute();
    } else {
        // Insert new settings
        $insert = $db->prepare("INSERT INTO attendance_settings 
                                (shift_id, present_start, present_end, late_start, late_end) 
                                VALUES (?, ?, ?, ?, ?)");
        $insert->bind_param("issss", $shift_id, $present_start, $present_end, $late_start, $late_end);
        $insert->execute();
    }
    
    header('Location: attendance_report.php?success=1');
    exit();
}
?>