<?php
require_once 'init.php';

$shift_id = (int)($_GET['shift_id'] ?? 0);
$start_date = $_GET['start'] ?? '';
$end_date = $_GET['end'] ?? '';

$employees = [];
if ($shift_id && $start_date && $end_date) {
    $stmt = $db->prepare("SELECT u.id, u.username, u.email 
                         FROM users u
                         WHERE u.role='employee' 
                         AND NOT EXISTS (
                             SELECT 1 FROM employee_shifts es
                             WHERE es.user_id = u.id
                             AND es.shift_type_id = ?
                             AND es.start_date <= ? 
                             AND es.end_date >= ?
                         )
                         ORDER BY u.username");
    $stmt->bind_param("iss", $shift_id, $end_date, $start_date);
    $stmt->execute();
    $employees = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

header('Content-Type: application/json');
echo json_encode($employees);