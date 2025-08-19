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
if (!$stmt) {
    die("Error preparing user query: " . $db->error);
}
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

// Handle form submission
$success_message = '';
$error_message = '';
$is_permission = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $leave_type = $_POST['leave_type'] ?? '';
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $reason = $_POST['reason'] ?? '';
    $contact = $_POST['contact'] ?? '';
    $permission_hours = $_POST['permission_hours'] ?? 0;
    
    // Check if this is a permission request
    $is_permission = ($leave_type === 'Permission');
    
    // Validate required fields
    if (empty($leave_type) || empty($reason) || empty($contact)) {
        $error_message = "Please fill all required fields";
    } elseif (!$is_permission && (empty($start_date) || empty($end_date))) {
        $error_message = "Please select leave dates";
    } elseif ($is_permission && empty($start_date)) {
        $error_message = "Please select permission date";
    } elseif (!$is_permission && strtotime($start_date) > strtotime($end_date)) {
        $error_message = "End date must be after start date";
    } else {
        // Calculate days/hours based on leave type
        if ($is_permission) {
            $days = 0; // Permissions don't count against leave balance
            $permission_hours = max(1, min(8, intval($permission_hours))); // Ensure between 1-8 hours
            $end_date = $start_date; // Permission is for single day
        } else {
            // Calculate days difference for regular leave
            $start = new DateTime($start_date);
            $end = new DateTime($end_date);
            $interval = $start->diff($end);
            $days = $interval->days + 1; // Inclusive of both dates
            $permission_hours = 0;
        }
        
        // Check leave balance (only for non-permission requests)
        if (!$is_permission) {
            $leave_balance = getLeaveBalance($db, $user_id);
            if ($days > $leave_balance) {
                $error_message = "You don't have enough leave balance (Available: $leave_balance days)";
            }
        }
        
        // Check permission balance (only for permission requests)
        if ($is_permission) {
            $permission_balance = getPermissionBalance($db, $user_id);
            if ($permission_hours > $permission_balance) {
                $error_message = "You don't have enough permission balance (Available: $permission_balance hours)";
            }
        }
        
        if (empty($error_message)) {
            // Insert into leave_requests table
            $stmt = $db->prepare("INSERT INTO leave_requests 
                                 (user_id, leave_type, start_date, end_date, days, reason, contact, status, permission_hours) 
                                 VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending', ?)");
            
            if (!$stmt) {
                die("Error preparing statement: " . $db->error);
            }
            
            $stmt->bind_param("isssissi", $user_id, $leave_type, $start_date, $end_date, $days, $reason, $contact, $permission_hours);
            
            if ($stmt->execute()) {
                $success_message = "Request submitted successfully!";
                $_POST = array(); // Clear form
            } else {
                $error_message = "Error submitting request: " . $stmt->error;
            }
            $stmt->close();
        }
    }
}

