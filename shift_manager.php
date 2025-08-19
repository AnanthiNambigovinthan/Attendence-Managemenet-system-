<?php
session_start();
require_once __DIR__ . '/init.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Include PHPMailer for email functionality
require __DIR__ . '/PHPMailer-master/src/Exception.php';
require __DIR__ . '/PHPMailer-master/src/PHPMailer.php';
require __DIR__ . '/PHPMailer-master/src/SMTP.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Function to send emails
function send_email($to, $subject, $body) {
    $mail = new PHPMailer(true);
    
    try {
        // SMTP configuration
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'aarthiignatius@gmail.com';
        $mail->Password   = 'Kjen xpop dhnq uxvw';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        
        $mail->setFrom('admin@attendance-system.com', 'Shift Manager');
        $mail->addAddress($to);
        
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Mailer Error: " . $mail->ErrorInfo);
        return false;
    }
}

// Handle form submissions
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_shift'])) {
        $name = trim($_POST['name']);
        $start_time = $_POST['start_time'];
        $end_time = $_POST['end_time'];
        $description = trim($_POST['description']);
        
        $stmt = $db->prepare("INSERT INTO shift_types (name, start_time, end_time, description) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $name, $start_time, $end_time, $description);
        
        if ($stmt->execute()) {
            $success = "Shift type added successfully!";
        } else {
            $error = "Error adding shift: " . $db->error;
        }
    }
    elseif (isset($_POST['update_shift'])) {
        $id = $_POST['id'];
        $name = trim($_POST['name']);
        $start_time = $_POST['start_time'];
        $end_time = $_POST['end_time'];
        $description = trim($_POST['description']);
        
        $stmt = $db->prepare("UPDATE shift_types SET name=?, start_time=?, end_time=?, description=? WHERE id=?");
        $stmt->bind_param("ssssi", $name, $start_time, $end_time, $description, $id);
        
        if ($stmt->execute()) {
            $success = "Shift updated successfully!";
        } else {
            $error = "Error updating shift: " . $db->error;
        }
    }
    elseif (isset($_POST['delete_shift'])) {
        $id = $_POST['id'];
        
        // Check if shift is assigned to any employee
        $check_stmt = $db->prepare("SELECT COUNT(*) AS assignment_count FROM employee_shifts WHERE shift_type_id = ?");
        $check_stmt->bind_param("i", $id);
        $check_stmt->execute();
        $result = $check_stmt->get_result();
        $row = $result->fetch_assoc();
        
        if ($row['assignment_count'] > 0) {
            $error = "Cannot delete shift - it is assigned to employees.";
        } else {
            $stmt = $db->prepare("DELETE FROM shift_types WHERE id = ?");
            $stmt->bind_param("i", $id);
            
            if ($stmt->execute()) {
                $success = "Shift deleted successfully!";
            } else {
                $error = "Error deleting shift: " . $db->error;
            }
        }
    }
    elseif (isset($_POST['assign_shift'])) {
        $user_ids = $_POST['user_ids'];
        $shift_type_id = $_POST['shift_type_id'];
        $effective_date = $_POST['effective_date'];
        
        // Get shift details for email
        $shift_stmt = $db->prepare("SELECT name, start_time, end_time FROM shift_types WHERE id = ?");
        $shift_stmt->bind_param("i", $shift_type_id);
        $shift_stmt->execute();
        $shift_result = $shift_stmt->get_result();
        $shift_data = $shift_result->fetch_assoc();
        
        $success_count = 0;
        $email_success = true;
        
        // ... Inside the assign_shift handler ...

foreach ($user_ids as $user_id) {
    // Check if assignment already exists
    $check_stmt = $db->prepare("SELECT id FROM employee_shifts WHERE user_id = ? AND shift_type_id = ? AND effective_date = ?");
    $check_stmt->bind_param("iis", $user_id, $shift_type_id, $effective_date);
    $check_stmt->execute();
    
    if ($check_stmt->get_result()->num_rows == 0) {
        // Deactivate all previous shifts for this employee
        $deactivate_stmt = $db->prepare("UPDATE employee_shifts SET is_current = 0 WHERE user_id = ?");
        $deactivate_stmt->bind_param("i", $user_id);
        $deactivate_stmt->execute();
        
        // Insert new assignment as active
        $is_current = 1;
        $stmt = $db->prepare("INSERT INTO employee_shifts (user_id, shift_type_id, effective_date, is_current) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("iisi", $user_id, $shift_type_id, $effective_date, $is_current);
        
        if ($stmt->execute()) {
            $success_count++;
                    // Get user details for email
                    $user_stmt = $db->prepare("SELECT username, email FROM users WHERE id = ?");
                    $user_stmt->bind_param("i", $user_id);
                    $user_stmt->execute();
                    $user_result = $user_stmt->get_result();
                    $user_data = $user_result->fetch_assoc();
                    
                    if ($user_data && $user_data['email']) {
                        // Prepare email content
                        $subject = "New Shift Assignment";
                        $body = "<h2>Shift Assignment Notification</h2>";
                        $body .= "<p>Hello " . htmlspecialchars($user_data['username']) . ",</p>";
                        $body .= "<p>Your shift schedule has been updated:</p>";
                        $body .= "<div style='background:#f8f9fa; padding:15px; border-radius:8px;'>";
                        $body .= "<p><strong>Shift Name:</strong> " . htmlspecialchars($shift_data['name']) . "</p>";
                        $body .= "<p><strong>Shift Time:</strong> " . date('h:i A', strtotime($shift_data['start_time'])) . " - " . date('h:i A', strtotime($shift_data['end_time'])) . "</p>";
                        $body .= "<p><strong>Effective Date:</strong> " . $effective_date . "</p>";
                        $body .= "</div>";
                        $body .= "<p>Please make sure to arrive on time for your shift.</p>";
                        $body .= "<p>Best regards,<br>Shift Management Team</p>";
                        
                        // Send email
                        if (!send_email($user_data['email'], $subject, $body)) {
                            $email_success = false;
                        }
                    }
                }
            }
        }
        
        if ($success_count > 0) {
            $success = "Shift assigned to $success_count employees!";
            if (!$email_success) {
                $success .= " But some emails failed to send.";
            }
        } else {
            $error = "No new assignments made. Employees may already have this shift assigned.";
        }
    }
    elseif (isset($_POST['toggle_shift_status'])) {
        // FIXED: Added the missing toggle_shift_status handler
        $id = $_POST['id'];
        $current_status = $_POST['current_status'] ? 0 : 1;  // Toggle the status
        
        $stmt = $db->prepare("UPDATE shift_types SET is_active = ? WHERE id = ?");
        $stmt->bind_param("ii", $current_status, $id);
        
        if ($stmt->execute()) {
            $success = "Shift status updated!";
        } else {
            $error = "Error updating status: " . $db->error;
        }
    }
}

