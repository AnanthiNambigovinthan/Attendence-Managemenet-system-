<?php
session_start();

// Security check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

$db = new mysqli('localhost', 'root', '', 'attendance_db');

// Get filters from URL
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$user_id = $_GET['user_id'] ?? 0;

// Build query (same as report page)
$query = "SELECT a.date, u.username, a.status, a.check_in, a.check_out
          FROM attendance a
          JOIN users u ON a.user_id = u.id
          WHERE a.date BETWEEN ? AND ?";
$params = [$date_from, $date_to];

if ($user_id > 0) {
    $query .= " AND a.user_id = ?";
    $params[] = $user_id;
}

$query .= " ORDER BY a.date DESC, u.username";

$stmt = $db->prepare($query);

if (count($params) === 2) {
    $stmt->bind_param("ss", ...$params);
} else {
    $stmt->bind_param("ssi", ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

// Set headers for download
header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="attendance_report_' . date('Ymd') . '.csv"');

// Create output stream
$output = fopen('php://output', 'w');

// Write CSV headers
fputcsv($output, ['Date', 'Employee', 'Status', 'Check In', 'Check Out', 'Hours Worked']);

// Write data
while ($row = $result->fetch_assoc()) {
    $hours_worked = 'N/A';
    if ($row['check_in'] && $row['check_out']) {
        $start = new DateTime($row['check_in']);
        $end = new DateTime($row['check_out']);
        $diff = $start->diff($end);
        $hours_worked = $diff->format('%h hours %i minutes');
    }
    
    fputcsv($output, [
        $row['date'],
        $row['username'],
        ucfirst($row['status']),
        $row['check_in'] ?: 'N/A',
        $row['check_out'] ?: 'N/A',
        $hours_worked
    ]);
}

fclose($output);
exit();
?>