<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$db = new mysqli('localhost', 'root', '', 'attendance_db');

// Set leave quota (admin-defined for this example)
$leave_quota = 5;

// Calculate total working days in current month
function getWorkingDaysInMonth($year, $month) {
    $start = new DateTime("$year-$month-01");
    $end = new DateTime($start->format('Y-m-t'));

    $workingDays = 0;
    while ($start <= $end) {
        if (!in_array($start->format('N'), [6, 7])) { // Skip weekends
            $workingDays++;
        }
        $start->modify('+1 day');
    }
    return $workingDays;
}

$year = date('Y');
$month = date('m');
$total_working_days = getWorkingDaysInMonth($year, $month);

// Fetch leave data for all users
$users = [];
$sql = "SELECT u.id, u.fullname,
               COUNT(l.id) AS leaves_taken
        FROM users u
        LEFT JOIN leave_requests l ON u.id = l.user_id
            AND l.status = 'approved'
            AND MONTH(l.start_date) = $month
            AND YEAR(l.start_date) = $year
        WHERE u.role = 'employee'
        GROUP BY u.id";


$result = $db->query($sql);

if (!$result) {
    die("SQL Error: " . $db->error);
}

while ($row = $result->fetch_assoc()) {
    $users[] = [
        'fullname' => $row['fullname'],
        'leaves_taken' => (int)$row['leaves_taken'],
        'leave_balance' => $leave_quota - (int)$row['leaves_taken']
    ];
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Leave Management - Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <style>
        body {
            background-color: #f4f7fa;
        }
        .card h5 {
            color: #333;
        }
        .section-title {
            font-weight: bold;
            font-size: 1.2rem;
            margin-top: 30px;
        }
    </style>
</head>
<body>
<div class="container mt-5">
    <h2 class="mb-4">Leave Management Overview</h2>

    <div class="row g-4">
        <div class="col-md-3">
            <div class="card shadow-sm">
                <div class="card-body text-center">
                    <h5>Total Working Days</h5>
                    <p class="fs-4"><?= $total_working_days ?></p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm">
                <div class="card-body text-center">
                    <h5>Total Leaves Allowed</h5>
                    <p class="fs-4"><?= $leave_quota ?></p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm">
                <div class="card-body text-center">
                    <h5>Total Leaves Taken</h5>
                    <p class="fs-4">
                        <?= array_sum(array_column($users, 'leaves_taken')) ?>
                    </p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm">
                <div class="card-body text-center">
                    <h5>Remaining Leaves</h5>
                    <p class="fs-4">
                        <?= count($users) * $leave_quota - array_sum(array_column($users, 'leaves_taken')) ?>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <h4 class="section-title">Employee Leave Summary</h4>
    <table class="table table-bordered mt-3 bg-white shadow-sm">
        <thead class="table-light">
            <tr>
                <th>Employee Name</th>
                <th>Leaves Taken</th>
                <th>Leave Balance</th>
                <th>Total Working Days</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($users) > 0): ?>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><?= htmlspecialchars($u['fullname']) ?></td>
                        <td><?= $u['leaves_taken'] ?></td>
                        <td><?= $u['leave_balance'] ?></td>
                        <td><?= $total_working_days ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4" class="text-center">No employee data found.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>
</body>
</html>
