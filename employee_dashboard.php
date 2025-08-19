<?php
session_start();
require_once 'db_connection.php'; // Assuming this file contains your DB connection

// Check if user is logged in as employee
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employee') {
    header('Location: login.php');
    exit();
}
date_default_timezone_set('Asia/Kolkata');
$user_id = $_SESSION['user_id'];

// Function to fetch user data
function getUserData($db, $user_id) {
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

// Function to fetch current shift
/* function getCurrentShift($db, $user_id) {
    $stmt = $db->prepare("SELECT st.*, es.effective_date 
                         FROM employee_shifts es
                         JOIN shift_types st ON es.shift_type_id = st.id
                         WHERE es.user_id = ? AND es.is_current = 1
                         LIMIT 1");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->num_rows > 0 ? $result->fetch_assoc() : null;
}

// Function to fetch attendance settings
function getAttendanceSettings($db, $shift_id) {
    $stmt = $db->prepare("SELECT * FROM attendance_settings WHERE shift_id = ?");
    $stmt->bind_param("i", $shift_id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->num_rows > 0 ? $result->fetch_assoc() : null;
}
 */
// Function to fetch today's attendance
function getTodayAttendance($db, $user_id) {
    $today = date('Y-m-d');
    $stmt = $db->prepare("SELECT * FROM attendance WHERE user_id = ? AND date = ?");
    $stmt->bind_param("is", $user_id, $today);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->num_rows > 0 ? $result->fetch_assoc() : null;
}

// Function to fetch attendance stats
function getAttendanceStats($db, $user_id) {
    $current_month = date('Y-m');
    $stats = ['present' => 0, 'absent' => 0, 'late' => 0];
    
    $stmt = $db->prepare("SELECT status, COUNT(*) as count 
                          FROM attendance 
                          WHERE user_id = ? AND date LIKE ?
                          GROUP BY status");
    $like_param = "$current_month%";
    $stmt->bind_param("is", $user_id, $like_param);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $stats[$row['status'] ]= $row['count'];
    }
    
    return $stats;
}

// Function to fetch leave settings
function getLeaveSettings($db) {
    $current_month = date('Y-m');
    $stmt = $db->prepare("SELECT * FROM global_leave_settings 
                          WHERE month_year = ? 
                          ORDER BY id DESC LIMIT 1");
    $stmt->bind_param("s", $current_month);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->num_rows > 0 ? $result->fetch_assoc() : ['total_leaves' => 0, 'total_permissions' => 0, 'total_sick_leaves' => 0];
}

// Function to fetch leave stats
function getLeaveStats($db, $user_id) {
    $stats = ['taken' => 0, 'remaining' => 0];
    
    // First get global settings to know total leaves
    $settings = getLeaveSettings($db);
    $stats['remaining'] = $settings['total_leaves'] ?? 0;
    
    // Then get taken leaves
    $stmt = $db->prepare("SELECT SUM(days) as days 
                          FROM leave_requests 
                          WHERE user_id = ? AND status = 'Approved' 
                          AND MONTH(start_date) = MONTH(CURDATE()) 
                          AND YEAR(start_date) = YEAR(CURDATE())");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $stats['taken'] = $row['days'] ?? 0;
        $stats['remaining'] = max(0, $stats['remaining'] - $stats['taken']);
    }
    
    return $stats;
}

// Function to fetch recent attendance
function getRecentAttendance($db, $user_id, $limit = 5) {
    $attendance = [];
    $stmt = $db->prepare("SELECT * FROM attendance 
                          WHERE user_id = ? 
                          ORDER BY date DESC 
                          LIMIT ?");
    $stmt->bind_param("ii", $user_id, $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $attendance[] = $row;
    }
    
    return $attendance;
}
$users = $db->query("SELECT id FROM users WHERE role = 'employee'")->fetch_all(MYSQLI_ASSOC);

$today = date('Y-m-d');


// Function to generate calendar data
function generateCalendarData($db, $user_id, $month = null, $year = null) {
    $month = $month ?? date('n');
    $year = $year ?? date('Y');
    $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
    $firstDay = date('N', strtotime("$year-$month-01"));
    $calendar = [];
    
    $dayCount = 1;
    for ($i = 0; $i < 6; $i++) {
        $week = [];
        for ($j = 1; $j <= 7; $j++) {
            if (($i === 0 && $j < $firstDay) || $dayCount > $daysInMonth) {
                $week[] = null;
            } else {
                $date = "$year-$month-" . str_pad($dayCount, 2, '0', STR_PAD_LEFT);
                
                // Get attendance status for this date
                $status = '';
                $stmt = $db->prepare("SELECT status FROM attendance WHERE user_id = ? AND date = ?");
                $stmt->bind_param("is", $user_id, $date);
                $stmt->execute();
                $result = $stmt->get_result();
                if ($result->num_rows > 0) {
                    $row = $result->fetch_assoc();
                    $status = $row['status'];
                }
                $stmt->close();
                
                $week[] = [
                    'day' => $dayCount,
                    'date' => $date,
                    'status' => $status,
                    'is_weekend' => ($j == 6 || $j == 7)
                ];
                $dayCount++;
            }
        }
        $calendar[] = $week;
    }
    
    return $calendar;
}

// Fetch all data
$user = getUserData($db, $user_id);
$current_shift = getCurrentShift($db, $user_id);
$attendance_settings = $current_shift ? getAttendanceSettings($db, $current_shift['id']) : null;
$today_attendance = getTodayAttendance($db, $user_id);
$attendance_stats = getAttendanceStats($db, $user_id);
$leave_settings = getLeaveSettings($db);
$leave_stats = getLeaveStats($db, $user_id);
$recent_attendance = getRecentAttendance($db, $user_id);
$calendar = generateCalendarData($db, $user_id);

// Determine today's status and button visibility
$show_present = false;
$show_late = false;
$status = "pending";
$current_time = time();

if ($current_shift && $attendance_settings) {
    $current_time = time();
    $today = date('Y-m-d');
    
    // Calculate present window with date context
    $present_start = strtotime($today . ' ' . $attendance_settings['present_start']);
    $present_end = strtotime($today . ' ' . $attendance_settings['present_end']);
    
 
    if ($present_end < $present_start) {
        
        if ($current_time >= $present_start) {
            $present_end = strtotime('+1 day', $present_end);
        }
    }
    
    // Calculate late window
    $late_start = strtotime($today . ' ' . $attendance_settings['late_start']);
    $late_end = strtotime($today . ' ' . $attendance_settings['late_end']);
    
    if ($late_end < $late_start) {
        if ($current_time >= $late_start) {
            $late_end = strtotime('+1 day', $late_end);
        }
    }
    if ($late_end && $current_time > $late_end) {
        $status = "absent";
        // Call the function to mark absent in database
        markAbsentAutomatically($db, $user_id);
    }
   
    
    $is_present_window = ($current_time >= $present_start) && ($current_time <= $present_end);
    $is_late_window = ($current_time >= $late_start) && ($current_time <= $late_end);
    
    if ($late_end && $current_time > $late_end) {
        $status = "absent";
        markAbsentAutomatically($db, $user_id);
        
        // Refresh today's attendance data
        $today_attendance = getTodayAttendance($db, $user_id);
    }
    
    $show_present = $is_present_window;
    $show_late = $is_late_window;
}
else {
    $status = "no_shift";
}

// Handle attendance marking
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_attendance'])) {
    $status = $_POST['status'] ?? 'present';
    $latitude = $_POST['latitude'] ?? null;
    $longitude = $_POST['longitude'] ?? null;
    $location_address = $_POST['location_address'] ?? null;
    $today = date('Y-m-d');
    
    // Check if attendance already marked
    $check_stmt = $db->prepare("SELECT id FROM attendance WHERE user_id = ? AND date = ?");
    $check_stmt->bind_param("is", $user_id, $today);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows === 0) {
        // Insert new attendance record
        $insert_stmt = $db->prepare("INSERT INTO attendance 
            (user_id, date, check_in, status, latitude, longitude, location_address) 
            VALUES (?, ?, NOW(), ?, ?, ?, ?)");
        $insert_stmt->bind_param("issdds", 
            $user_id, $today, $status, $latitude, $longitude, $location_address);
        
        if ($insert_stmt->execute()) {
            $_SESSION['success_message'] = "Attendance marked successfully!";
            header("Location: employee_dashboard.php");
            exit();
        } else {
            $_SESSION['error_message'] = "Error marking attendance: " . $db->error;
        }
        $insert_stmt->close();
    } else {
        $_SESSION['error_message'] = "Attendance already marked for today";
    }
    $check_stmt->close();
    
    header("Location: employee_dashboard.php");
    exit();
}

// Handle check-out
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['check_out'])) {
    $today = date('Y-m-d');
    
    $update_stmt = $db->prepare("UPDATE attendance 
                                SET check_out = NOW(), 
                                    working_hours = TIMESTAMPDIFF(MINUTE, check_in, NOW())/60.0
                                WHERE user_id = ? AND date = ? AND check_out IS NULL");
    $update_stmt->bind_param("is", $user_id, $today);
    
    if ($update_stmt->execute()) {
        $_SESSION['success_message'] = "Check-out recorded successfully!";
    } else {
        $_SESSION['error_message'] = "Error recording check-out: " . $db->error;
    }
    $update_stmt->close();
    
    header("Location: employee_dashboard.php");
    exit();
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
            * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        :root {
            --primary: #2c3e50;
            --secondary: #3498db;
            --accent: #27ae60;
            --warning: #f39c12;
            --danger: #e74c3c;
            --light-bg: #f8fafc;
            --card-bg: #ffffff;
            --text-dark: #333;
            --text-light: #7f8c8d;
            --border-radius: 10px;
            --shadow: 0 4px 15px rgba(0,0,0,0.05);
            --weekend: #e6f7ff;
            --present: #d4edda;
            --late: #fff3cd;
            --absent: #f8d7da;
            --holiday: #f0e6ff;
        }
        
        body {
            background-color: var(--light-bg);
            color: var(--text-dark);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            overflow-x: hidden;
        }
        
        /* Header styles */
        .header {
            background: var(--primary);
            color: white;
            padding: 0 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 100;
            height: 70px;
        }
        
        .header h2 {
            font-size: 1.5rem;
            font-weight: 600;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .user-info span {
            font-size: 1rem;
            font-weight: 500;
        }
        
        .logout-btn {
            background: var(--secondary);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: var(--border-radius);
            cursor: pointer;
            font-size: 14px;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 5px;
            font-weight: 500;
        }
        
        .logout-btn:hover {
            opacity: 0.9;
            transform: translateY(-2px);
        }
        
        .live-time {
            background: rgba(255, 255, 255, 0.1);
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.9rem;
        }
        
        /* Sidebar styles */
        .sidebar {
            width: 250px;
            background: var(--primary);
            padding-top: 70px;
            height: 100vh;
            position: fixed;
            overflow-y: auto;
            transition: all 0.3s;
        }
        
        .sidebar a {
            color: #ecf0f1;
            padding: 15px 25px;
            display: flex;
            align-items: center;
            text-decoration: none;
            transition: all 0.3s;
            font-size: 16px;
            border-left: 4px solid transparent;
            font-weight: 500;
        }
        
        .sidebar a i {
            margin-right: 12px;
            width: 20px;
            text-align: center;
            font-size: 18px;
        }
        
        .sidebar a:hover, 
        .sidebar a.active {
            background: rgba(52, 152, 219, 0.3);
            border-left: 4px solid white;
        }
        
        /* Main Content */
        .content {
            flex: 1;
            padding: 100px 25px 25px;
            margin-left: 250px;
            transition: all 0.3s;
            max-width: calc(100% - 250px);
        }
        
        .welcome-bar {
            background: var(--card-bg);
            border-radius: var(--border-radius);
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: var(--shadow);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: relative;
            overflow: hidden;
        }
        
        .welcome-bar::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 5px;
            height: 100%;
            background: var(--secondary);
        }
        
        .welcome-text h1 {
            font-size: 1.8rem;
            margin-bottom: 10px;
            color: var(--primary);
            font-weight: 600;
        }
        
        .welcome-text p {
            color: var(--text-light);
            font-size: 1rem;
            line-height: 1.5;
            margin-bottom: 5px;
        }
        
        .employee-id {
            background: rgba(52, 152, 219, 0.1);
            padding: 5px 10px;
            border-radius: 4px;
            display: inline-block;
            margin-top: 10px;
            font-weight: 500;
            color: var(--secondary);
        }
        
        .shift-info {
            text-align: right;
        }
        
        .shift-info h3 {
            font-size: 1.2rem;
            color: var(--primary);
            margin-bottom: 8px;
        }
        
        .shift-time {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--accent);
        }
        
        .shift-details {
            font-size: 0.9rem;
            color: var(--text-light);
            margin-top: 5px;
        }
        
        /* Stats grid */
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: var(--card-bg);
            padding: 20px;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            position: relative;
            overflow: hidden;
            transition: all 0.3s;
            display: flex;
            flex-direction: column;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.1);
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 5px;
            height: 100%;
        }
        
        .stat-card:nth-child(1)::before { background: var(--secondary); }
        .stat-card:nth-child(2)::before { background: var(--accent); }
        .stat-card:nth-child(3)::before { background: var(--warning); }
        
        .stat-card h3 {
            color: var(--text-light);
            font-size: 0.95rem;
            margin-bottom: 10px;
            font-weight: 500;
        }
        
        .stat-card .value {
            font-size: 2.2rem;
            font-weight: 700;
            margin: 5px 0;
            color: var(--primary);
        }
        
        .stat-card .change {
            font-size: 0.85rem;
            color: var(--accent);
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 5px;
            margin-top: 5px;
        }
        
        .leave-details {
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px dashed #eee;
            font-size: 0.85rem;
            color: var(--text-light);
        }
        
        /* Card styles */
        .card {
            background: var(--card-bg);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            margin-bottom: 25px;
            overflow: hidden;
        }
        
        .card-header {
            padding: 18px 22px;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .card-header h3 {
            font-size: 1.2rem;
            color: var(--primary);
            margin: 0;
            font-weight: 600;
        }
        
        .btn {
            background: var(--secondary);
            color: white;
            border: none;
            padding: 10px 18px;
            border-radius: var(--border-radius);
            cursor: pointer;
            font-size: 14px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            font-weight: 600;
        }
        
        .btn:hover {
            opacity: 0.9;
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }
        
        .btn-success {
            background: var(--accent);
        }
        
        .btn-warning {
            background: var(--warning);
        }
        
        .btn-danger {
            background: var(--danger);
        }
        
        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .card-body {
            padding: 25px;
        }
        
        .attendance-status {
            text-align: center;
            padding: 20px 0;
        }
        
        .status-icon {
            font-size: 48px;
            margin-bottom: 15px;
        }
        
        .status-icon.present {
            color: var(--accent);
        }
        
        .status-icon.late {
            color: var(--warning);
        }
        
        .status-icon.absent {
            color: var(--danger);
        }
        
        .status-text {
            font-size: 1.4rem;
            font-weight: 600;
            margin-bottom: 15px;
        }
        
        .status-time {
            font-size: 1.1rem;
            color: var(--text-light);
            margin-bottom: 20px;
        }
        
        .action-buttons {
            display: flex;
            justify-content: center;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        /* Calendar styles */
        .calendar-container {
            margin-top: 30px;
        }
        
        .calendar-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .calendar-nav {
            display: flex;
            gap: 10px;
        }
        
        .calendar-nav button {
            background: var(--secondary);
            color: white;
            border: none;
            width: 35px;
            height: 35px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .calendar-nav button:hover {
            opacity: 0.9;
        }
        
        .calendar-month {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--primary);
        }
        
        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 8px;
        }
        
        .calendar-day-header {
            text-align: center;
            padding: 10px;
            font-weight: 600;
            color: var(--text-light);
            background: #f8f9fa;
            border-radius: 5px;
        }
        
        .calendar-day {
            height: 80px;
            padding: 10px;
            border-radius: 8px;
            background: white;
            box-shadow: var(--shadow);
            position: relative;
            transition: all 0.3s;
            cursor: pointer;
        }
        
        .calendar-day:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .calendar-day.weekend {
            background: var(--weekend);
        }
        
        .calendar-day.present {
            background: var(--present);
        }
        
        .calendar-day.late {
            background: var(--late);
        }
        
        .calendar-day.absent {
            background: var(--absent);
        }
        
        .calendar-day.holiday {
            background: var(--holiday);
        }
        
        .calendar-day.today {
            border: 2px solid var(--secondary);
        }
        
        .day-number {
            font-weight: 600;
            font-size: 1.1rem;
            margin-bottom: 5px;
        }
        
        .day-status {
            font-size: 12px;
            padding: 2px 5px;
            border-radius: 3px;
            display: inline-block;
            background: rgba(0,0,0,0.1);
        }
        
        .mark-btn {
            position: absolute;
            bottom: 5px;
            right: 5px;
            background: var(--secondary);
            color: white;
            border: none;
            border-radius: 3px;
            padding: 3px 6px;
            font-size: 10px;
            cursor: pointer;
        }
        
        /* Table styles */
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9rem;
        }
        
        th, td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        
        th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: var(--primary);
        }
        
        tr:hover {
            background-color: #f9f9f9;
        }
        
        .status-badge {
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
            display: inline-block;
        }
        
        .present {
            background-color: #d1fae5;
            color: #065f46;
        }
        
        .absent {
            background-color: #fee2e2;
            color: #b91c1c;
        }
        
        .late {
            background-color: #fef3c7;
            color: #d97706;
        }
        
        .no-data {
            text-align: center;
            padding: 30px;
            color: var(--text-light);
        }
        
        .no-data i {
            font-size: 48px;
            margin-bottom: 15px;
            color: #e0e0e0;
        }
        
        /* Modal styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        
        .modal-content {
            background: white;
            width: 450px;
            border-radius: var(--border-radius);
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        
        .modal-header {
            background: var(--primary);
            color: white;
            padding: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-title {
            font-size: 20px;
            font-weight: 600;
        }
        
        .close-modal {
            background: none;
            border: none;
            color: white;
            font-size: 24px;
            cursor: pointer;
        }
        
        .modal-body {
            padding: 25px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
        }
        
        .form-control {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: var(--border-radius);
            font-size: 16px;
            background: #f9f9f9;
        }
        
        .form-row {
            display: flex;
            gap: 15px;
        }
        
        .form-row .form-group {
            flex: 1;
        }
        
        .modal-footer {
            padding: 15px 25px;
            background: #f8f9fa;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        /* Add to your existing CSS */
