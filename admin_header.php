<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
$username = $_SESSION['username']; // assuming username is stored in session
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard - Attendance System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            margin: 0;
            font-family: 'Segoe UI', sans-serif;
            background-color: #f4f4f4;
        }
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 230px;
            height: 100%;
            background-color: #2c3e50;
            color: #fff;
            padding-top: 20px;
        }
        .sidebar h2 {
            text-align: center;
            margin-bottom: 20px;
        }
        .sidebar a {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: #fff;
            text-decoration: none;
            transition: background 0.3s;
        }
        .sidebar a:hover, .sidebar a.active {
            background-color: #2980b9;
        }
        .sidebar i {
            margin-right: 10px;
            width: 20px;
        }
        .header {
            margin-left: 230px;
            background-color: #2980b9;
            padding: 15px 20px;
            color: #fff;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .header .logout {
            color: #fff;
            text-decoration: none;
            font-weight: bold;
        }
        .content {
            margin-left: 230px;
            padding: 20px;
        }
    </style>
</head>
<body>

    <div class="sidebar">
        <h2>Admin Panel</h2>
        <a href="admin_dashboard.php" class="active"><i class="fas fa-chart-line"></i> Dashboard</a>
        <a href="manage_users.php"><i class="fas fa-users"></i> Manage Users</a>
        <a href="admin_attendance.php"><i class="fas fa-calendar-check"></i> Attendance Reports</a>
        <a href="admin_leave_requests.php"><i class="fas fa-briefcase"></i> Leave Management</a>
        <a href="manage_scheduled_report.php"><i class="fas fa-clock"></i> Report Scheduling</a>
        <a href="admin_shift_manager.php"><i class="fas fa-sync"></i> Shift Management</a>
        <a href="monthly_summary.php"><i class="fas fa-calendar-alt"></i> Monthly Summary</a>
    </div>

    <div class="header">
        <div><strong>Admin Dashboard</strong></div>
        <div>
            Welcome, <strong><?= htmlspecialchars($username) ?></strong> |
            <a href="logout.php" class="logout">Logout</a>
        </div>
    </div>

    <div class="content">
        <h2>Welcome to the Admin Panel</h2>
        <p>Select an option from the sidebar to begin managing the system.</p>
    </div>

</body>
</html>
