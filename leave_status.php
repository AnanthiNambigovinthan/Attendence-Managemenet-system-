<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employee') {
    header('Location: login.php');
    exit();
}

require_once 'db_connection.php';

// Get employee details
$user_id = $_SESSION['user_id'];
$stmt = $db->prepare("SELECT fullname FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

// Get leave requests for this employee
$leave_stmt = $db->prepare("SELECT * FROM leave_requests WHERE user_id = ? ORDER BY start_date DESC");
if ($leave_stmt) {
    $leave_stmt->bind_param("i", $user_id);
    $leave_stmt->execute();
    $leave_result = $leave_stmt->get_result();
} else {
    die("Error preparing leave statement: " . $db->error);
}

// Get leave limits from global_leave_settings
$current_month_year = date('Y-m');
$limits_stmt = $db->prepare("SELECT * FROM global_leave_settings WHERE month_year = ?");
if ($limits_stmt) {
    $limits_stmt->bind_param("s", $current_month_year);
    $limits_stmt->execute();
    $limits_result = $limits_stmt->get_result();
    $limits = $limits_result->fetch_assoc();
    
    // If no global limits found, use default values
    if (!$limits) {
        $limits = [
            'total_leaves' => 12,
            'total_permissions' => 8,
            'total_sick_leaves' => 5
        ];
    }
} else {
    die("Error preparing limits statement: " . $db->error);
}

// Calculate remaining balances
$remaining_leaves = $limits['total_leaves'] ?? 0;
$remaining_permissions = $limits['total_permissions'] ?? 0;
$remaining_sick_leaves = $limits['total_sick_leaves'] ?? 0;

// Get used leaves
$used_stmt = $db->prepare("SELECT 
    SUM(CASE WHEN leave_type != 'Permission' AND leave_type != 'Sick Leave' AND status = 'Approved' THEN days ELSE 0 END) as used_leaves,
    SUM(CASE WHEN leave_type = 'Permission' AND status = 'Approved' THEN permission_hours ELSE 0 END) as used_permissions,
    SUM(CASE WHEN leave_type = 'Sick Leave' AND status = 'Approved' THEN days ELSE 0 END) as used_sick_leaves
    FROM leave_requests 
    WHERE user_id = ? AND MONTH(start_date) = MONTH(CURDATE()) AND YEAR(start_date) = YEAR(CURDATE())");

if ($used_stmt) {
    $used_stmt->bind_param("i", $user_id);
    $used_stmt->execute();
    $used_result = $used_stmt->get_result();
    $used = $used_result->fetch_assoc();
    
    $remaining_leaves -= $used['used_leaves'] ?? 0;
    $remaining_permissions -= $used['used_permissions'] ?? 0;
    $remaining_sick_leaves -= $used['used_sick_leaves'] ?? 0;
    
    // Ensure balances don't go negative
    $remaining_leaves = max(0, $remaining_leaves);
    $remaining_permissions = max(0, $remaining_permissions);
    $remaining_sick_leaves = max(0, $remaining_sick_leaves);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
 <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave Status | Employee Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        :root {
            --primary: #2c3e50;
            --secondary: #3498db;
            --accent: #27ae60;
            --warning: #f39c12;
            --danger: #e74c3c;
            --light-bg: #f8fafc;
            --card-bg: #ffffff;
            --text-dark: #333;
            --text-light: #7f8c8d;
            --border-radius: 10px;
            --shadow: 0 4px 15px rgba(0,0,0,0.05);
        }
        
        body {
            background-color: var(--light-bg);
            color: var(--text-dark);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            overflow-x: hidden;
        }
        
        /* Header styles */
        .header {
            background: var(--primary);
            color: white;
            padding: 0 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 100;
            height: 70px;
        }
        
        .header h2 {
            font-size: 1.5rem;
            font-weight: 600;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .user-info span {
            font-size: 1rem;
            font-weight: 500;
        }
        
        .logout-btn {
            background: var(--secondary);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: var(--border-radius);
            cursor: pointer;
            font-size: 14px;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 5px;
            font-weight: 500;
        }
        
        .logout-btn:hover {
            opacity: 0.9;
            transform: translateY(-2px);
        }
        
        .live-time {
            background: rgba(255, 255, 255, 0.1);
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.9rem;
        }
        
        /* Sidebar styles */
        .sidebar {
            width: 250px;
            background: var(--primary);
            padding-top: 70px;
            height: 100vh;
            position: fixed;
            overflow-y: auto;
            transition: all 0.3s;
        }
        
        .sidebar a {
            color: #ecf0f1;
            padding: 15px 25px;
            display: flex;
            align-items: center;
            text-decoration: none;
            transition: all 0.3s;
            font-size: 16px;
            border-left: 4px solid transparent;
            font-weight: 500;
        }
        
        .sidebar a i {
            margin-right: 12px;
            width: 20px;
            text-align: center;
            font-size: 18px;
        }
        
        .sidebar a:hover, 
        .sidebar a.active {
            background: rgba(52, 152, 219, 0.3);
            border-left: 4px solid white;
        }
        
        /* Main Content */
        .content {
            flex: 1;
            padding: 100px 25px 25px;
            margin-left: 250px;
            transition: all 0.3s;
            max-width: calc(100% - 250px);
        }
        
        /* Page header styles */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid #eee;
        }
        
        .page-header h1 {
            color: var(--primary);
            font-size: 1.8rem;
        }
        
        /* Stats grid */
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: var(--card-bg);
            padding: 20px;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            position: relative;
            overflow: hidden;
            transition: all 0.3s;
            text-align: center;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.1);
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 5px;
            height: 100%;
        }
        
        .stat-card:nth-child(1)::before { background: var(--secondary); }
        .stat-card:nth-child(2)::before { background: var(--accent); }
        .stat-card:nth-child(3)::before { background: var(--warning); }
        
        .stat-card h3 {
            color: var(--text-light);
            font-size: 0.95rem;
            margin-bottom: 10px;
            font-weight: 500;
        }
        
        .stat-card .value {
            font-size: 2.2rem;
            font-weight: 700;
            margin: 5px 0;
            color: var(--primary);
        }
        
        .stat-card small {
            display: block;
            font-size: 0.8rem;
            color: var(--text-light);
            margin-top: 5px;
        }
        
        /* Table styles */
        .leave-card {
            background: var(--card-bg);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            margin-bottom: 25px;
            overflow: hidden;
        }
        
        .card-header {
            padding: 18px 22px;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .card-header h3 {
            font-size: 1.2rem;
            color: var(--primary);
            margin: 0;
            font-weight: 600;
        }
        
        .table-container {
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9rem;
        }
        
        th, td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        
        th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: var(--primary);
        }
        
        tr:hover {
            background-color: #f9f9f9;
        }
        
        .status-badge {
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
            display: inline-block;
        }
        
        .Approved {
            background-color: #d1fae5;
            color: #065f46;
        }
        
        .Rejected {
            background-color: #fee2e2;
            color: #b91c1c;
        }
        
        .Pending {
            background-color: #fef3c7;
            color: #d97706;
        }
        
        .no-records {
            text-align: center;
            padding: 40px;
            color: var(--text-light);
        }
        
        .no-records i {
            font-size: 48px;
            margin-bottom: 15px;
            color: #e0e0e0;
        }
        
        .btn {
            background: var(--secondary);
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: var(--border-radius);
            cursor: pointer;
            font-size: 16px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            font-weight: 600;
            height: 46px;
        }
        
        .btn:hover {
            opacity: 0.9;
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }
        
        .btn-print {
            background: var(--accent);
        }
        
        /* Print styles */
        .print-header {
            display: none;
        }
        
        @media print {
            .sidebar, .header, .btn {
                display: none;
            }
            
            .content {
                margin-left: 0;
                padding: 20px;
            }
            
            .print-header {
                display: block;
                text-align: center;
                margin-bottom: 20px;
                padding-bottom: 20px;
                border-bottom: 2px solid #333;
            }
            
            .print-header h1 {
                font-size: 24px;
                color: #000;
            }
            
            .print-header p {
                font-size: 16px;
                color: #555;
            }
            
            .leave-card {
                box-shadow: none;
                border: none;
            }
        }
        
        /* Responsive styles */
        @media (max-width: 992px) {
            .sidebar {
                width: 70px;
            }
            
            .sidebar a span {
                display: none;
            }
            
            .sidebar a i {
                margin-right: 0;
                font-size: 20px;
            }
            
            .content {
                margin-left: 70px;
                max-width: calc(100% - 70px);
            }
        }
        
        @media (max-width: 768px) {
            .content {
                padding: 100px 15px 20px;
            }
            
            .page-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .stats {
                grid-template-columns: 1fr 1fr;
            }
        }
        
        @media (max-width: 576px) {
            .stats {
                grid-template-columns: 1fr;
            }
            
            .header h2 {
                font-size: 1.2rem;
            }
            
            .user-info span {
                display: none;
            }
        }
        
        #live-time {
            min-width: 120px;
            display: inline-block;
        }
        
        .menu-toggle {
            display: none;
            background: none;
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
        }
        
        @media (max-width: 576px) {
            .menu-toggle {
                display: block;
            }
            
            .sidebar {
                transform: translateX(-100%);
                z-index: 99;
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .content {
                margin-left: 0;
                max-width: 100%;
                padding-left: 15px;
                padding-right: 15px;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <button class="menu-toggle">
            <i class="fas fa-bars"></i>
        </button>
        <h2>Employee Dashboard</h2>
        <div class="user-info">
            <div class="live-time" id="live-time">
                <i class="fas fa-clock"></i> <span id="current-time"><?= date('h:i:s A') ?></span>
            </div>
            <span><?= htmlspecialchars($user['fullname'] ?? 'Employee') ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">
                <i class="fas fa-sign-out-alt"></i> Logout
            </button>
        </div>
    </div>
    
    <!-- Sidebar -->
    <div class="sidebar">
        <a href="employee_dashboard.php">
            <i class="fas fa-home"></i>
            <span>Dashboard</span>
        </a>
        <a href="attendance_history.php">
            <i class="fas fa-history"></i>
            <span>Attendance History</span>
        </a>
        <a href="leave_request.php">
            <i class="fas fa-envelope"></i>
            <span>Request/Permission</span>
        </a>
        <a href="leave_status.php" class="active">
            <i class="fas fa-clipboard-check"></i>
            <span>Leave Status</span>
        </a>
        <a href="profile_settings.php">
            <i class="fas fa-user-cog"></i>
            <span>Profile Settings</span>
        </a>
    </div>
    

    <div class="content">
        <div class="page-header">
            <h1>Leave Status</h1>
            <button class="btn btn-print" onclick="window.print()">
                <i class="fas fa-print"></i> Print Report
            </button>
        </div>
        
        <div class="print-header">
            <h1>Leave Status Report</h1>
            <p>Employee: <?= htmlspecialchars($user['fullname'] ?? 'Employee') ?> | As of: <?= date('F j, Y') ?></p>
        </div>
        
        <div class="stats">
            <div class="stat-card">
                <h3>Remaining Annual Leaves</h3>
                <div class="value"><?= $remaining_leaves ?></div>
                <small>of <?= $limits['total_leaves'] ?? 0 ?> allowed</small>
            </div>
            
            <div class="stat-card">
                <h3>Remaining Permission Hours</h3>
                <div class="value"><?= $remaining_permissions ?></div>
                <small>of <?= $limits['total_permissions'] ?? 0 ?> allowed</small>
            </div>
            
            <div class="stat-card">
                <h3>Remaining Sick Leaves</h3>
                <div class="value"><?= $remaining_sick_leaves ?></div>
                <small>of <?= $limits['total_sick_leaves'] ?? 0 ?> allowed</small>
            </div>
        </div>
        
        <div class="leave-card">
            <div class="card-header">
                <h3>Your Leave Requests</h3>
            </div>
            
            <?php if ($leave_result->num_rows > 0): ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Leave Type</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th>Duration</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>Applied On</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $leave_result->fetch_assoc()): ?>
                            <?php
                            $status_class = $row['status'];
                            $start_date = date('M j, Y', strtotime($row['start_date']));
                            $end_date = date('M j, Y', strtotime($row['end_date']));
                            $applied_on = date('M j, Y h:i A', strtotime($row['applied_on']));
                            $duration = ($row['leave_type'] == 'Permission') ? 
                                $row['permission_hours'] . ' hour' . ($row['permission_hours'] != 1 ? 's' : '') : 
                                $row['days'] . ' day' . ($row['days'] != 1 ? 's' : '');
                            ?>
                            <tr>
                                <td><?= htmlspecialchars($row['leave_type']) ?></td>
                                <td><?= $start_date ?></td>
                                <td><?= $end_date ?></td>
                                <td><?= $duration ?></td>
                                <td><?= htmlspecialchars($row['reason']) ?></td>
                                <td>
                                    <span class="status-badge <?= $status_class ?>">
                                        <?= $row['status'] ?>
                                    </span>
                                </td>
                                <td><?= $applied_on ?></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <div class="no-records">
                    <i class="fas fa-clipboard-list"></i>
                    <h3>No Leave Requests Found</h3>
                    <p>You haven't applied for any leaves yet.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        // Update live time
        function updateTime() {
            const now = new Date();
            const timeString = now.toLocaleTimeString('en-US', {
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit'
            });
            document.getElementById('current-time').textContent = timeString;
        }

        // Initialize time update
        updateTime();
        setInterval(updateTime, 1000);
        
        // Mobile menu toggle
        const menuToggle = document.querySelector('.menu-toggle');
        const sidebar = document.querySelector('.sidebar');
        
        if (menuToggle && sidebar) {
            menuToggle.addEventListener('click', () => {
                sidebar.classList.toggle('active');
            });
        }
    </script>
</body>
</html>