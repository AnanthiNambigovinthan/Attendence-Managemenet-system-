<?php
session_start();

// Security check - only admins can access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

$db = new mysqli('localhost', 'root', '', 'attendance_db');

// Get all shift types for the settings modal
$shift_types = $db->query("SELECT * FROM shift_types ORDER BY name");

// Handle filters
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-01');
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');
$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
// Build query
 $query = "SELECT a.*, u.username, a.location_address, a.latitude, a.longitude FROM attendance a
          JOIN users u ON a.user_id = u.id
          WHERE a.date BETWEEN ? AND ?";
$params = [$date_from, $date_to];

if ($user_id > 0) {
    $query .= " AND a.user_id = ?";
    $params[] = $user_id;
}

$query .= " ORDER BY a.date DESC, u.username";

$stmt = $db->prepare($query);
if ($stmt === false) {
    die("Error preparing query: " . $db->error);
}

if (count($params) === 2) {
    $stmt->bind_param("ss", ...$params);
} else {
    $stmt->bind_param("ssi", ...$params);
}

$stmt->execute();
$result = $stmt->get_result();


// Get all users for filter dropdown
$users = $db->query("SELECT id, username FROM users ORDER BY username");

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Reports | Admin Dashboard</title>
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
        .location-badge {
    background-color: #e0f2fe;
    color: #0369a1;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 12px;
    display: inline-block;
    max-width: 200px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    cursor: help; /* shows tooltip cursor */
}

