<?php
session_start();
date_default_timezone_set('Asia/Kolkata');

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'attendance_db');

// Create database connection
$db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check connection
if ($db->connect_error) {
    die("Database connection failed. Please contact system administrator.");
}

// Set charset
$db->set_charset("utf8mb4");

// Redirect to login if not authenticated
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Get current user information
$user_id = $_SESSION['user_id'];
$query = "SELECT * FROM users WHERE id = ?";
$stmt = $db->prepare($query);
$stmt->bind_param('i', $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

// Verify user exists and is admin
if (!$user || $user['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Get current date
$today = date('Y-m-d');
$today_formatted = date('M j, Y');

function timeDiff($start, $end) {
    if (!$start || !$end) return '--:--';
    
    try {
        $start = new DateTime($start);
        $end = new DateTime($end);
        $diff = $start->diff($end);
        
        // Handle case where end time is before start time (overnight shift)
        if ($end < $start) {
            $end->add(new DateInterval('P1D')); // Add one day
            $diff = $start->diff($end);
        }
        
        return $diff->format('%H:%I');
    } catch (Exception $e) {
        return '--:--';
    }
}

// Function to calculate overtime
function calculateOvertime($start, $end) {
    if (!$start || !$end) return '--:--';
    
    $start = new DateTime($start);
    $end = new DateTime($end);
    $diff = $start->diff($end);
    $minutes = ($diff->h * 60) + $diff->i;
    
    // 8 hours = 480 minutes
    if ($minutes > 480) {
        $overtime = $minutes - 480;
        return sprintf('%02d:%02d', floor($overtime/60), $overtime%60);
    }
    
    return '00:00';
}

// Get statistics
$stats = [];

// Total Employees
$query = "SELECT COUNT(*) as total FROM users WHERE role='employee'";
$result = $db->query($query);
$stats['total_employees'] = $result->fetch_assoc()['total'];

// Present Today
$query = "SELECT COUNT(DISTINCT user_id) as present FROM attendance WHERE date = '$today' AND status IN ('present', 'late')";
$result = $db->query($query);
$stats['present_today'] = $result->fetch_assoc()['present'];

// Absent Today (remains the same)
$query = "SELECT COUNT(DISTINCT user_id) as absent FROM attendance WHERE date = '$today' AND status='absent'";
$result = $db->query($query);
$stats['absent_today'] = $result->fetch_assoc()['absent'];

// Calculate not recorded employees
$recorded_today = $stats['present_today'] + $stats['absent_today'];
$stats['not_recorded'] = $stats['total_employees'] - $recorded_today;

// Attendance Rate (uses updated present count)
$attendance_rate = ($stats['total_employees'] > 0) 
    ? round(($stats['present_today'] / $stats['total_employees']) * 100, 1) 
    : 0;
// Today's Attendance Query
$attendance_data = [];
$query = "
    SELECT 
        u.username, 
        u.fullname,
        a.check_in, 
        a.check_out,
        COALESCE(a.status, 'not_recorded') AS status
    FROM users u
    LEFT JOIN attendance a ON a.user_id = u.id AND a.date = ?
    WHERE u.role = 'employee' AND (a.status IS NOT NULL OR a.id IS NULL)
    ORDER BY 
        CASE 
            WHEN a.status = 'present' THEN 1
            WHEN a.status = 'late' THEN 2
            WHEN a.status = 'absent' THEN 3
            ELSE 4
        END,
        a.check_in DESC
";

$stmt = $db->prepare($query);
if ($stmt) {
    $stmt->bind_param('s', $today);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        // Calculate working hours and overtime only if both check_in and check_out exist
        if ($row['check_in'] && $row['check_out']) {
            $row['working_hours'] = timeDiff($row['check_in'], $row['check_out']);
            $row['overtime'] = calculateOvertime($row['check_in'], $row['check_out']);
        } else {
            $row['working_hours'] = '--:--';
            $row['overtime'] = '--:--';
        }
        
        // Process absent records
        if ($row['status'] === 'absent') {
            $row['check_in'] = null;
            $row['check_out'] = null;
            $row['working_hours'] = '--:--';
            $row['overtime'] = '--:--';
        }
        
        // Only add to display if status is present, late, or absent
        if (in_array($row['status'], ['present', 'late', 'absent'])) {
            $attendance_data[] = $row;
        }
    }
    $stmt->close();
}
 else {
    error_log("Attendance query failed: " . $db->error);
}
// Hourly attendance data
$hourly_counts = array_fill(0, 24, 0);
$query = "SELECT HOUR(check_in) AS hour, COUNT(*) AS count FROM attendance WHERE date = ? GROUP BY HOUR(check_in)";

$stmt = $db->prepare($query);
if ($stmt) {
    $stmt->bind_param('s', $today);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $hourly_counts[$row['hour']] = $row['count'];
    }
    $stmt->close();
} else {
    error_log("Hourly attendance query failed: " . $db->error);
}

// Get latest leave requests
$leave_requests = [];
$query = "SELECT l.*, u.fullname, u.email 
          FROM leave_requests l
          JOIN users u ON l.user_id = u.id
          ORDER BY l.created_at DESC 
          LIMIT 5";
$result = $db->query($query);
while ($row = $result->fetch_assoc()) {
    $leave_requests[] = $row;
}

// Get shift information
$shifts = [];
$query = "SELECT s.*, u.fullname 
          FROM employee_shifts es
          JOIN shift_types s ON es.shift_type_id = s.id
          JOIN users u ON es.user_id = u.id
          WHERE es.is_current = 1
          LIMIT 5";
$result = $db->query($query);
while ($row = $result->fetch_assoc()) {
    $shifts[] = $row;
}

// Close database connection
$db->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        :root {
            --primary: #2c3e50;
            --secondary: #34495e;
            --accent: #3498db;
            --success: #27ae60;
            --warning: #f39c12;
            --danger: #e74c3c;
            --light-bg: #f5f7fa;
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
            background: var(--accent);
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
        
        /* Sidebar styles */
        .sidebar {
            width: 250px;
            background: var(--secondary);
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
            background: rgba(52, 152, 219, 0.2);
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
        
        .welcome-bar {
            background: var(--card-bg);
            border-radius: var(--border-radius);
            padding: 15px 20px;
            margin-bottom: 25px;
            box-shadow: var(--shadow);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .welcome-text h1 {
            font-size: 1.4rem;
            margin-bottom: 5px;
            color: var(--primary);
            font-weight: 600;
        }
        
        .welcome-text p {
            color: var(--text-light);
            font-size: 0.95rem;
            line-height: 1.5;
        }
        
        .date-info {
            background: #e9f7fe;
            padding: 8px 12px;
            border-radius: var(--border-radius);
            font-size: 0.85rem;
            color: var(--accent);
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        /* Stats grid */
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .stat-card {
            background: var(--card-bg);
            padding: 15px;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            position: relative;
            overflow: hidden;
            transition: all 0.3s;
            display: flex;
            flex-direction: column;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
        }
        
        .stat-card:nth-child(1)::before { background: var(--primary); }
        .stat-card:nth-child(2)::before { background: var(--success); }
        .stat-card:nth-child(3)::before { background: var(--danger); }
        
        .stat-card h3 {
            color: var(--text-light);
            font-size: 0.9rem;
            margin-bottom: 10px;
            font-weight: 500;
        }
        
        .stat-card .value {
            font-size: 1.8rem;
            font-weight: 700;
            margin: 5px 0;
            color: var(--primary);
        }
        
        .stat-card .change {
            font-size: 0.8rem;
            color: var(--success);
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 5px;
            margin-top: 5px;
        }
  .present {
    background-color: #d1fae5;
    color: #065f46;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 12px;
    font-weight: 500;
    display: inline-block;
}
.absent {
    background-color: #fee2e2;
    color: #b91c1c;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 12px;
    font-weight: 500;
    display: inline-block;
}
.late {
    background-color: #fef3c7;
    color: #d97706;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 12px;
    font-weight: 500;
    display: inline-block;
}
        /* Card styles */
        .card {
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
        
        .btn {
            background: var(--accent);
            color: white;
            border: none;
            padding: 7px 14px;
            border-radius: var(--border-radius);
            cursor: pointer;
            font-size: 13px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s;
            font-weight: 500;
        }
        
        .btn:hover {
            opacity: 0.9;
            transform: translateY(-2px);
        }
        
        .card-body {
            padding: 20px;
        }
        
        /* Table styles */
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
        
        /* Chart container */
        .chart-container {
            position: relative;
            width: 100%;
            height: 300px;
        }
        
        .charts-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            margin-top: 25px;
        }
        
        /* Status badges */
        .overtime-badge {
            background-color: #fff3cd;
            color: #856404;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
            display: inline-block;
        }
        
        .status-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
            display: inline-block;
        }
        
        .pending {
            background-color: #fef3c7;
            color: #d97706;
        }
        
        .approved {
            background-color: #d1fae5;
            color: #065f46;
        }
        
        .rejected {
            background-color: #fee2e2;
            color: #b91c1c;
        }
        
        .no-data {
            text-align: center;
            padding: 30px;
            color: var(--text-light);
        }
        
        .no-data i {
            font-size: 48px;
            margin-bottom: 15px;
            color: #e0e0e0;
        }
        
        .dashboard-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 25px;
        }
        
        .mini-card {
            background: var(--card-bg);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            padding: 20px;
            margin-bottom: 20px;
            display: flex;
            flex-direction: column;
        }
        
        .mini-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .mini-card h4 {
            font-size: 1.1rem;
            color: var(--primary);
            margin: 0;
            font-weight: 600;
        }
        
        .mini-card-content {
            flex: 1;
        }
        
        .mini-list {
            list-style: none;
            padding: 0;
        }
        
        .mini-list-item {
            padding: 12px 0;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .mini-list-item:last-child {
            border-bottom: none;
        }
        
        .mini-list-item .info {
            flex: 1;
            min-width: 0;
        }
        
        .mini-list-item .info strong {
            display: block;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        
        .mini-list-item .info small {
            color: var(--text-light);
            font-size: 0.85rem;
        }
        
        .mini-list-item .details {
            text-align: right;
            padding-left: 10px;
        }
        
        .system-status {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #eee;
        }
        
        .system-status:last-child {
            border-bottom: none;
        }
        
        /* Responsive styles */
        @media (max-width: 1200px) {
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
            
            .charts-grid {
                grid-template-columns: 1fr;
            }
        }
        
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
            .welcome-bar {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .content {
                padding: 100px 15px 20px;
            }
            
            .card-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
            }
            
            .stats {
                grid-template-columns: 1fr;
            }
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
            
            .user-info span {
                display: none;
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
        <h2>Admin Dashboard</h2>
        <div class="user-info">
            <span><?= htmlspecialchars($user['fullname'] ?? 'Administrator') ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">
                <i class="fas fa-sign-out-alt"></i> Logout
            </button>
        </div>
    </div>
    
    <!-- Sidebar -->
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
    
    <!-- Main Content -->
    <div class="content">
        <!-- Welcome Bar -->
        <div class="welcome-bar">
            <div class="welcome-text">
                <h1>Welcome back, <?= htmlspecialchars($user['fullname'] ?? 'Admin') ?>!</h1>
                <p>Last login: <?= date('M j, Y \a\t g:i a', strtotime($_SESSION['last_login'] ?? 'now')) ?></p>
            </div>
            <div class="date-info">
                <i class="fas fa-calendar"></i> Today: <?= $today_formatted ?>
            </div>
    </div>

<!-- To this more compact version -->
<div class="stats">
    <div class="stat-card">
        <h3>Total Employees</h3>
        <div class="value"><?= $stats['total_employees'] ?></div>
    </div>
    <div class="stat-card">
        <h3>Today's Present</h3>
        <div class="value"><?= $stats['present_today'] ?></div>
        <div class="change"><?= $attendance_rate ?>% attendance rate</div>
    </div>
    <div class="stat-card">
        <h3>Today's Absent</h3>
        <div class="value"><?= $stats['absent_today'] ?></div>
        <div class="change"><?= $stats['total_employees'] - $stats['present_today'] - $stats['absent_today'] ?> not recorded</div>
    </div>
</div>
        
        <div class="dashboard-grid">
            <div>
                <!-- Today's Attendance Card -->
                <div class="card">
                    <div class="card-header">
                        <h3>Today's Attendance (<?= $today_formatted ?>)</h3>
                        <a href="attendance_report.php" class="btn">
                            <i class="fas fa-file-alt"></i> View Full Report
                        </a>
                    </div>
                    <div class="card-body">
                    <?php if (count($attendance_data) > 0): ?>
    <table>
    <thead>
        <tr>
            <th>Username</th>
            <th>Status</th>
            <th>Time In</th>
            <th>Time Out</th>
            <th>Working Hours</th>
            <th>Overtime</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($attendance_data as $record): ?>
            <tr>
                <td><?= htmlspecialchars($record['username']) ?></td>
                <td>
                    <?php if ($record['status'] === 'late'): ?>
                        <span class="status-badge late">Late</span>
                    <?php elseif ($record['status'] === 'present'): ?>
                        <span class="status-badge present">Present</span>
                    <?php elseif ($record['status'] === 'absent'): ?>
                        <span class="status-badge absent">Absent</span>
                    <?php endif; ?>
                </td>
                <td><?= $record['check_in'] ? date('h:i A', strtotime($record['check_in'])) : '--:--' ?></td>
                <td><?= $record['check_out'] ? date('h:i A', strtotime($record['check_out'])) : '--:--' ?></td>
                <td><?= $record['working_hours'] ?? '--:--' ?></td>
                <td>
                    <?php if ($record['overtime'] !== '00:00' && $record['overtime'] !== '--:--'): ?>
                        <span class="overtime-badge">+<?= $record['overtime'] ?></span>
                    <?php else: ?>
                        --
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php else: ?>
    <div class="no-data">
        <i class="fas fa-clipboard-list"></i>
        <h3>No Attendance Records</h3>
        <p>No attendance data available for today</p>
    </div>
<?php endif; ?>
                    </div>
                </div>
                
                <!-- Charts Section -->
                <div class="charts-grid">
                    <div class="card">
                        <div class="card-header">
                            <h3>Attendance Distribution</h3>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="pieChart"></canvas>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card">
                        <div class="card-header">
                            <h3>Hourly Attendance</h3>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="lineChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div>
                <!-- Latest Leave Requests -->
                <div class="mini-card">
                    <div class="mini-card-header">
                        <h4>Recent Leave Requests</h4>
                        <a href="admin_leave_requests.php" class="btn">View All</a>
                    </div>
                    <div class="mini-card-content">
                        <?php if (count($leave_requests) > 0): ?>
                            <ul class="mini-list">
                                <?php foreach ($leave_requests as $request): ?>
                                    <li class="mini-list-item">
                                        <div class="info">
                                            <strong><?= htmlspecialchars($request['fullname']) ?></strong>
                                            <small><?= $request['leave_type'] ?></small>
                                        </div>
                                        <div class="details">
                                            <span class="status-badge <?= strtolower($request['status']) ?>"><?= $request['status'] ?></span>
                                            <div><?= date('M d', strtotime($request['start_date'])) ?> - <?= date('M d', strtotime($request['end_date'])) ?></div>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <div class="no-data" style="padding: 20px;">
                                <i class="fas fa-inbox"></i>
                                <p>No recent leave requests</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Current Shifts -->
                <div class="mini-card">
                    <div class="mini-card-header">
                        <h4>Current Shifts</h4>
                        <a href="shift_manager.php" class="btn">Manage</a>
                    </div>
                    <div class="mini-card-content">
                        <?php if (count($shifts) > 0): ?>
                            <ul class="mini-list">
                                <?php foreach ($shifts as $shift): ?>
                                    <li class="mini-list-item">
                                        <div class="info">
                                            <strong><?= htmlspecialchars($shift['fullname']) ?></strong>
                                            <small><?= $shift['name'] ?></small>
                                        </div>
                                        <div class="details">
                                            <div><?= date('h:i A', strtotime($shift['start_time'])) ?></div>
                                            <div><?= date('h:i A', strtotime($shift['end_time'])) ?></div>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <div class="no-data" style="padding: 20px;">
                                <i class="fas fa-clock"></i>
                                <p>No shift information available</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
        </div>
    </div>
    
    <script>
        // Pie Chart - Attendance Distribution
        const pieCtx = document.getElementById('pieChart').getContext('2d');
        const pieChart = new Chart(pieCtx, {
            type: 'pie',
            data: {
                labels: ['Present', 'Absent'],
                datasets: [{
                    data: [<?= $stats['present_today'] ?>, <?= $stats['absent_today'] ?>],
                    backgroundColor: ['#27ae60', '#e74c3c'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'right',
                        labels: {
                            font: {
                                size: 14
                            },
                            padding: 20
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return `${context.label}: ${context.raw} employees`;
                            }
                        }
                    }
                }
            }
        });
        
        // Line Chart - Hourly Attendance
        const hourlyData = [<?= implode(',', $hourly_counts) ?>];
        const labels = [
            '12 AM', '1 AM', '2 AM', '3 AM', '4 AM', '5 AM', '6 AM',
            '7 AM', '8 AM', '9 AM', '10 AM', '11 AM',
            '12 PM', '1 PM', '2 PM', '3 PM', '4 PM', '5 PM',
            '6 PM', '7 PM', '8 PM', '9 PM', '10 PM', '11 PM'
        ];
        
        const lineCtx = document.getElementById('lineChart').getContext('2d');
        const lineChart = new Chart(lineCtx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Check-ins per Hour',
                    data: hourlyData,
                    fill: true,
                    backgroundColor: 'rgba(52, 152, 219, 0.1)',
                    borderColor: 'rgba(52, 152, 219, 1)',
                    borderWidth: 3,
                    pointBackgroundColor: 'rgba(52, 152, 219, 1)',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return `${context.raw} check-ins`;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Number of Check-ins',
                            font: {
                                size: 14
                            }
                        },
                        ticks: {
                            stepSize: 1
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'Time of Day',
                            font: {
                                size: 14
                            }
                        }
                    }
                }
            }
        });
        
        // Mobile menu toggle
        const menuToggle = document.querySelector('.menu-toggle');
        const sidebar = document.querySelector('.sidebar');
        
        menuToggle.addEventListener('click', () => {
            sidebar.classList.toggle('active');
        });
        
        // Set active sidebar item
        document.querySelectorAll('.sidebar a').forEach(link => {
            link.addEventListener('click', function() {
                document.querySelectorAll('.sidebar a').forEach(a => a.classList.remove('active'));
                this.classList.add('active');
            });
        });
    </script>
</body>
</html>