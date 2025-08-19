<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employee') {
    header('Location: login.php');
    exit();
}

require_once 'db_connection.php';

// Get employee details directly instead of using getUserData()
$user_id = $_SESSION['user_id'];
$stmt = $db->prepare("SELECT fullname FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

// Get filter parameters
$month = isset($_GET['month']) ? intval($_GET['month']) : date('n');
$year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');

// Calculate start and end dates for the selected month
$start_date = "$year-$month-01";
$end_date = date('Y-m-t', strtotime($start_date));

// Get attendance records for the selected month
$attendance_stmt = $db->prepare("SELECT date, check_in, check_out, status, latitude, longitude, location_address 
                               FROM attendance 
                               WHERE user_id = ? 
                               AND date BETWEEN ? AND ?
                               ORDER BY date DESC");
if ($attendance_stmt) {
    $attendance_stmt->bind_param("iss", $user_id, $start_date, $end_date);
    $attendance_stmt->execute();
    $attendance_result = $attendance_stmt->get_result();
} else {
    die("Error preparing attendance statement: " . $db->error);
}

// Calculate statistics for the selected month
$stats_stmt = $db->prepare("SELECT 
                            COUNT(*) AS total_days,
                            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS present_days,
                            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) AS late_days,
                            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) AS absent_days
                          FROM attendance 
                          WHERE user_id = ? 
                          AND date BETWEEN ? AND ?");
if ($stats_stmt) {
    $stats_stmt->bind_param("iss", $user_id, $start_date, $end_date);
    $stats_stmt->execute();
    $stats_result = $stats_stmt->get_result();
    $stats = $stats_result->fetch_assoc();
} else {
    die("Error preparing statistics statement: " . $db->error);
}

// Generate month options for dropdown
$months = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
];

