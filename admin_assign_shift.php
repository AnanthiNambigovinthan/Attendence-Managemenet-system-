<?php
require 'db.php';
session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = $_POST['user_id'];
    $shift_id = $_POST['shift_type_id'];
    $effective_date = $_POST['effective_date'];

    
    $conn->query("UPDATE employee_shifts SET is_current = 0 WHERE user_id = $user_id");

    $stmt = $conn->prepare("INSERT INTO employee_shifts (user_id, shift_type_id, effective_date, is_current) VALUES (?, ?, ?, 1)");
    $stmt->bind_param("iis", $user_id, $shift_id, $effective_date);
    $stmt->execute();
}

$employees = $conn->query("SELECT id, fullname FROM users WHERE role = 'employee'");
$shifts = $conn->query("SELECT * FROM shift_types WHERE is_active = 1");
?>

<!DOCTYPE html>
<html>
<head><title>Assign Shift</title></head>
<body>
<h2>Assign Shift to Employee</h2>
<form method="POST">
    <label>Employee:</label>
    <select name="user_id" required>
        <option value="">-- Select Employee --</option>
        <?php while ($e = $employees->fetch_assoc()): ?>
            <option value="<?= $e['id'] ?>"><?= $e['fullname'] ?></option>
        <?php endwhile; ?>
    </select>

    <label>Shift:</label>
    <select name="shift_type_id" required>
        <option value="">-- Select Shift --</option>
        <?php while ($s = $shifts->fetch_assoc()): ?>
            <option value="<?= $s['id'] ?>"><?= $s['name'] ?> (<?= $s['start_time'] ?> - <?= $s['end_time'] ?>)</option>
        <?php endwhile; ?>
    </select>

    <label>Effective Date:</label>
    <input type="date" name="effective_date" required value="<?= date('Y-m-d') ?>">
    <button type="submit">Assign</button>
</form>
</body>
</html>
