<?php
session_start();
date_default_timezone_set('Asia/Kolkata');

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'attendance_db');

// Create connection
$db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($db->connect_error) {
    die("Connection failed: " . $db->connect_error);
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

$user_id = $_SESSION['user_id'];
$status = isset($_POST['status']) ? $_POST['status'] : '';
$check_in = date('Y-m-d H:i:s');
$date = date('Y-m-d');
$location = isset($_POST['location']) ? $_POST['location'] : '';

if (empty($status)) {
    echo json_encode(['success' => false, 'error' => 'Status not provided']);
    exit();
}

// Check if attendance already recorded for today
$check_query = "SELECT id FROM attendance WHERE user_id = ? AND date = ?";
$stmt = $db->prepare($check_query);
$stmt->bind_param('is', $user_id, $date);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    echo json_encode(['success' => false, 'error' => 'Attendance already recorded for today']);
    exit();
}

// Insert new attendance record
$insert_query = "INSERT INTO attendance (user_id, date, check_in, status, location) 
                 VALUES (?, ?, ?, ?, ?)";
$stmt = $db->prepare($insert_query);
$stmt->bind_param('issss', $user_id, $date, $check_in, $status, $location);

if ($stmt->execute()) {
    $record_id = $stmt->insert_id;
    // Fetch the newly created record for response
    $select_query = "SELECT * FROM attendance WHERE id = ?";
    $stmt2 = $db->prepare($select_query);
    $stmt2->bind_param('i', $record_id);
    $stmt2->execute();
    $new_record = $stmt2->get_result()->fetch_assoc();
    
    echo json_encode([
        'success' => true,
        'record' => $new_record
    ]);
} else {
    echo json_encode(['success' => false, 'error' => $db->error]);
}

$db->close();
?>