.location-cell {
    max-width: 220px;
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
        .leave { background-color: #e2e3e5; color: #383d41; }
        
        .hours-worked {
            font-weight: bold;
            color: var(--primary);
        }
        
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
        
        .report-icon {
            background: var(--accent);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        
        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1001;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background-color: white;
            margin: 8% auto;
            padding: 30px;
            border: 1px solid #888;
            width: 600px;
            border-radius: 10px;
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
        
        .modal-header h3 {
            margin: 0;
            color: var(--primary);
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .close {
            color: #aaa;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            transition: color 0.3s;
        }
        
        .close:hover {
            color: var(--danger);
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
        .form-group select {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 16px;
        }
        
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 10px;
            border-left: 4px solid #28a745;
        }
        
        .shift-settings-container {
            max-height: 400px;
            overflow-y: auto;
            padding-right: 10px;
        }
        
        .shift-setting-card {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
            border-left: 4px solid var(--accent);
            position: relative;
        }
        
        .shift-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .shift-name {
            font-weight: 600;
            color: var(--primary);
            font-size: 18px;
        }
        
        .shift-times {
            font-size: 14px;
            color: #6c757d;
        }
        
        .time-range-group {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-top: 10px;
        }
        
        .time-input-group label {
            display: block;
            margin-bottom: 5px;
            font-size: 14px;
            color: var(--secondary);
        }
        
        .btn-save {
            margin-top: 10px;
            background: var(--success);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
        }
        
        .btn-save:hover {
            opacity: 0.9;
        }
        
        .add-shift-btn {
            background: var(--accent);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
            margin-top: 20px;
            width: 100%;
            justify-content: center;
        }
        
        .add-shift-btn:hover {
            background: #2980b9;
        }
    </style>
</head>
<body>
    <!-- Success Message -->
    <?php if (isset($_GET['success']) && $_GET['success'] == 1): ?>
    <div class="success-message">
        <i class="fas fa-check-circle"></i> ✅ Attendance Settings Updated Successfully!
    </div>
    <?php endif; ?>
    
    <!-- Header -->
    <div class="header">
        <h2><i class="fas fa-clipboard-list"></i> Attendance Reports</h2>
        <div>
            <span style="margin-right: 20px; font-weight: 500;">
                <i class="fas fa-user"></i> <?= htmlspecialchars($_SESSION['username']) ?>
            </span>
            <a href="logout.php" class="btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </div>
    
    <!-- Sidebar -->
    <div class="sidebar">
        <a href="admin_dashboard.php">
            <i class="fas fa-chart-line"></i>
            <span>Dashboard</span>
        </a>
        <a href="manage_users.php">
            <i class="fas fa-users"></i>
            <span>Manage Users</span>
        </a>
        <a href="attendance_report.php" class="active">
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
        <div class="page-title">
            <h2>
                <div class="report-icon">
                    <i class="fas fa-clipboard-list"></i>
                </div>
                Attendance Records
            </h2>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-filter"></i> Filter Records</h3>
                <button class="btn" onclick="openModal()">
                    <i class="fas fa-cog"></i> Attendance Settings
                </button>
            </div>
            
            <form method="get" class="filter-form">
                <div class="filter-group">
                    <label for="date_from">From Date:</label>
                    <input type="date" id="date_from" name="date_from" value="<?= $date_from ?>">
                </div>
                
                <div class="filter-group">
                    <label for="date_to">To Date:</label>
                    <input type="date" id="date_to" name="date_to" value="<?= $date_to ?>">
                </div>
                
                <div class="filter-group">
                    <label for="user_id">Employee:</label>
                    <select id="user_id" name="user_id">
                        <option value="0">All Employees</option>
                        <?php while ($user = $users->fetch_assoc()): ?>
                        <option value="<?= $user['id'] ?>" <?= $user_id == $user['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($user['username']) ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="filter-group" style="justify-content: flex-end; min-width: auto;">
                    <button type="submit" class="btn">
                        <i class="fas fa-search"></i> Apply Filters
                    </button>
                </div>
                
                <div class="filter-group" style="justify-content: flex-end; min-width: auto;">
                    <button type="submit" formaction="export_attendance.php" class="btn btn-export">
                        <i class="fas fa-download"></i> Export to CSV
                    </button>
                </div>
            </form>
            
            <table>
           <thead>
    <tr>
        <th>Date</th>
        <th>Employee</th>
        <th>Status</th>
        <th>Time In</th>
        <th>Time Out</th>
        <th>Location</th>  <!-- Add this column -->
        <th>Hours Worked</th>
    </tr>
</thead>
           <tbody>
    <?php while ($row = $result->fetch_assoc()): 
        $time_in = $row['check_in'] ?? null;
        $time_out = $row['check_out'] ?? null;
        $location = $row['location'] ?? 'N/A';  // Get location or default to 'N/A'

        $hours_worked = 'N/A';
        if ($time_in && $time_out) {
            try {
                $start = new DateTime($time_in);
                $end = new DateTime($time_out);
                $diff = $start->diff($end);
                $hours = $diff->h + ($diff->days * 24);
                $hours_worked = $hours . 'h ' . $diff->i . 'm';
            } catch (Exception $e) {
                $hours_worked = 'Error';
            }
        }
        
        $status_class = strtolower($row['status'] ?? 'absent');
    ?>
    <tr>
        <td><?= $row['date'] ?? 'N/A' ?></td>
        <td><?= htmlspecialchars($row['username'] ?? 'Unknown') ?></td>
        <td>
            <span class="status-badge <?= $status_class ?>">
                <?= ucfirst($row['status'] ?? 'Absent') ?>
            </span>
        </td>
        <td><?= $time_in ? date('H:i', strtotime($time_in)) : 'N/A' ?></td>
        <td><?= $time_out ? date('H:i', strtotime($time_out)) : 'N/A' ?></td>
        <td class="location-cell">
    <?php if (!empty($row['location_address'])): ?>
        <span class="location-badge" title="Lat: <?= $row['latitude'] ?? 'N/A' ?>, Long: <?= $row['longitude'] ?? 'N/A' ?>">
            <?= htmlspecialchars($row['location_address']) ?>
        </span>
    <?php else: ?>
        N/A
    <?php endif; ?>
</td>
        <td class="hours-worked"><?= $hours_worked ?></td>
    </tr>
    <?php endwhile; ?>
</tbody>    
            </table>
        </div>
    </div>
    
    <!-- Attendance Settings Modal -->
    <div id="attendanceSettingsModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-cog"></i> Attendance Settings per Shift</h3>
                <span class="close" onclick="closeModal()">&times;</span>
            </div>
            
            <div class="shift-settings-container">
                <!-- Settings for each shift will be loaded here -->
                <?php
                // Reset pointer for shift types
                $shift_types->data_seek(0);
                while ($shift = $shift_types->fetch_assoc()): 
                    // Get settings for this shift
                    $stmt = $db->prepare("SELECT * FROM attendance_settings WHERE shift_id = ?");
                    $stmt->bind_param("i", $shift['id']);
                    $stmt->execute();
                    $settings_result = $stmt->get_result();
                    $settings = $settings_result->fetch_assoc();
                ?>
                <div class="shift-setting-card">
                    <div class="shift-header">
                        <div>
                            <div class="shift-name"><?= htmlspecialchars($shift['name']) ?></div>
                            <div class="shift-times">
                                <?= date('h:i A', strtotime($shift['start_time'])) ?> - 
                                <?= date('h:i A', strtotime($shift['end_time'])) ?>
                            </div>
                        </div>
                    </div>
                    
                    <form method="POST" action="admin_attendance_settings.php" class="shift-setting-form">
                        <input type="hidden" name="shift_id" value="<?= $shift['id'] ?>">
                        
                        <div class="time-range-group">
                            <div class="time-input-group">
                                <label>Present Start:</label>
                                <input type="time" name="present_start" value="<?= $settings['present_start'] ?? '' ?>" required>
                            </div>
                            
                            <div class="time-input-group">
                                <label>Present End:</label>
                                <input type="time" name="present_end" value="<?= $settings['present_end'] ?? '' ?>" required>
                            </div>
                            
                            <div class="time-input-group">
                                <label>Late Start:</label>
                                <input type="time" name="late_start" value="<?= $settings['late_start'] ?? '' ?>" required>
                            </div>
                            
                            <div class="time-input-group">
                                <label>Late End:</label>
                                <input type="time" name="late_end" value="<?= $settings['late_end'] ?? '' ?>" required>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn-save">
                            <i class="fas fa-save"></i> Save Settings
                        </button>
                    </form>
                </div>
                <?php endwhile; ?>
                
                <button class="add-shift-btn" onclick="window.location.href='shift_manager.php'">
                    <i class="fas fa-plus"></i> Add New Shift Type
                </button>
            </div>
        </div>
    </div>

    <script>
        // Set default dates for better UX
        document.addEventListener('DOMContentLoaded', function() {
            // Only set defaults if inputs are empty
            if (!document.getElementById('date_from').value) {
                const firstDay = new Date();
                firstDay.setDate(1);
                document.getElementById('date_from').valueAsDate = firstDay;
            }
            
            if (!document.getElementById('date_to').value) {
                document.getElementById('date_to').valueAsDate = new Date();
            }
        });
        
        function openModal() {
            document.getElementById("attendanceSettingsModal").style.display = "block";
        }
        
        function closeModal() {
            document.getElementById("attendanceSettingsModal").style.display = "none";
        }
        
        // Close on outside click
        window.onclick = function(event) {
            const modal = document.getElementById("attendanceSettingsModal");
            if (event.target == modal) {
                modal.style.display = "none";
            }
        }
        
        // Auto-calculate times based on shift schedule
        document.querySelectorAll('.shift-setting-form').forEach(form => {
            const shiftId = form.querySelector('input[name="shift_id"]').value;
            
            // Fetch shift times from server
            fetch(`get_shift_details.php?id=${shiftId}`)
                .then(response => response.json())
                .then(shift => {
                    if (shift) {
                        const presentStart = form.querySelector('input[name="present_start"]');
                        const presentEnd = form.querySelector('input[name="present_end"]');
                        const lateStart = form.querySelector('input[name="late_start"]');
                        const lateEnd = form.querySelector('input[name="late_end"]');
                        
                        // Only set values if they're empty
                        if (!presentStart.value) presentStart.value = shift.start_time;
                        if (!presentEnd.value) presentEnd.value = shift.end_time;
                        
                        // Calculate default late times (15 minutes after shift start)
                        if (!lateStart.value || !lateEnd.value) {
                            const startTime = new Date(`1970-01-01T${shift.start_time}`);
                            
                            // Late start: 15 minutes after shift start
                            startTime.setMinutes(startTime.getMinutes() + 15);
                            const lateStartTime = startTime.toTimeString().slice(0, 5);
                            
                            // Late end: 1 hour after shift start
                            startTime.setMinutes(startTime.getMinutes() + 45);
                            const lateEndTime = startTime.toTimeString().slice(0, 5);
                            
                            if (!lateStart.value) lateStart.value = lateStartTime;
                            if (!lateEnd.value) lateEnd.value = lateEndTime;
                        }
                    }
                });
        });
    </script>
</body>
</html>