$shift_types = $db->query("SELECT * FROM shift_types ORDER BY name");
$employees = $db->query("SELECT id, username, email FROM users WHERE role='employee' ORDER BY username");
$current_assignments = $db->query("SELECT es.*, u.username, st.name as shift_name, 
                                  st.start_time, st.end_time
                                 FROM employee_shifts es
                                 JOIN users u ON es.user_id = u.id
                                 JOIN shift_types st ON es.shift_type_id = st.id
                                 ORDER BY es.effective_date DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shift Management | Admin Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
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
            margin-left: 290px;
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
        
        .alert {
            padding: 15px;
            margin-bottom: 25px;
            border-radius: 6px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border-left: 4px solid #28a745;
        }
        
        .alert-danger {
            background-color: #f8d7da;
            color: #721c24;
            border-left: 4px solid #dc3545;
        }
        
        .form-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 30px;
            margin-bottom: 30px;
        }
        
        .form-section {
            background: #f8f9fa;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.05);
        }
        
        .form-section h4 {
            margin-top: 0;
            margin-bottom: 20px;
            color: var(--primary);
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 500;
            color: var(--secondary);
        }
        
        .form-group input, 
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 14px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 16px;
            transition: all 0.3s;
        }
        
        .form-group input:focus, 
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--accent);
            box-shadow: 0 0 0 4px rgba(52, 152, 219, 0.2);
        }
        
        .btn {
            padding: 14px 24px;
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
            gap: 8px;
            transition: all 0.3s;
        }
        
        .btn:hover {
            opacity: 0.9;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .btn-success {
            background: var(--success);
        }
        
        .btn-warning {
            background: var(--warning);
        }
        
        .btn-danger {
            background: var(--danger);
        }
        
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
        
        .status-badge {
            padding: 7px 14px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 500;
            display: inline-block;
        }
        
        .status-active { 
            background-color: #d4edda; 
            color: #155724; 
        }
        
        .status-inactive { 
            background-color: #f8d7da; 
            color: #721c24; 
        }
        
        .shift-card {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            padding: 20px;
            margin-bottom: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all 0.3s;
        }
        
        .shift-card:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transform: translateY(-2px);
        }
        
        .shift-info h4 {
            margin: 0 0 5px 0;
            color: var(--primary);
        }
        
        .shift-time {
            font-size: 14px;
            color: #7f8c8d;
        }
        
        .employee-select-container {
            max-height: 300px;
            overflow-y: auto;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 15px;
            background: white;
            margin-bottom: 20px;
        }
        
        .employee-item {
            padding: 12px;
            border-bottom: 1px solid #eee;
            display: flex;
            align-items: center;
            gap: 12px;
            transition: all 0.2s;
        }
        
        .employee-item:hover {
            background-color: #f0f7ff;
        }
        
        .employee-item:last-child {
            border-bottom: none;
        }
        
        .employee-item input[type="checkbox"] {
            width: 20px;
            height: 20px;
        }
        
        .employee-email {
            font-size: 13px;
            color: #7f8c8d;
        }
        
        .action-btns {
            display: flex;
            gap: 12px;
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
                padding: 20px;
            }
            .form-container {
                grid-template-columns: 1fr;
            }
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
        
        .shift-icon {
            background: var(--accent);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        
        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 10px;
            width: 500px;
            max-width: 90%;
            box-shadow: 0 5px 20px rgba(0,0,0,0.2);
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }
        
        .close-modal {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #777;
        }
        
        .action-btns {
            display: flex;
            gap: 12px;
        }
    </style>
