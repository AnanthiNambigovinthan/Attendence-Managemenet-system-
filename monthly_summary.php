<?php
session_start();

// Admin access only
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Database connection
$db = new mysqli('localhost', 'root', '', 'attendance_db');
if ($db->connect_error) {
    die("Connection failed: " . $db->connect_error);
}

// Default to current year
$year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;

// Get all years with attendance data
$years = $db->query("SELECT DISTINCT YEAR(date) AS year FROM attendance ORDER BY year DESC");

// Get all employees
$employees = $db->query("SELECT id, username FROM users WHERE role='employee' ORDER BY username");

// Get monthly summary data
$summary_query = "SELECT 
                    MONTH(date) AS month,
                    COUNT(DISTINCT date) AS working_days,
                    SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_days,
                    SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS absent_days,
                    SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) AS late_days
                  FROM attendance
                  WHERE YEAR(date) = ?";
$params = [$year];

if ($user_id > 0) {
    $summary_query .= " AND user_id = ?";
    $params[] = $user_id;
}

$summary_query .= " GROUP BY MONTH(date) ORDER BY month";

// Prepare and execute query
$stmt = $db->prepare($summary_query);
if ($stmt) {
    $param_types = str_repeat('i', count($params));
    $stmt->bind_param($param_types, ...$params);
    $stmt->execute();
    $summary_result = $stmt->get_result();
} else {
    die("Error preparing statement: " . $db->error);
}

// Prepare chart data
$months = [];
$present_data = [];
$absent_data = [];
$late_data = [];

while ($row = $summary_result->fetch_assoc()) {
    $month_name = date('F', mktime(0, 0, 0, $row['month'], 1));
    $months[] = $month_name;
    $present_data[] = $row['present_days'];
    $absent_data[] = $row['absent_days'];
    $late_data[] = $row['late_days'];
}

// Calculate totals
$totals = [
    'working_days' => 0,
    'present_days' => 0,
    'absent_days' => 0,
    'late_days' => 0
];

$summary_result->data_seek(0); // Reset pointer
while ($row = $summary_result->fetch_assoc()) {
    $totals['working_days'] += $row['working_days'];
    $totals['present_days'] += $row['present_days'];
    $totals['absent_days'] += $row['absent_days'];
    $totals['late_days'] += $row['late_days'];
}

// Get employee name for report header
$employee_name = "All Employees";
if ($user_id > 0) {
    $emp_stmt = $db->prepare("SELECT username FROM users WHERE id = ?");
    $emp_stmt->bind_param("i", $user_id);
    $emp_stmt->execute();
    $emp_result = $emp_stmt->get_result();
    if ($emp_row = $emp_result->fetch_assoc()) {
        $employee_name = htmlspecialchars($emp_row['username']);
    }
    $emp_stmt->close();
}

