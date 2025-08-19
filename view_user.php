<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$db = new mysqli('localhost', 'root', '', 'attendance_db');
$id = intval($_GET['id'] ?? 0);

$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
if (!$user) {
    die("User not found.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>View User</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #34495e;
            --accent: #3498db;
            --success: #27ae60;
            --danger: #e74c3c;
        }

        body {
            font-family: 'Segoe UI', sans-serif;
            margin: 0;
            padding: 0;
            background: #f5f7fa;
        }

        .header {
            background: var(--primary);
            color: white;
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }

        .sidebar {
            width: 250px;
            background: var(--secondary);
            height: 100vh;
            position: fixed;
            padding-top: 20px;
            overflow-y: auto;
        }

        .sidebar a {
            color: #ecf0f1;
            padding: 15px 25px;
            display: flex;
            align-items: center;
            text-decoration: none;
            font-size: 16px;
        }

        .sidebar a:hover, .sidebar a.active {
            background: var(--accent);
            border-left: 4px solid white;
        }

        .sidebar a i {
            margin-right: 10px;
        }

        .content {
            margin-left: 250px;
            padding: 30px;
        }

        .card {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.08);
            max-width: 800px;
        }

        .card h3 {
            margin-top: 0;
            color: var(--primary);
            margin-bottom: 20px;
        }

        .profile-photo {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            margin-bottom: 20px;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
        }

        .info-table td {
            padding: 12px 10px;
            vertical-align: top;
        }

        .info-table td.label {
            font-weight: bold;
            color: var(--secondary);
            width: 180px;
        }

        .info-table td.value {
            color: #333;
        }

        .btn {
            display: inline-block;
            background: var(--accent);
            color: white;
            padding: 10px 15px;
            border-radius: 4px;
            text-decoration: none;
            margin-top: 20px;
        }

        @media (max-width: 768px) {
            .sidebar {
                width: 70px;
            }
            .sidebar a span {
                display: none;
            }
            .content {
                margin-left: 70px;
                padding: 15px;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <h2>Admin Dashboard</h2>
        <div>
            <span style="margin-right: 20px;"><?php echo htmlspecialchars($_SESSION['username']); ?></span>
            <a href="logout.php" class="btn">Logout</a>
        </div>
    </div>

   <div class="sidebar">
        <a href="#" class="active">
            <i class="fas fa-chart-line"></i>
            <span>Dashboard</span>
        </a>
        <a href="manage_users.php">
            <i class="fas fa-users"></i>
            <span>Manage Users</span>
        </a>
        <a href="attendance_report.php">
            <i class="fas fa-clipboard-list"></i>
            <span>Attendance Reports</span>
        </a>
        <a href="admin_leave_requests.php">
            <i class="fas fa-envelope-open-text"></i> 
            <span>Leave Management</span>
        </a>
        <a href="manage_scheduled_reports.php">
            <i class="fas fa-clock"></i>
            <span>Report Scheduling</span>
        </a>
        <a href="shift_manager.php">
            <i class="fas fa-sync-alt"></i>
            <span>Shift Management</span>
        </a>
        <a href="monthly_summary.php">
            <i class="fas fa-calendar-alt"></i>
            <span>Monthly Summary</span>
        </a>
    </div>

    <div class="content">
        <div class="card">
            <h3>View User: <?= htmlspecialchars($user['fullname']) ?></h3>

            <?php if (!empty($user['photo'])): ?>
                <img src="<?= $user['photo'] ?>" alt="Profile Photo" class="profile-photo">
            <?php endif; ?>

            <table class="info-table">
                <tr>
                    <td class="label">Username:</td>
                    <td class="value"><?= htmlspecialchars($user['username']) ?></td>
                </tr>
                <tr>
                    <td class="label">Email:</td>
                    <td class="value"><?= htmlspecialchars($user['email']) ?></td>
                </tr>
                <tr>
                    <td class="label">Phone:</td>
                    <td class="value"><?= htmlspecialchars($user['phone']) ?></td>
                </tr>
                <tr>
                    <td class="label">DOB:</td>
                    <td class="value"><?= $user['dob'] ?></td>
                </tr>
                <tr>
                    <td class="label">Marital Status:</td>
                    <td class="value"><?= $user['marital_status'] ?></td>
                </tr>
                <tr>
                    <td class="label">Gender:</td>
                    <td class="value"><?= $user['gender'] ?></td>
                </tr>
                <tr>
                    <td class="label">Religion:</td>
                    <td class="value"><?= $user['religion'] ?></td>
                </tr>
                <tr>
                    <td class="label">Address:</td>
                    <td class="value"><?= nl2br(htmlspecialchars($user['address'])) ?></td>
                </tr>
                <tr>
                    <td class="label">Role:</td>
                    <td class="value"><?= ucfirst($user['role']) ?></td>
                </tr>
            </table>

            <a href="manage_users.php" class="btn">← Back to Users</a>
        </div>
    </div>
</body>
</html>
