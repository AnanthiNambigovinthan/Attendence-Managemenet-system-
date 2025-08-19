<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employee') {
    header('Location: login.php');
    exit();
}

$db = new mysqli('localhost', 'root', '', 'attendance_db');
if ($db->connect_error) {
    die("Connection failed: " . $db->connect_error);
}

// Get employee details
$user_id = $_SESSION['user_id'];
$stmt = $db->prepare("SELECT username FROM users WHERE id = ?");
if (!$stmt) {
    die("Error preparing statement: " . $db->error);
}

$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $leave_type = $_POST['leave_type'] ?? '';
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $duration = isset($_POST['duration']) ? intval($_POST['duration']) : 0;
    $reason = $db->real_escape_string($_POST['reason'] ?? '');
    $contact = $db->real_escape_string($_POST['contact'] ?? '');
    $status = 'Pending';

    if ($leave_type && $start_date && $end_date && $duration > 0 && $reason && $contact) {
        $stmt = $db->prepare("INSERT INTO leave_requests (user_id, leave_type, start_date, end_date, days, reason, contact, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssisss", $user_id, $leave_type, $start_date, $end_date, $duration, $reason, $contact, $status);

        if ($stmt->execute()) {
            echo "<script>alert('Leave application submitted successfully.'); window.location.href='leave_application.php';</script>";
        } else {
            echo "<script>alert('Failed to submit leave application.');</script>";
        }

        $stmt->close();
    } else {
        echo "<script>alert('Please fill out all fields correctly.');</script>";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave Application - Employee Dashboard</title>
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #34495e;
            --accent: #3498db;
            --success: #27ae60;
            --warning: #f39c12;
            --danger: #e74c3c;
            --light: #ecf0f1;
            --dark: #2c3e50;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            background: linear-gradient(135deg, #f5f7fa 0%, #e4e7eb 100%);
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
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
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
        }
        
        .sidebar a i {
            margin-right: 12px;
            width: 20px;
            text-align: center;
            font-size: 18px;
        }
        
        .sidebar a:hover, 
        .sidebar a.active { 
            background: var(--accent); 
            border-left: 4px solid white;
        }
        
        .content { 
            margin-left: 250px; 
            padding: 30px; 
            transition: margin-left 0.3s;
        }
        
        .welcome-bar {
            background: white;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: relative;
            overflow: hidden;
        }
        
        .welcome-bar::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 6px;
            height: 100%;
            background: var(--accent);
        }
        
        .employee-info {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--accent) 0%, #1a6ca6 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            font-weight: bold;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .employee-details h2 {
            margin: 0 0 5px 0;
            color: var(--primary);
            font-size: 24px;
        }
        
        .employee-details p {
            margin: 5px 0;
            color: #7f8c8d;
            font-size: 16px;
        }
        
        .current-date {
            text-align: right;
        }
        
        .current-date h3 {
            font-size: 22px;
            color: var(--primary);
            margin-bottom: 5px;
        }
        
        #current-time {
            font-size: 20px;
            font-weight: bold;
            color: var(--accent);
        }
        
        .stats { 
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 25px; 
            margin-bottom: 30px;
        }
        
        .stat-card { 
            background: white; 
            padding: 25px; 
            border-radius: 12px; 
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            position: relative;
            overflow: hidden;
            text-align: center;
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.1);
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 6px;
            height: 100%;
        }
        
        .stat-card h3 {
            margin-top: 0;
            color: #7f8c8d;
            font-size: 16px;
            margin-bottom: 10px;
        }
        
        .stat-card p {
            font-size: 36px;
            font-weight: bold;
            margin: 10px 0 5px;
            color: var(--primary);
        }
        
        .stat-card.casual::before { background: var(--accent); }
        .stat-card.sick::before { background: var(--success); }
        .stat-card.earned::before { background: var(--warning); }
        
        .card { 
            background: white; 
            padding: 30px; 
            margin-bottom: 30px; 
            border-radius: 12px; 
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            transition: transform 0.3s;
        }
        
        .card:hover {
            box-shadow: 0 8px 25px rgba(0,0,0,0.08);
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }
        
        .card h3 {
            margin: 0;
            color: var(--primary);
            font-size: 22px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .btn {
            padding: 14px 28px;
            background: var(--accent);
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
            box-shadow: 0 4px 8px rgba(52, 152, 219, 0.3);
        }
        
        .btn i {
            margin-right: 8px;
            font-size: 18px;
        }
        
        .btn:hover {
            background: #2980b9;
            transform: translateY(-3px);
            box-shadow: 0 6px 12px rgba(52, 152, 219, 0.4);
        }
        
        .btn-success {
            background: var(--success);
            box-shadow: 0 4px 8px rgba(39, 174, 96, 0.3);
        }
        
        .btn-success:hover {
            background: #219d55;
            box-shadow: 0 6px 12px rgba(39, 174, 96, 0.4);
        }
        
        table { 
            width: 100%; 
            border-collapse: collapse;
            font-size: 15px;
            border-radius: 8px;
            overflow: hidden;
        }
        
        th, td { 
            padding: 16px; 
            text-align: left; 
            border-bottom: 1px solid #eee; 
        }
        
        th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: var(--primary);
            text-transform: uppercase;
            font-size: 14px;
        }
        
        tr:hover {
            background-color: #f9f9f9;
        }
        
        .status-badge {
            padding: 8px 14px;
            border-radius: 20px;
            font-size: 14px;
            display: inline-block;
            min-width: 80px;
            text-align: center;
            font-weight: 600;
        }
        
        .approved { background-color: #d4edda; color: #155724; }
        .pending { background-color: #fff3cd; color: #856404; }
        .rejected { background-color: #f8d7da; color: #721c24; }
        
        .today-indicator {
            background: var(--success);
            color: white;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            margin-left: 10px;
            font-weight: bold;
        }
        
        @media (max-width: 992px) {
            .sidebar {
                width: 70px;
            }
            .sidebar a span {
                display: none;
            }
            .content {
                margin-left: 70px;
            }
        }
        
        @media (max-width: 768px) {
            .content {
                padding: 20px;
            }
            .employee-info {
                flex-direction: column;
                text-align: center;
            }
            .current-date {
                text-align: center;
                margin-top: 15px;
            }
            .welcome-bar {
                flex-direction: column;
                text-align: center;
            }
            .stats {
                grid-template-columns: 1fr;
            }
        }
        
        .form-group {
            margin-bottom: 25px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--primary);
        }
        
        .form-control {
            width: 100%;
            padding: 14px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 16px;
            transition: all 0.3s;
        }
        
        .form-control:focus {
            border-color: var(--accent);
            outline: none;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.2);
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        .notification {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .notification.success {
            background: rgba(39, 174, 96, 0.15);
            border-left: 4px solid var(--success);
            color: #155724;
        }
        
        .notification.warning {
            background: rgba(243, 156, 18, 0.15);
            border-left: 4px solid var(--warning);
            color: #856404;
        }
        
        .notification.error {
            background: rgba(231, 76, 60, 0.15);
            border-left: 4px solid var(--danger);
            color: #721c24;
        }
        
        .policy-card {
            background: var(--light);
            border-radius: 10px;
            padding: 20px;
            margin-top: 20px;
            border-left: 4px solid var(--accent);
        }
        
        .policy-card h4 {
            color: var(--primary);
            margin-bottom: 10px;
        }
        
        .policy-card ul {
            padding-left: 20px;
            margin-top: 10px;
        }
        
        .policy-card li {
            margin-bottom: 8px;
        }
        
        .menu-toggle {
            display: none;
            background: none;
            border: none;
            color: white;
            font-size: 24px;
            cursor: pointer;
        }
    </style>
</head>
<body>
    <div class="header">
        <h2>Leave Application</h2>
        <button class="menu-toggle" id="menuToggle">☰</button>
        <div>
            <span style="margin-right: 20px;"><?= htmlspecialchars($user['username']) ?></span>
            <a href="logout.php" class="btn">Logout</a>
        </div>
    </div>
    
    <div class="sidebar" id="sidebar">
        <a href="employee_dashboard.php">
            <i>📊</i>
            <span>Dashboard</span>
        </a>
        <a href="attendance_history.php">
            <i>📋</i>
            <span>Attendance History</span>
        </a>
        <a href="leave_application.php" class="active">
            <i>🏖️</i>
            <span>Apply for Leave</span>
        </a>
        <a href="profile_settings.php">
            <i>👤</i>
            <span>Profile Settings</span>
        </a>
        
    </div>
    
    <div class="content" id="content">
        <div class="welcome-bar">
            <div class="employee-info">
                <div class="avatar"><?= substr($user['username'], 0, 1) ?></div>
                <div class="employee-details">
                    <h2>Apply for Leave</h2>
                    <p>Submit your leave request for approval</p>
                </div>
            </div>
            <div class="current-date">
                <h3><?= date('l, F j, Y') ?></h3>
                <p id="current-time"><?= date('h:i:s A') ?></p>
            </div>
        </div>
        
       <!--  <div class="stats">
            <div class="stat-card casual">
                <h3>Casual Leave Balance</h3>
                <p><?= $casual_leave ?></p>
                <p style="font-size: 14px;">Max 3 consecutive days</p>
            </div>
            
            <div class="stat-card sick">
                <h3>Sick Leave Balance</h3>
                <p><?= $sick_leave ?></p>
                <p style="font-size: 14px;">Medical certificate required</p>
            </div>
            
            <div class="stat-card earned">
                <h3>Earned Leave Balance</h3>
                <p><?= $earned_leave ?></p>
                <p style="font-size: 14px;">Requires advance notice</p>
            </div>
        </div>
         -->
        <div class="card">
            <div class="card-header">
                <h3><i>📝</i> New Leave Application</h3>
            </div>
            
            
            
            <form method="POST" action="">

                <div class="form-row">
                    <div class="form-group">
                        <label for="leave_type">Leave Type</label>
                        <select class="form-control" id="leave_type" required>
                            <option value="">Select leave type</option>
                            <option value="casual">Casual Leave</option>
                            <option value="sick">Sick Leave</option>
                            <option value="earned">Earned Leave</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="duration">Duration (Days)</label>
                        <input type="number" class="form-control" id="duration" value="1" min="1" max="15" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="start_date">Start Date</label>
                        <input type="date" class="form-control" id="start_date" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="end_date">End Date</label>
                        <input type="date" class="form-control" id="end_date" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="reason">Reason for Leave</label>
                    <textarea class="form-control" id="reason" rows="4" placeholder="Please provide details for your leave request..." required></textarea>
                </div>
                
                <div class="form-group">
                    <label for="contact">Contact During Leave</label>
                    <input type="text" class="form-control" id="contact" placeholder="Phone number or email" required>
                </div>
                
                <button type="submit" class="btn btn-success" style="width: 100%;">
                    <i>📤</i> Submit Leave Application
                </button>
            </form>
            
            <div class="policy-card">
                <h4>Leave Policy Guidelines</h4>
                <ul>
                    <li>Casual leave requires at least 24 hours notice</li>
                    <li>Sick leave requires medical certificate for 3+ days</li>
                    <li>Earned leave requires 7 days advance notice</li>
                    <li>All leaves are subject to manager approval</li>
                </ul>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h3><i>🕒</i> Recent Leave History</h3>
            </div>
            
            <table>
                <thead>
                    <tr>
                        <th>Leave Type</th>
                        <th>Dates</th>
                        <th>Days</th>
                        <th>Status</th>
                        <th>Applied On</th>
                    </tr>
                </thead>
                <!-- <tbody>
                    <?php foreach ($leave_history as $leave): ?>
                        <?php
                        $status_class = strtolower($leave['status']);
                        $is_current = (date('Y-m-d') >= $leave['start_date'] && date('Y-m-d') <= $leave['end_date']);
                        ?>
                        <tr>
                            <td><?= $leave['type'] ?></td>
                            <td>
                                <?= date('M d', strtotime($leave['start_date'])) ?> - <?= date('M d', strtotime($leave['end_date'])) ?>
                                <?php if ($is_current): ?>
                                    <span class="today-indicator">Current</span>
                                <?php endif; ?>
                            </td>
                            <td><?= $leave['days'] ?></td>
                            <td><span class='status-badge <?= $status_class ?>'><?= $leave['status'] ?></span></td>
                            <td><?= date('M d, Y', strtotime($leave['applied_on'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody> -->
            </table>
        </div>
    </div>
    
    <script>
        // Update current time
        function updateTime() {
            const now = new Date();
            const timeString = now.toLocaleTimeString('en-US', {
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit'
            });
            
            document.getElementById('current-time').textContent = timeString;
        }
        
        setInterval(updateTime, 1000);
        
        // Set min date for date pickers to today
        const today = new Date().toISOString().split('T')[0];
        document.getElementById('start_date').min = today;
        document.getElementById('end_date').min = today;
        
        // Auto-set end date based on start date and duration
        document.getElementById('start_date').addEventListener('change', function() {
            const startDate = new Date(this.value);
            const duration = parseInt(document.getElementById('duration').value);
            
            if (!isNaN(startDate.getTime()) && duration > 0) {
                const endDate = new Date(startDate);
                endDate.setDate(startDate.getDate() + duration - 1);
                
                const endDateString = endDate.toISOString().split('T')[0];
                document.getElementById('end_date').value = endDateString;
            }
        });
        
        // Auto-calculate duration when dates change
        document.getElementById('end_date').addEventListener('change', function() {
            const startDate = new Date(document.getElementById('start_date').value);
            const endDate = new Date(this.value);
            
            if (!isNaN(startDate.getTime()) && !isNaN(endDate.getTime())) {
                const diffTime = Math.abs(endDate - startDate);
                const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24)) + 1;
                
                if (diffDays > 0) {
                    document.getElementById('duration').value = diffDays;
                }
            }
        });
        
        // Mobile menu toggle
        const menuToggle = document.getElementById('menuToggle');
        const sidebar = document.getElementById('sidebar');
        const content = document.getElementById('content');
        
        menuToggle.addEventListener('click', () => {
            sidebar.classList.toggle('active');
            content.classList.toggle('active');
            
            if (sidebar.classList.contains('active')) {
                sidebar.style.transform = 'translateX(0)';
                content.style.marginLeft = '250px';
            } else {
                sidebar.style.transform = 'translateX(-250px)';
                content.style.marginLeft = '0';
            }
        });
    </script>
</body>
</html>