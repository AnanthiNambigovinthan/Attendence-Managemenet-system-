<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$db = new mysqli('localhost', 'root', '', 'attendance_db');
if ($db->connect_error) {
    die("DB connection failed: " . $db->connect_error);
}
$db->set_charset("utf8mb4");

$month = date('Y-m');
$success = '';

// Process global leave settings form
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['leaves'])) {
    $leaves = intval($_POST['leaves'] ?? 0);
    $permissions = intval($_POST['permissions'] ?? 0);
    $sick = intval($_POST['sick'] ?? 0);

    $stmt = $db->prepare("
        INSERT INTO global_leave_settings (month_year, total_leaves, total_permissions, total_sick_leaves)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        total_leaves = VALUES(total_leaves),
        total_permissions = VALUES(total_permissions),
        total_sick_leaves = VALUES(total_sick_leaves)
    ");
    $stmt->bind_param("siii", $month, $leaves, $permissions, $sick);
    $stmt->execute();
    $stmt->close();

    $success = "Leave settings updated for " . date('F Y');
}

// Process leave request actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_id'])) {
    $request_id = intval($_POST['request_id']);
    $action = $_POST['action'];
    
    $valid_status = ['Approved', 'Rejected'];
    if (in_array($action, $valid_status)) {
        $stmt = $db->prepare("UPDATE leave_requests SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $action, $request_id);
        $stmt->execute();
        $stmt->close();
        
        $action_success = "Request #$request_id has been $action";
    }
}

// Get global leave settings
$limits = ['leaves' => '', 'permissions' => '', 'sick' => ''];
$stmt = $db->prepare("SELECT * FROM global_leave_settings WHERE month_year = ?");
$stmt->bind_param("s", $month);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $limits = [
        'leaves' => $row['total_leaves'],
        'permissions' => $row['total_permissions'],
        'sick' => $row['total_sick_leaves']
    ];
}
$stmt->close();

// Get all leave requests
$leave_requests = [];
$query = "SELECT lr.*, u.fullname, u.email 
          FROM leave_requests lr
          JOIN users u ON lr.user_id = u.id
          ORDER BY lr.created_at DESC";
$result = $db->query($query);
while ($row = $result->fetch_assoc()) {
    $leave_requests[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Leave Management - Admin</title>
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
      --secondary: #34495e;
      --accent: #3498db;
      --success: #27ae60;
      --warning: #f39c12;
      --danger: #e74c3c;
      --light-bg: #f4f6f9;
      --card-bg: #ffffff;
      --text-dark: #333;
      --text-light: #7f8c8d;
    }
    
    body {
      background: var(--light-bg);
      color: var(--text-dark);
      min-height: 100vh;
      overflow-x: hidden;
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
      transition: all 0.3s;
      border-left: 4px solid transparent;
    }
    
    .sidebar a.active, 
    .sidebar a:hover {
      background: rgba(52, 152, 219, 0.2);
      border-left: 4px solid white;
    }
    
    .sidebar a i { 
      margin-right: 12px;
      width: 20px;
      text-align: center;
    }
    
    .content {
      margin-left: 250px;
      padding: 30px;
      display: flex;
      flex-direction: column;
      gap: 30px;
    }
    
    .card {
      background: var(--card-bg);
      border-radius: 10px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.05);
      padding: 25px;
    }
    
    .card h3 {
      margin-top: 0;
      color: var(--primary);
      margin-bottom: 20px;
      font-size: 1.4rem;
      padding-bottom: 15px;
      border-bottom: 1px solid #eee;
    }
    
    .form-group {
      margin-bottom: 20px;
    }
    
    label {
      display: block;
      font-weight: 600;
      margin-bottom: 8px;
      color: var(--text-dark);
    }
    
    input[type="number"] {
      width: 100%;
      padding: 12px 15px;
      border: 1px solid #ddd;
      border-radius: 6px;
      font-size: 16px;
    }
    
    .btn {
      background: var(--accent);
      color: #fff;
      border: none;
      padding: 12px 20px;
      font-size: 16px;
      border-radius: 6px;
      cursor: pointer;
      transition: all 0.3s;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      font-weight: 600;
    }
    
    .btn:hover {
      opacity: 0.9;
      transform: translateY(-2px);
    }
    
    .btn-approve {
      background: var(--success);
    }
    
    .btn-reject {
      background: var(--danger);
    }
    
    .btn-small {
      padding: 8px 15px;
      font-size: 14px;
    }
    
    .success-msg {
      background: #d4edda;
      color: #155724;
      padding: 15px;
      border-radius: 6px;
      margin-bottom: 20px;
      text-align: center;
      font-weight: 500;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
    }
    
    .table-container {
      overflow-x: auto;
      margin-top: 20px;
    }
    
    table {
      width: 100%;
      border-collapse: collapse;
      font-size: 15px;
      min-width: 1000px;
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
      background-color: #f9f9f9;
    }
    
    .status-badge {
      padding: 6px 12px;
      border-radius: 20px;
      font-size: 14px;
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
    
    .action-cell {
      display: flex;
      gap: 10px;
    }
    
    .leave-type {
      font-weight: 600;
      color: var(--primary);
    }
    
    .user-info {
      display: flex;
      flex-direction: column;
    }
    
    .user-name {
      font-weight: 600;
      margin-bottom: 3px;
    }
    
    .user-email {
      font-size: 14px;
      color: var(--text-light);
    }
    
    .date-range {
      font-weight: 500;
    }
    
    .days-count {
      background: #e9f7fe;
      padding: 3px 8px;
      border-radius: 4px;
      font-weight: 600;
      color: var(--accent);
    }
    
    .section-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 20px;
    }
    
    .section-title {
      font-size: 1.4rem;
      color: var(--primary);
      font-weight: 600;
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
        padding: 20px 15px;
      }
      
      .card {
        padding: 20px;
      }
      
      .action-cell {
        flex-direction: column;
        gap: 5px;
      }
    }
  </style>
