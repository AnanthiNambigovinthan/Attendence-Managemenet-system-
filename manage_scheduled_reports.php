<?php
session_start();
require_once __DIR__ . '/db_connection.php';

// Include PHPMailer files
require __DIR__ . '/PHPMailer-master/src/Exception.php';
require __DIR__ . '/PHPMailer-master/src/PHPMailer.php';
require __DIR__ . '/PHPMailer-master/src/SMTP.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Handle form submissions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_schedule'])) {
        $report_type = $_POST['report_type'];
        $recipient = $_POST['recipient_email'];
        $user_id = !empty($_POST['user_id']) ? $_POST['user_id'] : null;
        $time = $_POST['time_to_send'];
        
        // Calculate next send date
        $next_date = date('Y-m-d');
        if ($report_type == 'weekly') {
            $next_date = date('Y-m-d', strtotime('next monday'));
        } elseif ($report_type == 'monthly') {
            $next_date = date('Y-m-d', strtotime('first day of next month'));
        }
        
        $stmt = $db->prepare("INSERT INTO scheduled_reports 
                             (report_type, recipient_email, user_id, next_send_date, time_to_send) 
                             VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("ssiss", $report_type, $recipient, $user_id, $next_date, $time);
        
        if ($stmt->execute()) {
            $message = "Report schedule added successfully!";
            $message_type = "success";
            
            // Send confirmation email
            send_email($recipient, "New Report Schedule Added", 
                "A new $report_type report schedule has been added to your account. " .
                "Reports will be sent to this email starting from $next_date at $time.");
        } else {
            $message = "Error adding schedule: " . $db->error;
            $message_type = "danger";
        }
    }
    elseif (isset($_POST['toggle_status'])) {
        $id = $_POST['id'];
        $status = $_POST['status'] ? 0 : 1;
        $new_status = $status ? 'Active' : 'Inactive';
        
        $stmt = $db->prepare("UPDATE scheduled_reports SET is_active = ? WHERE id = ?");
        $stmt->bind_param("ii", $status, $id);
        
        if ($stmt->execute()) {
            $message = "Schedule status changed to $new_status";
            $message_type = "success";
        } else {
            $message = "Error updating status: " . $db->error;
            $message_type = "danger";
        }
    }
    elseif (isset($_POST['delete'])) {
        $id = $_POST['id'];
        $stmt = $db->prepare("DELETE FROM scheduled_reports WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            $message = "Schedule deleted successfully";
            $message_type = "success";
        } else {
            $message = "Error deleting schedule: " . $db->error;
            $message_type = "danger";
        }
    }
    elseif (isset($_POST['send_test_email'])) {
        $recipient = $_POST['recipient_email'];
        $subject = "Test Email from Attendance System";
        $body = "This is a test email sent from the Attendance Management System. " .
                "If you received this, email functionality is working correctly.\n\n" .
                "Timestamp: " . date('Y-m-d H:i:s');
        
        if (send_email($recipient, $subject, $body)) {
            $message = "Test email sent successfully to $recipient";
            $message_type = "success";
        } else {
            $message = "Failed to send test email to $recipient";
            $message_type = "danger";
        }
    }
    elseif (isset($_POST['send_report_now'])) {
        $report_date = $_POST['report_date'];
        $recipient = $_POST['recipient_email'];
        $user_id = !empty($_POST['user_id']) ? $_POST['user_id'] : null;
        
        $report_content = generate_daily_report($db, $report_date, $user_id);
        $subject = "Manual Attendance Report for " . date('F j, Y', strtotime($report_date));
        
        if (send_email($recipient, $subject, $report_content)) {
            $message = "Report sent successfully to $recipient";
            $message_type = "success";
        } else {
            $message = "Failed to send report to $recipient";
            $message_type = "danger";
        }
    }
}

