<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

$db = new mysqli('localhost', 'root', '', 'attendance_db');
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $fullname = trim($_POST['fullname']);
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $confirm  = $_POST['confirm_password'];
    $email    = $_POST['email'];
    $phone    = $_POST['phone'];
    $dob      = $_POST['dob'];
    $marital  = $_POST['marital_status'];
    $address  = $_POST['address'];
    $religion = $_POST['religion'];
    $gender   = $_POST['gender'];
    $role     = $_POST['role'];
    $photo    = $_FILES['photo'];

    if (empty($fullname) || empty($username) || empty($password) || empty($confirm) || $password !== $confirm) {
        $error = 'All required fields must be filled and passwords must match.';
    } else {
       
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();

        if ($stmt->get_result()->num_rows > 0) {
            $error = 'Username already exists.';
        } else {
            
            $filename = '';
            if ($photo['error'] === UPLOAD_ERR_OK) {
                $ext = pathinfo($photo['name'], PATHINFO_EXTENSION);
                $filename = 'uploads/' . uniqid() . '.' . $ext;
                move_uploaded_file($photo['tmp_name'], $filename);
            }

            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $db->prepare("INSERT INTO users 
                (fullname, username, password, email, phone, dob, marital_status, address, religion, gender, role, photo) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssssssssss",
                $fullname, $username, $hashed_password, $email, $phone, $dob, $marital, $address, $religion, $gender, $role, $filename);

            if ($stmt->execute()) {
                $success = 'User created successfully.';
            } else {
                $error = 'Error creating user: ' . $db->error;
            }
        }
        $stmt->close();
    }
}

$users = $db->query("SELECT id, fullname, username, email, role, photo, created_at FROM users ORDER BY created_at DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users | Admin Dashboard</title>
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
        
        .user-icon {
            background: var(--accent);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        
        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 10px;
            border-left: 4px solid var(--danger);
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
            border-left: 4px solid var(--success);
        }
        
        .form-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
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
        
        .status-admin { 
            background-color: #d4edda; 
            color: #155724; 
        }
        
        .status-employee { 
            background-color: #e2e3e5; 
            color: #383d41; 
        }
        
        .action-btns {
            display: flex;
            gap: 10px;
        }
        
        .action-btns a {
            padding: 8px 15px;
            border-radius: 4px;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            text-decoration: none;
            transition: all 0.3s;
        }
        
        .action-btns a:hover {
            opacity: 0.85;
            transform: translateY(-1px);
        }
        
        .view-btn { 
            background: var(--accent); 
            color: white;
        }
        
        .edit-btn { 
            background: var(--warning); 
            color: white;
        }
        
        .delete-btn { 
            background: var(--danger); 
            color: white;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #eee;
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
                gap: 5px;
            }
            .form-container {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <h2><i class="fas fa-users"></i> Manage Users</h2>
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
        <a href="manage_users.php" class="active">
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
        <div class="page-title">
            <h2>
                <div class="user-icon">
                    <i class="fas fa-users"></i>
                </div>
                User Management
            </h2>
        </div>
        
        <!-- Error/Success Messages -->
        <?php if (!empty($error)): ?>
            <div class="error-message">
                <i class="fas fa-exclamation-circle"></i> <?= $error; ?>
            </div>
        <?php endif; ?>
        <?php if (!empty($success)): ?>
            <div class="success-message">
                <i class="fas fa-check-circle"></i> <?= $success; ?>
            </div>
        <?php endif; ?>
        
        <!-- Create User Card -->
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-user-plus"></i> Create New User</h3>
            </div>
            
            <form method="post" enctype="multipart/form-data">
                <div class="form-container">
                    <div class="form-group">
                        <label for="fullname">Full Name</label>
                        <input type="text" id="fullname" name="fullname" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="phone">Phone</label>
                        <input type="text" id="phone" name="phone" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="dob">Date of Birth</label>
                        <input type="date" id="dob" name="dob">
                    </div>
                    
                    <div class="form-group">
                        <label for="marital_status">Marital Status</label>
                        <select id="marital_status" name="marital_status">
                            <option value="single">Single</option>
                            <option value="married">Married</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="gender">Gender</label>
                        <select id="gender" name="gender">
                            <option value="male">Male</option>
                            <option value="female">Female</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="religion">Religion</label>
                        <input type="text" id="religion" name="religion">
                    </div>
                    
                    <div class="form-group">
                        <label for="role">Role</label>
                        <select id="role" name="role" required>
                            <option value="admin">Admin</option>
                            <option value="employee" selected>Employee</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">Confirm Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="photo">Profile Photo</label>
                        <input type="file" id="photo" name="photo" accept="image/*">
                    </div>
                    
                    <div class="form-group" style="grid-column: span 2;">
                        <label for="address">Address</label>
                        <textarea id="address" name="address" rows="3"></textarea>
                    </div>
                </div>
                
                <div style="margin-top: 20px;">
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-user-plus"></i> Create User
                    </button>
                </div>
            </form>
        </div>
        
        <!-- Existing Users Card -->
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-users"></i> Existing Users</h3>
            </div>
            
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Photo</th>
                        <th>Full Name</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Created</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($user = $users->fetch_assoc()): ?>
                    <tr>
                        <td><?= $user['id']; ?></td>
                        <td>
                            <?php if (!empty($user['photo'])): ?>
                                <img src="<?= $user['photo']; ?>" alt="Profile" class="user-avatar">
                            <?php else: ?>
                                <div style="width:40px;height:40px;border-radius:50%;background:#eee;display:flex;align-items:center;justify-content:center;">
                                    <i class="fas fa-user"></i>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($user['fullname']); ?></td>
                        <td><?= htmlspecialchars($user['username']); ?></td>
                        <td><?= htmlspecialchars($user['email']); ?></td>
                        <td>
                            <span class="status-badge <?= $user['role'] === 'admin' ? 'status-admin' : 'status-employee' ?>">
                                <?= ucfirst($user['role']); ?>
                            </span>
                        </td>
                        <td><?= $user['created_at']; ?></td>
                        <td>
                            <div class="action-btns">
                                <a href="view_user.php?id=<?= $user['id']; ?>" class="view-btn">
                                    <i class="fas fa-eye"></i> View
                                </a>
                                <a href="edit_user.php?id=<?= $user['id']; ?>" class="edit-btn">
                                    <i class="fas fa-edit"></i> Edit
                                </a>
                                <a href="delete_user.php?id=<?= $user['id']; ?>" class="delete-btn" onclick="return confirm('Are you sure you want to delete this user?')">
                                    <i class="fas fa-trash"></i> Delete
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <script>
        // Set default date for date of birth field
        document.addEventListener('DOMContentLoaded', function() {
            // Set default to 18 years ago
            const dobField = document.getElementById('dob');
            if (dobField) {
                const today = new Date();
                const minDate = new Date(today.getFullYear() - 70, today.getMonth(), today.getDate());
                const maxDate = new Date(today.getFullYear() - 18, today.getMonth(), today.getDate());
                
                dobField.min = minDate.toISOString().split('T')[0];
                dobField.max = maxDate.toISOString().split('T')[0];
                dobField.value = maxDate.toISOString().split('T')[0];
            }
        });
    </script>
</body>
</html>