</head>
<body>
  <div class="header">
    <h2><i class="fas fa-cogs"></i> Leave Management System</h2>
    <div style="color: #ecf0f1; font-weight: 500;">
      <i class="fas fa-user"></i> Admin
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
    <a href="admin_leave_requests.php" class="active">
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
    <?php if ($success): ?>
      <div class="success-msg">
        <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
      </div>
    <?php endif; ?>
    
    <?php if (isset($action_success)): ?>
      <div class="success-msg">
        <i class="fas fa-check-circle"></i> <?= htmlspecialchars($action_success) ?>
      </div>
    <?php endif; ?>
    
    <div class="card">
      <div class="section-header">
        <div class="section-title">
          <i class="fas fa-sliders-h"></i> Global Leave Settings
        </div>
        <div style="color: var(--text-light); font-weight: 500;">
          <?= date('F Y') ?>
        </div>
      </div>
      
      <form method="POST">
        <div class="form-group">
          <label for="leaves">Total Leaves</label>
          <input type="number" id="leaves" name="leaves" min="0"
                 value="<?= htmlspecialchars($limits['leaves']) ?>" required>
        </div>
        
        <div class="form-group">
          <label for="permissions">Total Permissions</label>
          <input type="number" id="permissions" name="permissions" min="0"
                 value="<?= htmlspecialchars($limits['permissions']) ?>" required>
        </div>
        
        <div class="form-group">
          <label for="sick">Total Sick Leaves</label>
          <input type="number" id="sick" name="sick" min="0"
                 value="<?= htmlspecialchars($limits['sick']) ?>" required>
        </div>
        
        <button type="submit" class="btn">
          <i class="fas fa-save"></i> Save Settings
        </button>
      </form>
    </div>
    
    <div class="card">
      <div class="section-header">
        <div class="section-title">
          <i class="fas fa-envelope"></i> Leave Requests
        </div>
        <div style="color: var(--text-light);">
          Total: <?= count($leave_requests) ?> requests
        </div>
      </div>
      
      <div class="table-container">
        <table>
          <thead>
            <tr>
              <th>Employee</th>
              <th>Leave Type</th>
              <th>Date Range</th>
              <th>Days</th>
              <th>Reason</th>
              <th>Contact</th>
              <th>Status</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (count($leave_requests) > 0): ?>
              <?php foreach ($leave_requests as $request): ?>
                <tr>
                  <td>
                    <div class="user-info">
                      <div class="user-name"><?= htmlspecialchars($request['fullname']) ?></div>
                      <div class="user-email"><?= htmlspecialchars($request['email']) ?></div>
                    </div>
                  </td>
                  <td>
                    <span class="leave-type"><?= htmlspecialchars($request['leave_type']) ?></span>
                  </td>
                  <td>
                    <div class="date-range">
                      <?= date('M d, Y', strtotime($request['start_date'])) ?> 
                      <i class="fas fa-arrow-right"></i> 
                      <?= date('M d, Y', strtotime($request['end_date'])) ?>
                    </div>
                  </td>
                  <td>
                    <span class="days-count"><?= $request['days'] ?> days</span>
                  </td>
                  <td><?= htmlspecialchars($request['reason']) ?></td>
                  <td><?= htmlspecialchars($request['contact']) ?></td>
                  <td>
                    <span class="status-badge <?= strtolower($request['status']) ?>">
                      <?= $request['status'] ?>
                    </span>
                  </td>
                  <td class="action-cell">
                    <form method="POST" style="display:inline;">
                      <input type="hidden" name="request_id" value="<?= $request['id'] ?>">
                      <input type="hidden" name="action" value="Approved">
                      <button type="submit" class="btn btn-approve btn-small" 
                              <?= $request['status'] === 'Approved' ? 'disabled' : '' ?>>
                        <i class="fas fa-check"></i> Approve
                      </button>
                    </form>
                    <form method="POST" style="display:inline;">
                      <input type="hidden" name="request_id" value="<?= $request['id'] ?>">
                      <input type="hidden" name="action" value="Rejected">
                      <button type="submit" class="btn btn-reject btn-small" 
                              <?= $request['status'] === 'Rejected' ? 'disabled' : '' ?>>
                        <i class="fas fa-times"></i> Reject
                      </button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="8" style="text-align: center; padding: 30px; color: var(--text-light);">
                  <i class="fas fa-inbox" style="font-size: 48px; margin-bottom: 15px; color: #e0e0e0;"></i>
                  <h3>No Leave Requests</h3>
                  <p>No leave requests have been submitted yet</p>
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</body>
</html>