$db->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monthly Summary | Admin Dashboard</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #34495e;
            --accent: #3498db;
            --success: #28a745;
            --warning: #ffc107;
            --danger: #dc3545;
            --light: #ecf0f1;
            --dark: #2c3e50;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body { 
            background-color: #f5f7fa;
            color: #333;
            min-height: 100vh;
        }
        
        .header { 
            background: var(--primary); 
            color: white; 
            padding: 15px 30px; 
            display: flex; 
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 100;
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
            transition: all 0.3s;
            font-size: 16px;
            border-left: 4px solid transparent;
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
        
        .content { 
            margin-left: 250px; 
            padding: 30px; 
        }
        
        .card { 
            background: white; 
            padding: 30px; 
            margin-bottom: 30px; 
            border-radius: 10px; 
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }
        
        .card h3 {
            margin: 0;
            color: var(--primary);
            font-size: 1.5rem;
        }
        
        .filter-form {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            margin-bottom: 30px;
            padding: 20px;
            background-color: #f8f9fa;
            border-radius: 8px;
        }
        
        .filter-group {
            display: flex;
            flex-direction: column;
            flex: 1;
            min-width: 200px;
        }
        
        label {
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--primary);
        }
        
        select, input {
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 16px;
            background-color: white;
            transition: border-color 0.3s;
        }
        
        select:focus, input:focus {
            outline: none;
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.2);
        }
        
        .btn {
            padding: 12px 25px;
            background: var(--accent);
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
            height: 46px;
            min-width: 150px;
        }
        
        .btn:hover {
            background: #2980b9;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .btn i {
            margin-right: 8px;
        }
        
        .btn-export {
            background: var(--success);
        }
        
        .btn-export:hover {
            background: #219d55;
        }
        
        .stats { 
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 25px; 
            margin-bottom: 30px;
        }
        
        .stat-card { 
            background: white; 
            padding: 25px; 
            border-radius: 8px; 
            box-shadow: 0 3px 10px rgba(0,0,0,0.08);
            position: relative;
            overflow: hidden;
            text-align: center;
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 5px;
            height: 100%;
            background: var(--accent);
        }
        
        .stat-card h3 {
            margin-top: 0;
            color: #7f8c8d;
            font-size: 16px;
            margin-bottom: 10px;
        }
        
        .stat-card p {
            font-size: 32px;
            font-weight: bold;
            margin: 10px 0 5px;
            color: var(--primary);
        }
        
        .stat-card.total-days::before { background: var(--dark); }
        .stat-card.present-days::before { background: var(--success); }
        .stat-card.absent-days::before { background: var(--danger); }
        .stat-card.late-days::before { background: var(--warning); }
        
        table { 
            width: 100%; 
            border-collapse: collapse;
            font-size: 15px;
        }
        
        th, td { 
            padding: 15px; 
            text-align: left; 
            border-bottom: 1px solid #eee; 
        }
        
        th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: var(--primary);
        }
        
        tr:hover {
            background-color: rgba(52, 152, 219, 0.05);
        }
        
        .chart-container {
            height: 350px;
            margin-top: 30px;
        }
        
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 14px;
            display: inline-block;
            min-width: 70px;
            text-align: center;
            font-weight: 600;
        }
        
        .present { background-color: #d4edda; color: #155724; }
        .late { background-color: #fff3cd; color: #856404; }
        .absent { background-color: #f8d7da; color: #721c24; }
        
        .attendance-rate {
            font-weight: bold;
            color: var(--primary);
        }
        
        .high-rate { color: var(--success); }
        .medium-rate { color: var(--warning); }
        .low-rate { color: var(--danger); }
        
        @media (max-width: 768px) {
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
                padding: 15px;
            }
            .filter-form {
                flex-direction: column;
            }
            .filter-group {
                width: 100%;
            }
        }
        
        .report-title {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }
        
        .report-title h2 {
            margin: 0;
            color: var(--primary);
            font-size: 24px;
        }
        
        .report-info {
            color: #7f8c8d;
            font-size: 16px;
        }
        
        .page-title {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }
        
        .page-title h2 {
            margin: 0;
            color: var(--primary);
            font-size: 28px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .calendar-icon {
            background: var(--accent);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
    </style>
</head>
<body>
    <div class="header">
        <h2><i class="fas fa-calendar-alt"></i> Monthly Summary</h2>
        <div>
            <span style="margin-right: 20px; font-weight: 500;">
                <i class="fas fa-user"></i> <?= htmlspecialchars($_SESSION['username']) ?>
            </span>
            <a href="logout.php" class="btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </div>
    
    <div class="sidebar">
        <a href="admin_dashboard.php">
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
        <a href="monthly_summary.php" class="active">
            <i class="fas fa-calendar-alt"></i>
            <span>Monthly Summary</span>
        </a>
    </div>
    
    <div class="content">
        <div class="page-title">
            <h2>
                <div class="calendar-icon">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                Monthly Attendance Summary
            </h2>
        </div>
        
        <div class="card">
            <div class="report-title">
                <h2>Attendance Overview</h2>
                <div class="report-info">
                    Year: <?= $year ?> | Employee: <?= $employee_name ?>
                </div>
            </div>
            
            <form method="get" class="filter-form">
                <div class="filter-group">
                    <label for="year">Year</label>
                    <select id="year" name="year">
                        <?php while ($year_row = $years->fetch_assoc()): ?>
                        <option value="<?= $year_row['year'] ?>" <?= $year_row['year'] == $year ? 'selected' : '' ?>>
                            <?= $year_row['year'] ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label for="user_id">Employee</label>
                    <select id="user_id" name="user_id">
                        <option value="0">All Employees</option>
                        <?php while ($employee = $employees->fetch_assoc()): ?>
                        <option value="<?= $employee['id'] ?>" <?= $user_id == $employee['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($employee['username']) ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="filter-group" style="justify-content: flex-end; min-width: auto;">
                    <button type="submit" class="btn">
                        <i class="fas fa-search"></i> Generate Report
                    </button>
                </div>
                
                <div class="filter-group" style="justify-content: flex-end; min-width: auto;">
                    <button type="submit" formaction="export_summary.php" class="btn btn-export">
                        <i class="fas fa-download"></i> Export to CSV
                    </button>
                </div>
            </form>
            
            <div class="stats">
                <div class="stat-card total-days">
                    <h3>Total Working Days</h3>
                    <p><?= $totals['working_days'] ?></p>
                </div>
                <div class="stat-card present-days">
                    <h3>Total Present</h3>
                    <p><?= $totals['present_days'] ?></p>
                </div>
                <div class="stat-card absent-days">
                    <h3>Total Absent</h3>
                    <p><?= $totals['absent_days'] ?></p>
                </div>
                <div class="stat-card late-days">
                    <h3>Total Late</h3>
                    <p><?= $totals['late_days'] ?></p>
                </div>
            </div>
            
            <div class="chart-container">
                <canvas id="attendanceChart"></canvas>
            </div>
            
            <div class="table-container" style="overflow-x: auto;">
                <table>
                    <thead>
                        <tr>
                            <th>Month</th>
                            <th>Working Days</th>
                            <th>Present</th>
                            <th>Absent</th>
                            <th>Late</th>
                            <!-- <th>Attendance Rate</th> -->
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $summary_result->data_seek(0); // Reset pointer
                        while ($row = $summary_result->fetch_assoc()): 
                            $month_name = date('F', mktime(0, 0, 0, $row['month'], 1));
                            $attendance_rate = $row['working_days'] > 0 ? 
                                round(($row['present_days'] / $row['working_days']) * 100, 2) : 0;
                                
                            $rate_class = 'attendance-rate ';
                            if ($attendance_rate >= 90) $rate_class .= 'high-rate';
                            elseif ($attendance_rate >= 75) $rate_class .= 'medium-rate';
                            else $rate_class .= 'low-rate';
                        ?>
                        <tr>
                            <td><?= $month_name ?></td>
                            <td><?= $row['working_days'] ?></td>
                            <td><span class="status-badge present"><?= $row['present_days'] ?></span></td>
                            <td><span class="status-badge absent"><?= $row['absent_days'] ?></span></td>
                            <td><span class="status-badge late"><?= $row['late_days'] ?></span></td>
                            <!-- <td><span class="<?= $rate_class ?>"><?= $attendance_rate ?>%</span></td> -->
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            
            <div class="chart-container">
                <canvas id="attendancePieChart"></canvas>
            </div>
        </div>
    </div>

    <script>
        // Line Chart
        const ctx = document.getElementById('attendanceChart').getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?= json_encode($months) ?>,
                datasets: [
                    {
                        label: 'Present Days',
                        data: <?= json_encode($present_data) ?>,
                        borderColor: '#28a745',
                        backgroundColor: 'rgba(40, 167, 69, 0.1)',
                        fill: true,
                        tension: 0.4
                    },
                    {
                        label: 'Absent Days',
                        data: <?= json_encode($absent_data) ?>,
                        borderColor: '#dc3545',
                        backgroundColor: 'rgba(220, 53, 69, 0.1)',
                        fill: true,
                        tension: 0.4
                    },
                    {
                        label: 'Late Days',
                        data: <?= json_encode($late_data) ?>,
                        borderColor: '#ffc107',
                        backgroundColor: 'rgba(255, 193, 7, 0.1)',
                        fill: true,
                        tension: 0.4
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    title: {
                        display: true,
                        text: 'Monthly Attendance Overview - <?= $year ?>',
                        font: { size: 16 }
                    },
                    legend: { position: 'top' }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: { display: true, text: 'Number of Days' },
                        grid: { color: 'rgba(0,0,0,0.05)' }
                    },
                    x: { grid: { display: false } }
                }
            }
        });

        // Pie Chart
        const pieCtx = document.getElementById('attendancePieChart').getContext('2d');
        new Chart(pieCtx, {
            type: 'pie',
            data: {
                labels: ['Present', 'Absent', 'Late'],
                datasets: [{
                    data: [
                        <?= $totals['present_days'] ?>,
                        <?= $totals['absent_days'] ?>,
                        <?= $totals['late_days'] ?>
                    ],
                    backgroundColor: ['#28a745', '#dc3545', '#ffc107'],
                    borderColor: ['#218838', '#bd2130', '#d39e00'],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { position: 'bottom' },
                    title: {
                        display: true,
                        text: 'Total Attendance Distribution - <?= $year ?>'
                    }
                }
            }
        });
    </script>
</body>
</html>