// Function to get leave balance
function getLeaveBalance($db, $user_id) {
    // Get global leave settings
    $stmt = $db->prepare("SELECT total_leaves FROM global_leave_settings 
                          WHERE month_year = ? 
                          ORDER BY id DESC LIMIT 1");
    $current_month = date('Y-m');
    $stmt->bind_param("s", $current_month);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $leave_balance = 0;
    if ($result->num_rows > 0) {
        $settings = $result->fetch_assoc();
        $leave_balance = $settings['total_leaves'] ?? 0;
    }
    $stmt->close();
    
    // Subtract taken leaves
    $stmt = $db->prepare("SELECT SUM(days) as taken FROM leave_requests 
                          WHERE user_id = ? AND status = 'Approved' 
                          AND leave_type != 'Permission'
                          AND MONTH(start_date) = MONTH(CURDATE()) 
                          AND YEAR(start_date) = YEAR(CURDATE())");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $leave_balance = max(0, $leave_balance - ($row['taken'] ?? 0));
    }
    $stmt->close();
    
    return $leave_balance;
}
function getSickLeaveBalance($db, $user_id) {
    // Get global sick leave settings
    $stmt = $db->prepare("SELECT total_sick_leaves FROM global_leave_settings 
                          WHERE month_year = ? 
                          ORDER BY id DESC LIMIT 1");
    if (!$stmt) {
        die("Error preparing sick leave balance query: " . $db->error);
    }
    
    $current_month = date('Y-m');
    $stmt->bind_param("s", $current_month);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $sick_leave_balance = 0;
    if ($result->num_rows > 0) {
        $settings = $result->fetch_assoc();
        $sick_leave_balance = $settings['total_sick_leaves'] ?? 0;
    }
    $stmt->close();
    
    // Subtract taken sick leaves
    $stmt = $db->prepare("SELECT SUM(days) as taken FROM leave_requests 
                          WHERE user_id = ? AND status = 'Approved' 
                          AND leave_type = 'Sick Leave'
                          AND MONTH(start_date) = MONTH(CURDATE()) 
                          AND YEAR(start_date) = YEAR(CURDATE())");
    if (!$stmt) {
        die("Error preparing taken sick leaves query: " . $db->error);
    }
    
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $sick_leave_balance = max(0, $sick_leave_balance - ($row['taken'] ?? 0));
    }
    $stmt->close();
    
    return $sick_leave_balance;
}
// Function to get permission balance
function getPermissionBalance($db, $user_id) {
    // Get global permission settings
    $stmt = $db->prepare("SELECT total_permissions FROM global_leave_settings 
                          WHERE month_year = ? 
                          ORDER BY id DESC LIMIT 1");
    if (!$stmt) {
        die("Error preparing permission balance query: " . $db->error);
    }
    
    $current_month = date('Y-m');
    $stmt->bind_param("s", $current_month);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $permission_balance = 0;
    if ($result->num_rows > 0) {
        $settings = $result->fetch_assoc();
        $permission_balance = $settings['total_permissions'] ?? 0;
    }
    $stmt->close();
    
    // Subtract taken permissions
    $stmt = $db->prepare("SELECT SUM(permission_hours) as taken FROM leave_requests 
                          WHERE user_id = ? AND status = 'Approved' 
                          AND leave_type = 'Permission'
                          AND MONTH(start_date) = MONTH(CURDATE()) 
                          AND YEAR(start_date) = YEAR(CURDATE())");
    if (!$stmt) {
        die("Error preparing taken permissions query: " . $db->error);
    }
    
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $permission_balance = max(0, $permission_balance - ($row['taken'] ?? 0));
    }
    $stmt->close();
    
    return $permission_balance;
}

// Get balances for display
$leave_balance = getLeaveBalance($db, $user_id);
$permission_balance = getPermissionBalance($db, $user_id);
$sick_leave_balance = getSickLeaveBalance($db, $user_id);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave/Permission Request | Employee Dashboard</title>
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
        
        /* Balance cards container */
        .balance-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }
        
        /* Balance card styles */
        .balance-card {
            background: var(--card-bg);
            border-radius: var(--border-radius);
            padding: 20px;
            box-shadow: var(--shadow);
            text-align: center;
        }
        
        .balance-card h3 {
            color: var(--text-light);
            font-size: 1rem;
            margin-bottom: 10px;
        }
        
        .balance-card .value {
            font-size: 2.5rem;
            font-weight: 700;
            margin: 10px 0;
        }
        
        .leave-balance .value {
            color: var(--accent);
        }
        
        .permission-balance .value {
            color: var(--secondary);
        }
        
        /* Form card */
        .form-card {
            background: var(--card-bg);
            border-radius: var(--border-radius);
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: var(--shadow);
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--primary);
        }
        
        .form-group .required {
            color: var(--danger);
        }
        
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: var(--border-radius);
            font-size: 16px;
            background-color: #f9f9f9;
        }
        
        textarea.form-control {
            min-height: 120px;
            resize: vertical;
        }
        
        select.form-control {
            appearance: none;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 10px center;
            background-size: 1em;
        }
        
        .form-row {
            display: flex;
            gap: 20px;
        }
        
        .form-row .form-group {
            flex: 1;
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
        }
        
        .btn:hover {
            opacity: 0.9;
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }
        
        .btn-success {
            background: var(--accent);
        }
        
        /* Alerts */
        .alert {
            padding: 15px;
            border-radius: var(--border-radius);
            margin-bottom: 20px;
            font-weight: 500;
        }
        
        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-danger {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        /* Permission hours field (hidden by default) */
        #permission-hours-group {
            display: none;
        }
           .sick-leave-balance .value {
            color: #9c27b0; /* Purple color for sick leave */
        }
        
        /* Update balance container to fit 3 cards */
        .balance-container {
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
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
            
            .form-row {
                flex-direction: column;
                gap: 0;
            }
            
            .balance-container {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 576px) {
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
        <a href="leave_request.php" class="active">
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
    </div>
    
    <!-- Main Content -->
    <div class="content">
        <div class="page-header">
            <h1>Leave/Permission Request</h1>
        </div>
        
        <!-- Display messages -->
        <?php if ($success_message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?= $success_message ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?= $error_message ?>
            </div>
        <?php endif; ?>
        
        <div class="balance-container">
        <div class="balance-card leave-balance">
            <h3>Your Annual Leave Balance</h3>
            <div class="value"><?= $leave_balance ?> days</div>
            <p>This month's available leave days</p>
        </div>
        
        <div class="balance-card sick-leave-balance">
            <h3>Your Sick Leave Balance</h3>
            <div class="value"><?= $sick_leave_balance ?> days</div>
            <p>This month's available sick days</p>
        </div>
        
        <div class="balance-card permission-balance">
            <h3>Your Permission Hours</h3>
            <div class="value"><?= $permission_balance ?> hours</div>
            <p>This month's available permission hours</p>
        </div>
    </div>
        
        <!-- Request Form -->
        <div class="form-card">
            <form method="POST" id="request-form">
                <div class="form-group">
                    <label for="leave_type">Request Type <span class="required">*</span></label>
                    <select class="form-control" id="leave_type" name="leave_type" required>
                        <option value="">Select Request Type</option>
                        <option value="Annual Leave" <?= isset($_POST['leave_type']) && $_POST['leave_type'] == 'Annual Leave' ? 'selected' : '' ?>>Annual Leave</option>
                        <option value="Sick Leave" <?= isset($_POST['leave_type']) && $_POST['leave_type'] == 'Sick Leave' ? 'selected' : '' ?>>Sick Leave</option>
                        <option value="Personal Leave" <?= isset($_POST['leave_type']) && $_POST['leave_type'] == 'Personal Leave' ? 'selected' : '' ?>>Personal Leave</option>
                        <option value="Maternity/Paternity" <?= isset($_POST['leave_type']) && $_POST['leave_type'] == 'Maternity/Paternity' ? 'selected' : '' ?>>Maternity/Paternity</option>
                        <option value="Permission" <?= isset($_POST['leave_type']) && $_POST['leave_type'] == 'Permission' ? 'selected' : '' ?>>Permission (Short Leave)</option>
                    </select>
                </div>
                
                <div class="form-row">
                    <div class="form-group" id="start-date-group">
                        <label for="start_date">Start Date <span class="required">*</span></label>
                        <input type="date" class="form-control" id="start_date" name="start_date" 
                               value="<?= $_POST['start_date'] ?? '' ?>" required
                               min="<?= date('Y-m-d') ?>">
                    </div>
                    
                    <div class="form-group" id="end-date-group">
                        <label for="end_date">End Date <span class="required">*</span></label>
                        <input type="date" class="form-control" id="end_date" name="end_date" 
                               value="<?= $_POST['end_date'] ?? '' ?>" required
                               min="<?= date('Y-m-d') ?>">
                    </div>
                </div>
                
                <div class="form-group" id="permission-hours-group">
                    <label for="permission_hours">Hours Needed <span class="required">*</span></label>
                    <input type="number" class="form-control" id="permission_hours" name="permission_hours" 
                           min="1" max="8" step="0.5" value="<?= $_POST['permission_hours'] ?? 1 ?>">
                    <small class="text-muted">Maximum 8 hours per permission request</small>
                </div>
                
                <div class="form-group">
                    <label for="contact">Contact Number <span class="required">*</span></label>
                    <input type="tel" class="form-control" id="contact" name="contact" 
                           value="<?= $_POST['contact'] ?? '' ?>" required
                           pattern="[0-9]{10}" title="10 digit phone number">
                </div>
                
                <div class="form-group">
                    <label for="reason">Reason <span class="required">*</span></label>
                    <textarea class="form-control" id="reason" name="reason" required><?= $_POST['reason'] ?? '' ?></textarea>
                </div>
                
                <div class="form-group">
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-paper-plane"></i> Submit Request
                    </button>
                </div>
            </form>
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
        
        // Toggle form fields based on request type
        const leaveTypeSelect = document.getElementById('leave_type');
        const endDateGroup = document.getElementById('end-date-group');
        const permissionHoursGroup = document.getElementById('permission-hours-group');
        
        function updateFormFields() {
            const isPermission = (leaveTypeSelect.value === 'Permission');
            
            if (isPermission) {
                endDateGroup.style.display = 'none';
                permissionHoursGroup.style.display = 'block';
                document.getElementById('end_date').value = document.getElementById('start_date').value;
            } else {
                endDateGroup.style.display = 'block';
                permissionHoursGroup.style.display = 'none';
                document.getElementById('permission_hours').value = '1';
            }
        }
        
        // Initialize form fields
        updateFormFields();
        
        // Add event listener for leave type change
        leaveTypeSelect.addEventListener('change', updateFormFields);
        
        // Set minimum end date based on start date
        document.getElementById('start_date').addEventListener('change', function() {
            const endDate = document.getElementById('end_date');
            endDate.min = this.value;
            
            // If end date is before start date, reset it
            if (endDate.value && endDate.value < this.value) {
                endDate.value = this.value;
            }
            
            // For permission requests, set end date same as start date
            if (leaveTypeSelect.value === 'Permission') {
                endDate.value = this.value;
            }
        });
    </script>
</body>
</html>