<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    echo "Unauthorized.";
    exit;
}

$user_id = $_SESSION['user_id'];
$status = $_POST['status'] ?? 'present';
$date = date('Y-m-d');
$time = date('H:i:s');

$lat = $_POST['latitude'] ?? null;
$lon = $_POST['longitude'] ?? null;
$address = $_POST['location_address'] ?? '';

$conn = new mysqli('localhost', 'root', '', 'attendance_db');
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$check = $conn->prepare("SELECT id FROM attendance WHERE user_id = ? AND date = ?");
$check->bind_param("is", $user_id, $date);
$check->execute();
$check->store_result();

if ($check->num_rows > 0) {
    echo "You have already marked attendance today.";
} else {
    $stmt = $conn->prepare("INSERT INTO attendance (user_id, date, time, status, latitude, longitude, location_address) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("isssdds", $user_id, $date, $time, $status, $lat, $lon, $address);
    if ($stmt->execute()) {
        echo "Attendance marked successfully.";
    } else {
        echo "Failed to mark attendance. Please try again.";
    }
    $stmt->close();
}
$check->close();
$conn->close();
?>