// Function to send emails
function send_email($to, $subject, $body) {
    $mail = new PHPMailer(true);
    
    try {
        // SMTP settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'aarthiignatius@gmail.com';
        $mail->Password   = 'Kjen xpop dhnq uxvw';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        
        // Recipients
        $mail->setFrom('admin@attendance-system.com', 'Attendance System');
        $mail->addAddress($to);
        
        // Content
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

// Function to generate daily report
function generate_daily_report($db, $report_date, $user_id = null) {
    // Query to get attendance data
    $query = "SELECT u.id, u.fullname, 
                     a.check_in, a.check_out, 
                     a.status,
                     TIMEDIFF(a.check_out, a.check_in) AS working_hours
              FROM users u
              LEFT JOIN attendance a ON a.user_id = u.id AND a.date = ?
              WHERE u.role = 'employee'";
    
    if ($user_id) {
        $query .= " AND u.id = ?";
    }
    
    $stmt = $db->prepare($query);
    
    if ($user_id) {
        $stmt->bind_param('si', $report_date, $user_id);
    } else {
        $stmt->bind_param('s', $report_date);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();

    // Start building HTML content
    $html = "<html><head><style>
        body { font-family: Arial, sans-serif; }
        h2 { color: #2c3e50; border-bottom: 2px solid #3498db; padding-bottom: 10px; }
        table { border-collapse: collapse; width: 100%; margin-top: 20px; }
        th, td { border: 1px solid #ddd; padding: 12px; text-align: left; }
        th { background-color: #3498db; color: white; }
        tr:nth-child(even) { background-color: #f9f9f9; }
        .overtime { color: #e74c3c; font-weight: bold; }
        .summary { margin-top: 30px; padding: 20px; background-color: #f8f9fa; border-radius: 8px; }
        .footer { margin-top: 30px; color: #7f8c8d; font-size: 0.9em; }
    </style></head><body>";
    
    $html .= "<h2>Daily Attendance Report: " . date('F j, Y', strtotime($report_date)) . "</h2>";
    $html .= "<table>
        <tr>
            <th>User ID</th>
            <th>Name</th>
            <th>Check-in</th>
            <th>Check-out</th>
            <th>Working Hours</th>
            <th>Overtime</th>
            <th>Status</th>
        </tr>";

    $total_employees = 0;
    $present_count = 0;
    $late_count = 0;
    $absent_count = 0;

    // If no records found
    if ($result->num_rows === 0) {
        $html .= "<tr><td colspan='7'>No attendance records found for this date.</td></tr>";
    } else {
        while ($row = $result->fetch_assoc()) {
            $total_employees++;
            
            $check_in = $row['check_in'] ? date('h:i A', strtotime($row['check_in'])) : 'N/A';
            $check_out = $row['check_out'] ? date('h:i A', strtotime($row['check_out'])) : 'N/A';
            $working_hours = $row['working_hours'] ? $row['working_hours'] : 'N/A';
            $status = $row['status'] ? $row['status'] : 'absent';
            
            // Count statuses
            if ($status == 'present') $present_count++;
            elseif ($status == 'late') $late_count++;
            else $absent_count++;
            
            // Calculate overtime
            $overtime = '';
            if ($working_hours != 'N/A') {
                $total_seconds = strtotime($working_hours) - strtotime('00:00:00');
                $standard_seconds = 8 * 3600; // 8 hours in seconds
                
                if ($total_seconds > $standard_seconds) {
                    $overtime_seconds = $total_seconds - $standard_seconds;
                    $overtime = gmdate('H:i', $overtime_seconds);
                } else {
                    $overtime = 'None';
                }
            } else {
                $overtime = 'N/A';
            }
            
            $html .= "<tr>
                <td>{$row['id']}</td>
                <td>{$row['fullname']}</td>
                <td>$check_in</td>
                <td>$check_out</td>
                <td>$working_hours</td>
                <td" . ($overtime != 'None' && $overtime != 'N/A' ? ' class="overtime"' : '') . ">$overtime</td>
                <td>{$status}</td>
            </tr>";
        }
    }
    
    $html .= "</table>";
    
    // Add summary
    $html .= "<div class='summary'>
        <h3>Summary</h3>
        <p><strong>Total Employees:</strong> $total_employees</p>
        <p><strong>Present:</strong> $present_count</p>
        <p><strong>Late Arrivals:</strong> $late_count</p>
        <p><strong>Absent:</strong> $absent_count</p>
    </div>";
    
    $html .= "<div class='footer'>
        <p>This report was generated automatically by the Attendance Management System.</p>
        <p>Date: " . date('F j, Y H:i:s') . "</p>
    </div>";
    
    $html .= "</body></html>";
    return $html;
}

// Get all scheduled reports
$reports = $db->query("SELECT sr.*, u.username 
                      FROM scheduled_reports sr
                      LEFT JOIN users u ON sr.user_id = u.id
                      ORDER BY next_send_date");

// Get employees for dropdown
$employees = $db->query("SELECT id, username FROM users WHERE role='employee'");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Scheduled Reports</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #34495e;
            --accent: #3498db;
            --success: #27ae60;
            --warning: #f39c12;
            --danger: #e74c3c;
            --light: #f8f9fa;
            --dark: #212529;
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
        
        .btn {
            padding: 10px 18px;
            background: var(--accent);
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 15px;
            font-weight: 500;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
        }
        
        .btn:hover {
            opacity: 0.9;
            transform: translateY(-2px);
        }
        
        .btn-sm {
            padding: 8px 14px;
            font-size: 14px;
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
        
        .btn-outline {
            background: transparent;
            border: 1px solid var(--accent);
            color: var(--accent);
        }
        
        .form-group {
            margin-bottom: 25px;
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
        
        .action-btns {
            display: flex;
            gap: 12px;
        }
        
        .action-btns form {
            display: inline;
        }
        
        .report-form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
        }
        
        .email-test-box {
            background: #e9f7fe;
            padding: 25px;
            border-radius: 8px;
            margin-top: 30px;
            border-left: 4px solid var(--accent);
        }
        
        .email-test-box h4 {
            margin-bottom: 15px;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .email-test-form {
            display: flex;
            gap: 15px;
        }
        
        .email-test-form input {
            flex: 1;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 16px;
        }
        
        .send-report-box {
            background: #e6f7ee;
            padding: 25px;
            border-radius: 8px;
            margin-top: 30px;
            border-left: 4px solid var(--success);
        }
        
        .send-report-box h4 {
            margin-bottom: 15px;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .send-report-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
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
            .action-btns {
                flex-direction: column;
                gap: 8px;
            }
            .report-form-grid {
                grid-template-columns: 1fr;
            }
            .email-test-form {
                flex-direction: column;
            }
            .send-report-form {
                grid-template-columns: 1fr;
            }
        }
        
        .info-box {
            background: #f8f9fa;
            padding: 25px;
            border-radius: 8px;
            border-left: 4px solid var(--success);
        }
        
        .info-box h4 {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
            color: var(--primary);
        }
        
        .info-box ul {
            padding-left: 20px;
            margin-bottom: 15px;
        }
        
        .info-box li {
            margin-bottom: 10px;
            line-height: 1.5;
        }
        
        .info-box p {
            font-style: italic;
            color: #666;
            line-height: 1.6;
        }
        
        .config-panel {
            background: #fff8e1;
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
            border-left: 4px solid var(--warning);
        }
        
        .config-panel h4 {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
            color: var(--warning);
        }
        
        .instructions {
            background: #e9f7fe;
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
            border-left: 4px solid var(--accent);
        }
        
        .instructions h4 {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
            color: var(--primary);
        }
        
        .instructions ol {
            padding-left: 20px;
            margin-bottom: 15px;
        }
        
        .instructions li {
            margin-bottom: 10px;
            line-height: 1.6;
        }
        
        .instructions code {
            background: #f1f1f1;
            padding: 2px 6px;
            border-radius: 4px;
            font-family: monospace;
        }
    </style>
</head>
<body>
    <div class="header">
        <h2><i class="fas fa-paper-plane"></i> Report Scheduler</h2>
        <div>
            <span style="margin-right: 20px; font-weight: 500;">
                <i class="fas fa-user"></i> <?= htmlspecialchars($_SESSION['username']) ?>
            </span>
            <a href="logout.php" class="btn btn-outline">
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
        <a href="manage_scheduled_reports.php" class="active">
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
        <?php if ($message): ?>
            <div class="alert alert-<?= $message_type === 'success' ? 'success' : 'danger' ?>">
                <i class="fas <?= $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
                <?= $message ?>
            </div>
        <?php endif; ?>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-plus-circle"></i> Create New Scheduled Report</h3>
            </div>
            
            <div class="report-form-grid">
                <div>
                    <form method="post">
                        <div class="form-group">
                            <label for="report_type"><i class="fas fa-file-alt"></i> Report Type:</label>
                            <select id="report_type" name="report_type" required>
                                <option value="daily">Daily Report</option>
                                <option value="weekly">Weekly Report</option>
                                <option value="monthly">Monthly Report</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="recipient_email"><i class="fas fa-envelope"></i> Recipient Email:</label>
                            <input type="email" id="recipient_email" name="recipient_email" required 
                                   placeholder="Enter recipient's email address">
                        </div>
                        
                        <div class="form-group">
                            <label for="user_id"><i class="fas fa-user"></i> Employee (optional):</label>
                            <select id="user_id" name="user_id">
                                <option value="">All Employees</option>
                                <?php while ($emp = $employees->fetch_assoc()): ?>
                                <option value="<?= $emp['id'] ?>"><?= htmlspecialchars($emp['username']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="time_to_send"><i class="fas fa-clock"></i> Time to Send:</label>
                            <input type="time" id="time_to_send" name="time_to_send" required>
                        </div>
                        
                        <button type="submit" name="add_schedule" class="btn btn-success">
                            <i class="fas fa-calendar-plus"></i> Schedule Report
                        </button>
                    </form>
                    
                    <div class="email-test-box">
                        <h4><i class="fas fa-paper-plane"></i> Test Email Functionality</h4>
                        <p>Verify that emails are working by sending a test email</p>
                        <form method="post" class="email-test-form">
                            <input type="email" name="recipient_email" required 
                                   placeholder="Enter email to test" value="admin@example.com">
                            <button type="submit" name="send_test_email" class="btn btn-warning">
                                <i class="fas fa-paper-plane"></i> Send Test
                            </button>
                        </form>
                    </div>
                    
                    <div class="send-report-box">
                        <h4><i class="fas fa-file-export"></i> Send Report Now</h4>
                        <p>Generate and send a report immediately for a specific date</p>
                        <form method="post" class="send-report-form">
                            <div class="form-group">
                                <label for="report_date">Report Date:</label>
                                <input type="date" id="report_date" name="report_date" required 
                                       value="<?= date('Y-m-d', strtotime('-1 day')) ?>">
                            </div>
                            <div class="form-group">
                                <label for="recipient_email_report">Recipient Email:</label>
                                <input type="email" id="recipient_email_report" name="recipient_email" required 
                                       placeholder="Enter recipient's email">
                            </div>
                            <div class="form-group">
                                <label for="user_id_report">Employee (optional):</label>
                                <select id="user_id_report" name="user_id">
                                    <option value="">All Employees</option>
                                    <?php 
                                    $employees->data_seek(0); // Reset pointer
                                    while ($emp = $employees->fetch_assoc()): ?>
                                    <option value="<?= $emp['id'] ?>"><?= htmlspecialchars($emp['username']) ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <button type="submit" name="send_report_now" class="btn btn-success">
                                    <i class="fas fa-paper-plane"></i> Send Report Now
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <div>
                    <div class="info-box">
                        <h4><i class="fas fa-info-circle"></i> Scheduling Information</h4>
                        <p><strong>How scheduled reports work:</strong></p>
                        <ul>
                            <li><strong>Daily reports:</strong> Sent every day at the specified time</li>
                            <li><strong>Weekly reports:</strong> Sent every Monday at the specified time</li>
                            <li><strong>Monthly reports:</strong> Sent on the first day of each month</li>
                        </ul>
                        <p>Reports include detailed information about employee attendance, including:</p>
                        <ul>
                            <li>Employee ID and name</li>
                            <li>Check-in and check-out times</li>
                            <li>Working hours calculation</li>
                            <li>Overtime status</li>
                            <li>Attendance status (present, late, absent)</li>
                            <li>Summary statistics</li>
                        </ul>
                    </div>
                    
                    <div class="config-panel">
                        <h4><i class="fas fa-cogs"></i> Email Configuration</h4>
                        <p>Current SMTP settings:</p>
                        <ul>
                            <li><strong>SMTP Host:</strong> smtp.gmail.com</li>
                            <li><strong>SMTP Port:</strong> 587</li>
                            <li><strong>Authentication:</strong> Enabled</li>
                            <li><strong>Encryption:</strong> TLS</li>
                        </ul>
                        <p>These settings are configured in the <code>send_email()</code> function.</p>
                    </div>
                    
                    <div class="instructions">
                        <h4><i class="fas fa-download"></i> How to Set Up PHPMailer</h4>
                        <ol>
                            <li>Download PHPMailer from <a href="https://github.com/PHPMailer/PHPMailer" target="_blank">GitHub</a></li>
                            <li>Extract the ZIP file to your project directory</li>
                            <li>Create a folder named <code>PHPMailer</code> in your project root</li>
                            <li>Copy these files into the PHPMailer folder:
                                <ul>
                                    <li><code>src/Exception.php</code></li>
                                    <li><code>src/PHPMailer.php</code></li>
                                    <li><code>src/SMTP.php</code></li>
                                </ul>
                            </li>
                            <li>Your folder structure should look like:
                                <code>
                                /your-project<br>
                                ├── PHPMailer<br>
                                │   ├── Exception.php<br>
                                │   ├── PHPMailer.php<br>
                                │   └── SMTP.php<br>
                                └── manage_scheduled_reports.php
                                </code>
                            </li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-list"></i> Scheduled Reports</h3>
                <span class="btn btn-outline">
                    <i class="fas fa-sync-alt"></i> <?= $reports->num_rows ?> Active Schedules
                </span>
            </div>
            
            <table>
                <thead>
                    <tr>
                        <th>Report Type</th>
                        <th>Recipient</th>
                        <th>Employee</th>
                        <th>Next Send Date</th>
                        <th>Time</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($reports->num_rows > 0): ?>
                        <?php while ($report = $reports->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <span style="font-weight: 500;">
                                    <i class="fas fa-file-<?= $report['report_type'] === 'daily' ? 'day' : ($report['report_type'] === 'weekly' ? 'week' : 'month') ?>"></i>
                                    <?= ucfirst($report['report_type']) ?>
                                </span>
                            </td>
                            <td><?= htmlspecialchars($report['recipient_email']) ?></td>
                            <td><?= $report['username'] ? htmlspecialchars($report['username']) : 'All Employees' ?></td>
                            <td>
                                <span style="font-weight: 500;">
                                    <?= date('M j, Y', strtotime($report['next_send_date'])) ?>
                                </span>
                            </td>
                            <td>
                                <span style="background: #e9f7fe; padding: 5px 10px; border-radius: 4px; font-weight: 500;">
                                    <?= date('g:i a', strtotime($report['time_to_send'])) ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge <?= $report['is_active'] ? 'status-active' : 'status-inactive' ?>">
                                    <i class="fas <?= $report['is_active'] ? 'fa-check-circle' : 'fa-times-circle' ?>"></i>
                                    <?= $report['is_active'] ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>
                            <td>
                                <div class="action-btns">
                                    <form method="post">
                                        <input type="hidden" name="id" value="<?= $report['id'] ?>">
                                        <input type="hidden" name="status" value="<?= $report['is_active'] ?>">
                                        <button type="submit" name="toggle_status" class="btn btn-sm <?= $report['is_active'] ? 'btn-warning' : 'btn-success' ?>">
                                            <i class="fas <?= $report['is_active'] ? 'fa-toggle-off' : 'fa-toggle-on' ?>"></i>
                                            <?= $report['is_active'] ? 'Deactivate' : 'Activate' ?>
                                        </button>
                                    </form>
                                    <form method="post">
                                        <input type="hidden" name="id" value="<?= $report['id'] ?>">
                                        <button type="submit" name="delete" class="btn btn-sm btn-danger" 
                                                onclick="return confirm('Are you sure you want to delete this schedule?')">
                                            <i class="fas fa-trash-alt"></i> Delete
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 40px; color: #777;">
                                <i class="fas fa-inbox" style="font-size: 48px; margin-bottom: 15px; color: #e0e0e0;"></i>
                                <h3>No Scheduled Reports</h3>
                                <p>Create your first report schedule using the form above</p>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <script>
        // Set default time to current time + 1 hour
        document.addEventListener('DOMContentLoaded', function() {
            const now = new Date();
            now.setHours(now.getHours() + 1);
            
            const hours = String(now.getHours()).padStart(2, '0');
            const minutes = String(now.getMinutes()).padStart(2, '0');
            
            document.getElementById('time_to_send').value = `${hours}:${minutes}`;
            
            // Auto-fill email field when selecting an employee
            document.getElementById('user_id').addEventListener('change', function() {
                const employeeId = this.value;
                if (employeeId) {
                    // In a real system, you would fetch the employee's email from the database
                    document.getElementById('recipient_email').value = 'employee' + employeeId + '@example.com';
                } else {
                    document.getElementById('recipient_email').value = '';
                }
            });
            
            // Same for the "Send Report Now" form
            document.getElementById('user_id_report').addEventListener('change', function() {
                const employeeId = this.value;
                if (employeeId) {
                    document.getElementById('recipient_email_report').value = 'employee' + employeeId + '@example.com';
                } else {
                    document.getElementById('recipient_email_report').value = '';
                }
            });
        });
    </script>
</body>
</html>