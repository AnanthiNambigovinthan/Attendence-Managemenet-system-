<?php
// attendance_functions.php
function getCurrentShift($db, $user_id) {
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

function getAttendanceSettings($db, $shift_id) {
    $stmt = $db->prepare("SELECT * FROM attendance_settings WHERE shift_id = ?");
    $stmt->bind_param("i", $shift_id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->num_rows > 0 ? $result->fetch_assoc() : null;
}

function markAbsentAutomatically($db, $user_id) {
    $today = date('Y-m-d');
    $check_stmt = $db->prepare("SELECT id FROM attendance WHERE user_id = ? AND date = ?");
    $check_stmt->bind_param("is", $user_id, $today);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    
    if ($result->num_rows === 0) {
        $insert_stmt = $db->prepare("INSERT INTO attendance 
            (user_id, date, status) 
            VALUES (?, ?, 'absent')");
        $insert_stmt->bind_param("is", $user_id, $today);
        $insert_stmt->execute();
        $insert_stmt->close();
    }
    $check_stmt->close();
}
?>