</head>
<body>
    <div class="header">
        <h2><i class="fas fa-sync-alt"></i> Shift Management</h2>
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
        <a href="shift_manager.php" class="active">
            <i class="fas fa-sync-alt"></i>
            <span>Shift Management</span>
        </a>
        <a href="monthly_summary.php">
            <i class="fas fa-calendar-alt"></i>
            <span>Monthly Summary</span>
        </a>
    </div>
    
    <div class="content">
        <div class="page-title">
            <h2>
                <div class="shift-icon">
                    <i class="fas fa-sync-alt"></i>
                </div>
                Shift Management System
            </h2>
        </div>
        
        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?= $success ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?= $error ?>
            </div>
        <?php endif; ?>
        
        <div class="form-container">
            <div class="form-section">
                <h4><i class="fas fa-plus-circle"></i> Create New Shift Type</h4>
                <form method="post">
                    <div class="form-group">
                        <label for="shift-name">Shift Name</label>
                        <input type="text" id="shift-name" name="name" required placeholder="e.g., Morning Shift">
                    </div>
                    
                    <div class="form-group">
                        <label for="start-time">Start Time</label>
                        <input type="time" id="start-time" name="start_time" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="end-time">End Time</label>
                        <input type="time" id="end-time" name="end_time" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" rows="3" placeholder="Shift details or notes"></textarea>
                    </div>
                    
                    <button type="submit" name="add_shift" class="btn">
                        <i class="fas fa-plus"></i> Add Shift Type
                    </button>
                </form>
            </div>
            
            <div class="form-section">
                <h4><i class="fas fa-user-clock"></i> Assign Shift to Employees</h4>
                <form method="post">
                    <div class="form-group">
                        <label for="shift-type">Shift Type</label>
                        <select id="shift-type" name="shift_type_id" required>
                            <option value="">Select Shift Type</option>
                            <?php 
                            $shift_types_result = $db->query("SELECT * FROM shift_types WHERE is_active = TRUE ORDER BY name");
                            while ($shift = $shift_types_result->fetch_assoc()): ?>
                            <option value="<?= $shift['id'] ?>">
                                <?= htmlspecialchars($shift['name']) ?> 
                                (<?= date('h:i A', strtotime($shift['start_time'])) ?> - <?= date('h:i A', strtotime($shift['end_time'])) ?>)
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="effective-date">Effective Date</label>
                        <input type="date" id="effective-date" name="effective_date" required value="<?= date('Y-m-d') ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Select Employees</label>
                        <div class="employee-select-container">
                            <?php while ($employee = $employees->fetch_assoc()): ?>
                            <div class="employee-item">
                                <input type="checkbox" name="user_ids[]" value="<?= $employee['id'] ?>" id="emp-<?= $employee['id'] ?>">
                                <div>
                                    <label for="emp-<?= $employee['id'] ?>" style="cursor: pointer;">
                                        <?= htmlspecialchars($employee['username']) ?>
                                    </label>
                                    <div class="employee-email"><?= htmlspecialchars($employee['email']) ?></div>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                    
                    <button type="submit" name="assign_shift" class="btn btn-success">
                        <i class="fas fa-paper-plane"></i> Assign Shift & Notify Employees
                    </button>
                </form>
            </div>
        </div>
        
           </div>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-list"></i> Shift Types</h3>
            </div>
            
            <div class="shift-list">
                <?php while ($shift = $shift_types->fetch_assoc()): ?>
                <div class="shift-card">
                    <div class="shift-info">
                        <h4><?= htmlspecialchars($shift['name']) ?></h4>
                        <div class="shift-time">
                            <?= date('h:i A', strtotime($shift['start_time'])) ?> - <?= date('h:i A', strtotime($shift['end_time'])) ?>
                        </div>
                        <?php if ($shift['description']): ?>
                        <div class="shift-description"><?= htmlspecialchars($shift['description']) ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="shift-status">
                        <span class="status-badge <?= $shift['is_active'] ? 'status-active' : 'status-inactive' ?>">
                            <?= $shift['is_active'] ? 'Active' : 'Inactive' ?>
                        </span>
                    </div>
                    
                    <div class="action-btns">
                        <form method="post">
                            <input type="hidden" name="id" value="<?= $shift['id'] ?>">
                            <input type="hidden" name="current_status" value="<?= $shift['is_active'] ?>">
                            <button type="submit" name="toggle_shift_status" class="btn" title="<?= $shift['is_active'] ? 'Deactivate' : 'Activate' ?>">
                                <?= $shift['is_active'] ? '<i class="fas fa-toggle-off"></i>' : '<i class="fas fa-toggle-on"></i>' ?>
                            </button>
                        </form>
                        
                        <button class="btn btn-warning edit-shift" 
                                data-id="<?= $shift['id'] ?>"
                                data-name="<?= htmlspecialchars($shift['name']) ?>"
                                data-start="<?= $shift['start_time'] ?>"
                                data-end="<?= $shift['end_time'] ?>"
                                data-description="<?= htmlspecialchars($shift['description']) ?>"
                                title="Edit">
                            <i class="fas fa-edit"></i>
                        </button>
                        
                        <form method="post" onsubmit="return confirm('Are you sure you want to delete this shift? This action cannot be undone.');">
                            <input type="hidden" name="id" value="<?= $shift['id'] ?>">
                            <button type="submit" name="delete_shift" class="btn btn-danger" title="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        </div>
        
        <!-- Edit Shift Modal -->
        <div id="editModal" class="modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Edit Shift</h3>
                    <button class="close-modal">&times;</button>
                </div>
                <form method="post" id="editShiftForm">
                    <input type="hidden" name="id" id="edit-shift-id">
                    <input type="hidden" name="update_shift" value="1">
                    
                    <div class="form-group">
                        <label for="edit-shift-name">Shift Name</label>
                        <input type="text" id="edit-shift-name" name="name" required placeholder="e.g., Morning Shift">
                    </div>
                    
                    <div class="form-group">
                        <label for="edit-start-time">Start Time</label>
                        <input type="time" id="edit-start-time" name="start_time" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="edit-end-time">End Time</label>
                        <input type="time" id="edit-end-time" name="end_time" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="edit-description">Description</label>
                        <textarea id="edit-description" name="description" rows="3" placeholder="Shift details or notes"></textarea>
                    </div>
                    
                    <button type="submit" class="btn">
                        <i class="fas fa-save"></i> Update Shift
                    </button>
                    <button type="button" class="btn btn-danger close-modal">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                </form>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-calendar-check"></i> Current Shift Assignments</h3>
            </div>
            
            <table>
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Shift</th>
                        <th>Shift Hours</th>
                        <th>Effective Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($assignment = $current_assignments->fetch_assoc()): ?>
                    <tr>
                        <td><?= htmlspecialchars($assignment['username']) ?></td>
                        <td><?= htmlspecialchars($assignment['shift_name']) ?></td>
                        <td>
                            <?= date('h:i A', strtotime($assignment['start_time'])) ?> - 
                            <?= date('h:i A', strtotime($assignment['end_time'])) ?>
                        </td>
                        <td><?= $assignment['effective_date'] ?></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <script>
            
        // Edit Shift Modal Functionality
        const editButtons = document.querySelectorAll('.edit-shift');
        const editModal = document.getElementById('editModal');
        const closeModalButtons = document.querySelectorAll('.close-modal');
        
        editButtons.forEach(button => {
            button.addEventListener('click', () => {
                document.getElementById('edit-shift-id').value = button.dataset.id;
                document.getElementById('edit-shift-name').value = button.dataset.name;
                document.getElementById('edit-start-time').value = button.dataset.start;
                document.getElementById('edit-end-time').value = button.dataset.end;
                document.getElementById('edit-description').value = button.dataset.description;
                editModal.style.display = 'flex';
            });
        });
        
        closeModalButtons.forEach(button => {
            button.addEventListener('click', () => {
                editModal.style.display = 'none';
            });
        });
        
        // Close modal when clicking outside
        window.addEventListener('click', (event) => {
            if (event.target === editModal) {
                editModal.style.display = 'none';
            }
        });
        // Set default time for shift creation
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('start-time').value = '08:00';
            document.getElementById('end-time').value = '17:00';
            
            // Set today as default date
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('effective-date').value = today;
        });
    </script>
</body>
</html> 