.status-icon.absent {
    color: #e74c3c; /* Red color for absent */
}

.btn-danger {
    background-color: #e74c3c;
    border-color: #e74c3c;
}

.btn-danger:hover {
    background-color: #c0392b;
    border-color: #c0392b;
}

.status-text {
    font-size: 1.4rem;
    font-weight: 600;
    margin-bottom: 15px;
}

.status-time {
    font-size: 1.1rem;
    color: #7f8c8d;
    margin-bottom: 20px;
}
        /* Responsive styles */
        @media (max-width: 992px) {
            .sidebar {
                width: 70px;
            }
            
            .sidebar a span {
                display: none;
            }
            
            .sidebar a i {
                margin-right: 0;
                font-size: 20px;
            }
            
            .content {
                margin-left: 70px;
                max-width: calc(100% - 70px);
            }
        }
            .location-link {
            color: #3498db;
            cursor: pointer;
            text-decoration: underline;
        }
        .location-popup {
            display: none;
            position: absolute;
            background: white;
            border: 1px solid #ddd;
            padding: 10px;
            border-radius: 5px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            z-index: 100;
        }
        
        @media (max-width: 768px) {
            .welcome-bar {
                flex-direction: column;
                align-items: flex-start;
                gap: 20px;
            }
            
            .shift-info {
                text-align: left;
                width: 100%;
            }
            
            .content {
                padding: 100px 15px 20px;
            }
            
            .card-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
            }
            
            .stats {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                flex-direction: column;
                align-items: center;
            }
        }
        
        .menu-toggle {
            display: none;
            background: none;
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
        }
        #live-time {
    min-width: 120px;
    display: inline-block;
}
        
        @media (max-width: 576px) {
            .menu-toggle {
                display: block;
            }
            
            .sidebar {
                transform: translateX(-100%);
                z-index: 99;
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .content {
                margin-left: 0;
                max-width: 100%;
                padding-left: 15px;
                padding-right: 15px;
            }
            
            .user-info span {
                display: none;
            }
            
            .header h2 {
                font-size: 1.2rem;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <button class="menu-toggle">
            <i class="fas fa-bars"></i>
        </button>
        <h2>Employee Dashboard</h2>
        <div class="user-info">
            <div class="live-time" id="live-time">
                <i class="fas fa-clock"></i> <span id="current-time"><?= date('h:i:s A') ?></span>
            </div>
            <span><?= htmlspecialchars($user['fullname'] ?? 'Employee') ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">
                <i class="fas fa-sign-out-alt"></i> Logout
            </button>
        </div>
    </div>
    
    <!-- Sidebar -->
    <div class="sidebar">
        <a href="#" class="active">
            <i class="fas fa-home"></i>
            <span>Dashboard</span>
        </a>
        <a href="attendance_history.php">
            <i class="fas fa-history"></i>
            <span>Attendance History</span>
        </a>
        <a href="leave_request.php">
            <i class="fas fa-envelope"></i>
            <span>Request/Permission</span>
        </a>
        <a href="leave_status.php">
            <i class="fas fa-clipboard-check"></i>
            <span>Leave Status</span>
        </a>
        <a href="profile_settings.php">
            <i class="fas fa-user-cog"></i>
            <span>Profile Settings</span>
        </a>
    </div>
    
    <!-- Main Content -->
    <div class="content">
        <!-- Display messages -->
        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert alert-success">
                <?= $_SESSION['success_message']; ?>
                <?php unset($_SESSION['success_message']); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error_message'])): ?>
            <div class="alert alert-danger">
                <?= $_SESSION['error_message']; ?>
                <?php unset($_SESSION['error_message']); ?>
            </div>
        <?php endif; ?>
        
        <!-- Welcome Bar -->
        <div class="welcome-bar">
            <div class="welcome-text">
                <h1>Welcome, <?= htmlspecialchars($user['fullname'] ?? 'Employee') ?>!</h1>
                <p>We're glad to have you here. Have a productive day!</p>
                <div class="employee-id">Employee ID: <?= htmlspecialchars($user['id']) ?></div>
            </div>
            <div class="shift-info">
                <h3>Current Shift</h3>
                <?php if ($current_shift): ?>
                    <div class="shift-name"><?= htmlspecialchars($current_shift['name']) ?></div>
                    <div class="shift-time">
                        <?= date('h:i A', strtotime($current_shift['start_time'])) ?> - 
                        <?= date('h:i A', strtotime($current_shift['end_time'])) ?>
                    </div>
                    <?php if ($attendance_settings): ?>
                    <div class="shift-details">
                        Present Window: <?= date('h:i A', strtotime($attendance_settings['present_start'])) ?> - 
                        <?= date('h:i A', strtotime($attendance_settings['present_end'])) ?>
                        <br>
                        Late Window: <?= date('h:i A', strtotime($attendance_settings['late_start'])) ?> - 
                        <?= date('h:i A', strtotime($attendance_settings['late_end'])) ?>
                    </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="shift-name">No shift assigned</div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Stats Cards -->
        <div class="stats">
            <div class="stat-card">
                <h3>Attendance This Month</h3>
                <div class="value"><?= $attendance_stats['present'] ?></div>
                <div class="change">
                    <i class="fas fa-calendar-check"></i> Present days
                </div>
            </div>
            
            <div class="stat-card">
                <h3>Remaining Leave</h3>
                <div class="value"><?= $leave_stats['remaining'] ?></div>
                <div class="change">
                    <i class="fas fa-umbrella-beach"></i> Days available
                </div>
                <div class="leave-details">
                    <i class="fas fa-cog"></i> Global Policy: 
                    <?= $leave_settings['total_leaves'] ?? 0 ?> days/month
                </div>
            </div>
            
            <div class="stat-card">
                <h3>Leave Taken</h3>
                <div class="value"><?= $leave_stats['taken'] ?></div>
                <div class="change">
                    <i class="fas fa-calendar-minus"></i> Days this month
                </div>
            </div>
        </div>
        
        <!-- Today's Status Card -->
        <div class="card">
            <div class="card-header">
                <h3>Today's Attendance Status</h3>
                <div><?= date('F j, Y') ?></div>
            </div>
            <div class="card-body">
              <div class="attendance-status">
    <?php if ($today_attendance): ?>
        <?php if ($today_attendance['status'] === 'absent'): ?>
            <!-- Absent Status Display -->
            <div class="status-icon absent">
                <i class="fas fa-times-circle"></i>
            </div>
            <div class="status-text">Absent Recorded</div>
            <div class="status-time">
                Status: Absent
            </div>
            <div class="action-buttons">
                <button class="btn btn-danger" disabled>
                    <i class="fas fa-times"></i> Absent
                </button>
            </div>
        <?php else: ?>
            <!-- Present/Late Status Display -->
            <div class="status-icon present">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="status-text">Attendance Recorded</div>
            <div class="status-time">
                Status: <?= ucfirst($today_attendance['status']) ?><br>
                Check-in: <?= $today_attendance['check_in'] ? date('h:i A', strtotime($today_attendance['check_in'])) : '--:--' ?><br>
                <?php if ($today_attendance['check_out']): ?>
                    Check-out: <?= date('h:i A', strtotime($today_attendance['check_out'])) ?>
                <?php else: ?>
                    Check-out: Not recorded yet
                <?php endif; ?>
            </div>
            <div class="action-buttons">
                <button class="btn btn-success" disabled>
                    <i class="fas fa-check"></i> <?= ucfirst($today_attendance['status']) ?> Recorded
                </button>
                <?php if (!$today_attendance['check_out']): ?>
                    <form method="POST" style="display: inline;">
                        <button type="submit" name="check_out" class="btn btn-danger">
                            <i class="fas fa-sign-out-alt"></i> Check Out
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <!-- Pending Attendance Display -->
        <?php if ($status === "absent"): ?>
            <div class="status-icon absent">
                <i class="fas fa-times-circle"></i>
            </div>
            <div class="status-text">Marked as Absent</div>
            <div class="status-time">
                You didn't check in today
            </div>
            <div class="action-buttons">
                <button class="btn btn-danger" disabled>
                    <i class="fas fa-times"></i> Absent
                </button>
            </div>
        <?php else: ?>
            <div class="status-icon">
                <i class="fas fa-clock"></i>
            </div>
            <div class="status-text">Pending Attendance</div>
            <div class="status-time">
                <?php if ($current_shift && $attendance_settings): ?>
                    <?php if ($show_present): ?>
                        Present window active
                    <?php elseif ($show_late): ?>
                        Late window active
                    <?php else: ?>
                        Shift starts at <?= date('h:i A', strtotime($current_shift['start_time'])) ?>
                    <?php endif; ?>
                <?php else: ?>
                    No shift information
                <?php endif; ?>
            </div>
            <div class="action-buttons">
                <?php if ($show_present): ?>
                    <button class="btn btn-success" id="check-in-btn">
                        <i class="fas fa-sign-in-alt"></i> Mark Present
                    </button>
                <?php endif; ?>
                <?php if ($show_late): ?>
                    <button class="btn btn-warning" id="late-btn">
                        <i class="fas fa-running"></i> Mark Late
                    </button>
                <?php endif; ?>
                <?php if (!$show_present && !$show_late): ?>
                    <button class="btn" disabled>
                        <i class="fas fa-clock"></i> Shift not started
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
            </div>
        </div>
        
        <!-- Attendance Calendar -->
        <div class="card">
            <div class="card-header">
                <h3>Attendance Calendar - <?= date('F Y') ?></h3>
            </div>
            <div class="card-body">
                <div class="calendar-container">
                    <div class="calendar-header">
                        <div class="calendar-month"><?= date('F Y') ?></div>
                        <div class="calendar-nav">
                            <button id="prev-month"><i class="fas fa-chevron-left"></i></button>
                            <button id="next-month"><i class="fas fa-chevron-right"></i></button>
                        </div>
                    </div>
                    
                    <div class="calendar-grid">
                        <div class="calendar-day-header">Mon</div>
                        <div class="calendar-day-header">Tue</div>
                        <div class="calendar-day-header">Wed</div>
                        <div class="calendar-day-header">Thu</div>
                        <div class="calendar-day-header">Fri</div>
                        <div class="calendar-day-header">Sat</div>
                        <div class="calendar-day-header">Sun</div>
                        
                        <?php foreach ($calendar as $week): ?>
                            <?php foreach ($week as $day): ?>
                                <?php if ($day === null): ?>
                                    <div class="calendar-day"></div>
                                <?php else: 
                                    $is_today = ($day['date'] === date('Y-m-d'));
                                    $classes = [];
                                    if ($day['is_weekend']) $classes[] = 'weekend';
                                    if ($day['status'] === 'present') $classes[] = 'present';
                                    if ($day['status'] === 'late') $classes[] = 'late';
                                    if ($day['status'] === 'absent') $classes[] = 'absent';
                                    if ($is_today) $classes[] = 'today';
                                ?>
                                <div class="calendar-day <?= implode(' ', $classes) ?>">
                                    <div class="day-number"><?= $day['day'] ?></div>
                                    <?php if ($day['status']): ?>
                                        <div class="day-status"><?= ucfirst($day['status']) ?></div>
                                    <?php endif; ?>
                                    <?php if ($is_today && !$today_attendance && $status === "pending"): ?>
                                        <?php if ($show_present || $show_late): ?>
                                            <button class="mark-btn">Mark</button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <div class="calendar-legend" style="margin-top: 20px; display: flex; gap: 15px; justify-content: center;">
                    <div style="display: flex; align-items: center; gap: 5px;">
                        <div style="width: 15px; height: 15px; background: var(--weekend); border-radius: 3px;"></div>
                        <span>Weekend</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 5px;">
                        <div style="width: 15px; height: 15px; background: var(--present); border-radius: 3px;"></div>
                        <span>Present</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 5px;">
                        <div style="width: 15px; height: 15px; background: var(--late); border-radius: 3px;"></div>
                        <span>Late</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 5px;">
                        <div style="width: 15px; height: 15px; background: var(--absent); border-radius: 3px;"></div>
                        <span>Absent</span>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Recent Attendance -->
        <div class="card">
            <div class="card-header">
                <h3>Recent Attendance</h3>
                <a href="attendance_history.php" class="btn">
                    <i class="fas fa-history"></i> View All
                </a>
            </div>
            <div class="card-body">
                <?php if (count($recent_attendance) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Check In</th>
                                <th>Check Out</th>
                                <th>Status</th>
                                <th>Working Hours</th>
                                <th>Location</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_attendance as $record): ?>
                                <tr>
                                    <td><?= date('M j, Y', strtotime($record['date'])) ?></td>
                                    <td><?= $record['check_in'] ? date('h:i A', strtotime($record['check_in'])) : '--:--' ?></td>
                                    <td><?= $record['check_out'] ? date('h:i A', strtotime($record['check_out'])) : '--:--' ?></td>
                                    <td>
                                        <span class="status-badge <?= $record['status'] ?>">
                                            <?= ucfirst($record['status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php
                                        if ($record['check_in'] && $record['check_out']) {
                                            $start = new DateTime($record['check_in']);
                                            $end = new DateTime($record['check_out']);
                                            $diff = $start->diff($end);
                                            echo $diff->format('%H:%I');
                                        } else {
                                            echo '--:--';
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <?php if ($record['latitude'] && $record['longitude']): ?>
                                            <span class="location-link" 
                                                  onclick="showLocation(<?= $record['latitude'] ?>, <?= $record['longitude'] ?>, '<?= htmlspecialchars($record['location_address'] ?? '') ?>')">
                                                View Location
                                            </span>
                                        <?php else: ?>
                                            N/A
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="no-data">
                        <i class="fas fa-clipboard-list"></i>
                        <h3>No Attendance Records</h3>
                        <p>No attendance data available</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Attendance Modal -->
    <div class="modal" id="attendanceModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Mark Attendance</h3>
                <button class="close-modal">&times;</button>
            </div>
            <form method="POST" id="attendanceForm">
                <div class="modal-body">
                    <input type="hidden" name="status" id="attendanceStatus" value="present">
                    <input type="hidden" name="latitude" id="latitude">
                    <input type="hidden" name="longitude" id="longitude">
                    <input type="hidden" name="location_address" id="location_address">
                    
                    <div class="form-group">
                        <label for="employeeId">Employee ID</label>
                        <input type="text" class="form-control" id="employeeId" 
                               value="<?= $user_id ?>" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label for="employeeName">Employee Name</label>
                        <input type="text" class="form-control" id="employeeName" 
                               value="<?= htmlspecialchars($user['fullname'] ?? 'Employee') ?>" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label for="attendanceDate">Date</label>
                        <input type="text" class="form-control" id="attendanceDate" 
                               value="<?= date('F j, Y') ?>" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label for="currentTime">Current Time</label>
                        <input type="text" class="form-control" id="currentTimeModal" 
                               value="<?= date('h:i:s A') ?>" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label>Location</label>
                        <div id="locationDisplay">Fetching location...</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary close-modal">Cancel</button>
                    <button type="submit" name="mark_attendance" class="btn btn-success">Confirm</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Location Popup (hidden by default) -->
    <div id="locationPopup" class="location-popup" style="display: none;"></div>
    
    <script>
    // Update live time
    function updateTime() {
        const now = new Date();
        const timeString = now.toLocaleTimeString('en-US', {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit'
        });
        document.getElementById('current-time').textContent = timeString;
        
        // Update modal time if modal is open
        const modal = document.getElementById('attendanceModal');
        if (modal && modal.style.display === 'flex') {
            document.getElementById('currentTimeModal').value = timeString;
        }
        
        // Update status dynamically when shift ends
        <?php if ($current_shift && $attendance_settings && !$today_attendance && $status === "pending"): ?>
            const lateEndTime = new Date();
            lateEndTime.setHours(<?= date('H', strtotime($attendance_settings['late_end'])) ?>, <?= date('i', strtotime($attendance_settings['late_end'])) ?>, 0);
            
            if (now > lateEndTime) {
                const statusElement = document.querySelector('.attendance-status');
                if (statusElement && !statusElement.querySelector('.absent')) {
                    statusElement.innerHTML = `
                        <div class="status-icon absent">
                            <i class="fas fa-times-circle"></i>
                        </div>
                        <div class="status-text">Marked as Absent</div>
                        <div class="status-time">
                            You didn't check in today
                        </div>
                        <div class="action-buttons">
                            <button class="btn btn-danger" disabled>
                                <i class="fas fa-times"></i> Absent
                            </button>
                        </div>
                    `;
                }
            }
        <?php endif; ?>
    }

    // Initialize time update
    updateTime();
    setInterval(updateTime, 1000);
    
    // Mobile menu toggle
    const menuToggle = document.querySelector('.menu-toggle');
    const sidebar = document.querySelector('.sidebar');
    
    if (menuToggle && sidebar) {
        menuToggle.addEventListener('click', () => {
            sidebar.classList.toggle('active');
        });
    }
    
    // Modal functions
    function openAttendanceModal(type) {
        document.getElementById('attendanceStatus').value = type;
        document.getElementById('attendanceModal').style.display = 'flex';
        getLocation();
    }
    
    function closeModal() {
        document.getElementById('attendanceModal').style.display = 'none';
    }
    
    // Close modal buttons
    document.querySelectorAll('.close-modal').forEach(button => {
        button.addEventListener('click', closeModal);
    });
    
    // Close modal when clicking outside
    window.addEventListener('click', function(e) {
        if (e.target === document.getElementById('attendanceModal')) {
            closeModal();
        }
    });
    
    // Button handlers
    document.getElementById('check-in-btn')?.addEventListener('click', () => openAttendanceModal('present'));
    document.getElementById('late-btn')?.addEventListener('click', () => openAttendanceModal('late'));
    document.querySelector('.mark-btn')?.addEventListener('click', function() {
        <?php if ($show_present): ?>
            openAttendanceModal('present');
        <?php elseif ($show_late): ?>
            openAttendanceModal('late');
        <?php endif; ?>
    });
    
    // Get location for attendance
    function getLocation() {
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(
                position => {
                    const lat = position.coords.latitude;
                    const lon = position.coords.longitude;
                    
                    // Update hidden fields
                    document.getElementById("latitude").value = lat;
                    document.getElementById("longitude").value = lon;
                    
                    // Get address from coordinates
                    fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lon}`)
                        .then(response => response.json())
                        .then(data => {
                            const address = data.display_name || 'Location not available';
                            document.getElementById("location_address").value = address;
                            document.getElementById("locationDisplay").textContent = address;
                        })
                        .catch(error => {
                            console.error('Error getting address:', error);
                            document.getElementById("locationDisplay").textContent = 
                                `Location: ${lat.toFixed(6)}, ${lon.toFixed(6)}`;
                            document.getElementById("location_address").value = 
                                `Coordinates: ${lat}, ${lon}`;
                        });
                },
                error => {
                    console.error('Error getting location:', error);
                    document.getElementById("locationDisplay").textContent = 
                        "Location access denied or not available";
                }
            );
        } else {
            document.getElementById("locationDisplay").textContent = 
                "Geolocation not supported by this browser";
        }
    }
    
    // Show location on map
    function showLocation(lat, lon, address) {
        const popup = document.getElementById('locationPopup');
        popup.innerHTML = `
            <strong>Location Details:</strong><br>
            ${address || 'No address available'}<br>
            <small>Lat: ${lat}, Lon: ${lon}</small><br>
            <a href="https://www.openstreetmap.org/?mlat=${lat}&mlon=${lon}" 
               target="_blank" style="color: #3498db; text-decoration: underline;">
                View on Map
            </a>
        `;
        
        // Position near the link
        const link = event.target;
        const rect = link.getBoundingClientRect();
        popup.style.top = `${rect.bottom + window.scrollY}px`;
        popup.style.left = `${rect.left + window.scrollX}px`;
        popup.style.display = 'block';
        
        // Close popup when clicking anywhere
        setTimeout(() => {
            document.addEventListener('click', function closePopup() {
                popup.style.display = 'none';
                document.removeEventListener('click', closePopup);
            });
        }, 100);
    }
    
    // Calendar navigation
    document.getElementById('prev-month')?.addEventListener('click', () => {
        // Implement month navigation if needed
        console.log('Previous month clicked');
    });
    
    document.getElementById('next-month')?.addEventListener('click', () => {
        // Implement month navigation if needed
        console.log('Next month clicked');
    });
</script>
</body>
</html>