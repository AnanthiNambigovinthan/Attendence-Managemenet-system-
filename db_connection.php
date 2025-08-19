<?php
// Database connection only - no session handling
$db = new mysqli('localhost', 'root', '', 'attendance_db');

if ($db->connect_error) {
    die("Connection failed: " . $db->connect_error);
}

// Set charset to utf8mb4 for full Unicode support
$db->set_charset("utf8mb4");

// Include required functions
require_once('attendance_functions.php');

// Check if location columns exist, create them if not
$check_columns = $db->query("SHOW COLUMNS FROM attendance LIKE 'latitude'");
if ($check_columns->num_rows == 0) {
    $db->query("ALTER TABLE attendance 
                ADD latitude DECIMAL(10, 8) DEFAULT NULL,
                ADD longitude DECIMAL(11, 8) DEFAULT NULL,
                ADD location_address VARCHAR(255) DEFAULT NULL");
}

// Auto-mark absent for current user if needed
function checkAndMarkAbsent($db, $user_id) {
    if ($_SESSION['role'] !== 'employee') return;
    
    date_default_timezone_set('Asia/Kolkata');
    $today = date('Y-m-d');
    
    // Check if attendance already exists
    $check_stmt = $db->prepare("SELECT id FROM attendance WHERE user_id = ? AND date = ?");
    $check_stmt->bind_param("is", $user_id, $today);
    $check_stmt->execute();
    
    if ($check_stmt->get_result()->num_rows === 0) {
        // Get current shift details
        $shift = getCurrentShift($db, $user_id);
        if ($shift) {
            $settings = getAttendanceSettings($db, $shift['id']);
            if ($settings) {
                $late_end = strtotime($today . ' ' . $settings['late_end']);
                if (time() > $late_end) {
                    markAbsentAutomatically($db, $user_id);
                }
            }
        }
    }
    $check_stmt->close();
}

// Call this function after successful authentication
if (isset($_SESSION['user_id'])) {
    checkAndMarkAbsent($db, $_SESSION['user_id']);
}
?>