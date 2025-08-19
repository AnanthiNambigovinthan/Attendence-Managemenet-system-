<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

$db = new mysqli('localhost', 'root', '', 'attendance_db');

$year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;

// Same query as monthly_summary.php
$query = "SELECT 
            MONTH(date) as month,
            COUNT(DISTINCT date) as working_days,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_days,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent_days,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late_days
          FROM attendance
          WHERE YEAR(date) = ?";
$params = [$year];

if ($user_id > 0) {
    $query .= " AND user_id = ?";
    $params[] = $user_id;
}

$query .= " GROUP BY MONTH(date) ORDER BY month";

$stmt = $db->prepare($query);
if (count($params) === 1) {
    $stmt->bind_param("i", ...$params);
} else {
    $stmt->bind_param("ii", ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="monthly_summary_' . $year . ($user_id ? '_user_' . $user_id : '') . '.csv"');

$output = fopen('php://output', 'w');

// Write CSV headers
fputcsv($output, ['Month', 'Working Days', 'Present Days', 'Absent Days', 'Late Days', 'Attendance %']);

// Write data
while ($row = $result->fetch_assoc()) {
    $month_name = date('F', mktime(0, 0, 0, $row['month'], 1));
    $attendance_rate = $row['working_days'] > 0 ? 
        round(($row['present_days'] / $row['working_days']) * 100, 2) : 0;
    
    fputcsv($output, [
        $month_name,
        $row['working_days'],
        $row['present_days'],
        $row['absent_days'],
        $row['late_days'],
        $attendance_rate . '%'
    ]);
}

fclose($output);
exit();
?>