// Generate year options for dropdown (current year and 2 previous years)
$current_year = date('Y');
$years = range($current_year - 2, $current_year);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance History | Employee Dashboard</title>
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
            --weekend: #e6f7ff;
            --present: #d4edda;
            --late: #fff3cd;
            --absent: #f8d7da;
            --holiday: #f0e6ff;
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
        
        /* Filter card styles */
        .filter-card {
            background: var(--card-bg);
            border-radius: var(--border-radius);
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: var(--shadow);
        }
        
        .filter-form {
            display: flex;
            gap: 20px;
            align-items: flex-end;
        }
        
        .form-group {
            flex: 1;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--primary);
        }
        
        select, input {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: var(--border-radius);
            font-size: 16px;
            background-color: #f9f9f9;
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
        
        .btn-success {
            background: var(--accent);
        }
        
        .btn-warning {
            background: var(--warning);
        }
        
        .btn-danger {
            background: var(--danger);
        }
        
        .btn-print {
            background: var(--accent);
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
        .stat-card:nth-child(4)::before { background: var(--danger); }
        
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
        
        /* Table styles */
        .attendance-card {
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
        
        .present {
            background-color: #d1fae5;
            color: #065f46;
        }
        
        .absent {
            background-color: #fee2e2;
            color: #b91c1c;
        }
        
        .late {
            background-color: #fef3c7;
            color: #d97706;
        }
        
        .today-indicator {
            background: var(--accent);
            color: white;
            padding: 3px 8px;
            border-radius: 20px;
            font-size: 11px;
            margin-left: 8px;
            font-weight: bold;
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
        
        .month-summary {
            font-size: 1.1rem;
            text-align: center;
            margin-bottom: 25px;
            font-weight: 600;
            color: var(--primary);
        }
        
        .location-link {
            color: var(--secondary);
            cursor: pointer;
            text-decoration: underline;
        }
        
        .location-popup {
            display: none;
            position: absolute;
            background: white;
            border: 1px solid #ddd;
            padding: 10px;
            border-radius: 5px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            z-index: 100;
        }
        
        /* Print styles */
        .print-header {
            display: none;
        }
        
        @media print {
            .sidebar, .header, .filter-card, .stats, .btn {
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
            
            .attendance-card {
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
            
            .filter-form {
                flex-direction: column;
                align-items: stretch;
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
        <a href="attendance_history.php" class="active">
            <i class="fas fa-history"></i>
            <span>Attendance History</span>
        </a>
        <a href="leave_request.php">
            <i class="fas fa-envelope"></i>
            <span>Request/Permission</span>
        </a>
        <a href="leave_status.php">
            <i class="fas fa-clipboard-check"></i>
            <span>Leave Status</span>
        </a>
        <a href="profile_settings.php">
            <i class="fas fa-user-cog"></i>
            <span>Profile Settings</span>
        </a>
    </div> -->
    
    <!-- Main Content -->
    <div class="content">
        <div class="page-header">
            <h1>Attendance History</h1>
            <button class="btn btn-print" onclick="window.print()">
                <i class="fas fa-print"></i> Print Report
            </button>
        </div>
        
        <div class="print-header">
            <h1>Attendance History Report</h1>
            <p>Employee: <?= htmlspecialchars($user['fullname'] ?? 'Employee') ?> | Period: <?= $months[$month] ?> <?= $year ?></p>
        </div>
        
        <div class="filter-card">
            <form method="get" class="filter-form">
                <div class="form-group">
                    <label for="month">Month</label>
                    <select id="month" name="month">
                        <?php foreach ($months as $key => $name): ?>
                        <option value="<?= $key ?>" <?= $key == $month ? 'selected' : '' ?>>
                            <?= $name ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="year">Year</label>
                    <select id="year" name="year">
                        <?php foreach ($years as $y): ?>
                        <option value="<?= $y ?>" <?= $y == $year ? 'selected' : '' ?>>
                            <?= $y ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <button type="submit" class="btn">
                        <i class="fas fa-filter"></i> Filter Records
                    </button>
                </div>
            </form>
        </div>
        
        <div class="month-summary">
            Showing records for: <strong><?= $months[$month] ?> <?= $year ?></strong>
        </div>
        
        <div class="stats">
            <div class="stat-card">
                <h3>Total Days</h3>
                <div class="value"><?= $stats['total_days'] ?? 0 ?></div>
            </div>
            
            <div class="stat-card">
                <h3>Present Days</h3>
                <div class="value"><?= $stats['present_days'] ?? 0 ?></div>
            </div>
            
            <div class="stat-card">
                <h3>Late Days</h3>
                <div class="value"><?= $stats['late_days'] ?? 0 ?></div>
            </div>
            
            <div class="stat-card">
                <h3>Absent Days</h3>
                <div class="value"><?= $stats['absent_days'] ?? 0 ?></div>
            </div>
        </div>
        
        <div class="attendance-card">
            <div class="card-header">
                <h3>Attendance Records</h3>
            </div>
            
            <?php if ($attendance_result->num_rows > 0): ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Check In</th>
                            <th>Check Out</th>
                            <th>Status</th>
                            <th>Working Hours</th>
                            <th>Location</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $attendance_result->fetch_assoc()): ?>
                            <?php
                            $status_class = strtolower($row['status']);
                            $check_in = $row['check_in'] ? date('h:i A', strtotime($row['check_in'])) : '--:--';
                            $check_out = $row['check_out'] ? date('h:i A', strtotime($row['check_out'])) : '--:--';
                            $is_today = date('Y-m-d') == $row['date'];
                            
                            // Calculate working hours
                            $working_hours = '--:--';
                            if ($row['check_in'] && $row['check_out']) {
                                $start = new DateTime($row['check_in']);
                                $end = new DateTime($row['check_out']);
                                $diff = $start->diff($end);
                                $working_hours = $diff->format('%H:%I');
                            }
                            ?>
                            <tr>
                                <td>
                                    <?= date('M j, Y', strtotime($row['date'])) ?>
                                    <?php if ($is_today): ?>
                                        <span class="today-indicator">Today</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $check_in ?></td>
                                <td><?= $check_out ?></td>
                                <td>
                                    <span class="status-badge <?= $status_class ?>">
                                        <?= ucfirst($row['status']) ?>
                                    </span>
                                </td>
                                <td><?= $working_hours ?></td>
                                <td>
                                    <?php if ($row['latitude'] && $row['longitude']): ?>
                                        <span class="location-link" 
                                              onclick="showLocation(<?= $row['latitude'] ?>, <?= $row['longitude'] ?>, '<?= htmlspecialchars($row['location_address'] ?? '') ?>')">
                                            View Location
                                        </span>
                                    <?php else: ?>
                                        N/A
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <div class="no-records">
                    <i class="fas fa-clipboard-list"></i>
                    <h3>No Attendance Records Found</h3>
                    <p>No attendance data available for <?= $months[$month] ?> <?= $year ?></p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Location Popup (hidden by default) -->
    <div id="locationPopup" class="location-popup" style="display: none;"></div>
    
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
        
        // Show location on map
        function showLocation(lat, lon, address) {
            const popup = document.getElementById('locationPopup');
            popup.innerHTML = `
                <strong>Location Details:</strong><br>
                ${address || 'No address available'}<br>
                <small>Lat: ${lat}, Lon: ${lon}</small><br>
                <a href="https://www.openstreetmap.org/?mlat=${lat}&mlon=${lon}" 
                   target="_blank" style="color: #3498db; text-decoration: underline;">
                    View on Map
                </a>
            `;
            
            // Position near the link
            const link = event.target;
            const rect = link.getBoundingClientRect();
            popup.style.top = `${rect.bottom + window.scrollY}px`;
            popup.style.left = `${rect.left + window.scrollX}px`;
            popup.style.display = 'block';
            
            // Close popup when clicking anywhere
            setTimeout(() => {
                document.addEventListener('click', function closePopup() {
                    popup.style.display = 'none';
                    document.removeEventListener('click', closePopup);
                });
            }, 100);
        }
    </script>
</body>
</html>