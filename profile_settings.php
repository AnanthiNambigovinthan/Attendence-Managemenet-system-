<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

require_once 'db_connection.php';

// Get employee details
$user_id = $_SESSION['user_id'];
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

// Handle form submission
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate and sanitize input
    $fullname = filter_input(INPUT_POST, 'fullname', FILTER_SANITIZE_STRING);
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $phone = filter_input(INPUT_POST, 'phone', FILTER_SANITIZE_STRING);
    $dob = filter_input(INPUT_POST, 'dob', FILTER_SANITIZE_STRING);
    $marital_status = filter_input(INPUT_POST, 'marital_status', FILTER_SANITIZE_STRING);
    $address = filter_input(INPUT_POST, 'address', FILTER_SANITIZE_STRING);
    $religion = filter_input(INPUT_POST, 'religion', FILTER_SANITIZE_STRING);
    $gender = filter_input(INPUT_POST, 'gender', FILTER_SANITIZE_STRING);

    // Handle password change if provided
    $password = filter_input(INPUT_POST, 'password', FILTER_SANITIZE_STRING);
    $confirm_password = filter_input(INPUT_POST, 'confirm_password', FILTER_SANITIZE_STRING);

    // Handle file upload
    $photo = $user['photo']; // Keep existing photo by default
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/';
        $file_name = uniqid() . '_' . basename($_FILES['photo']['name']);
        $target_path = $upload_dir . $file_name;
        
        // Check file type and size
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        $file_type = $_FILES['photo']['type'];
        $file_size = $_FILES['photo']['size'];
        
        if (in_array($file_type, $allowed_types) && $file_size < 5000000) { // 5MB max
            if (move_uploaded_file($_FILES['photo']['tmp_name'], $target_path)) {
                // Delete old photo if it exists and isn't the default
                if ($photo && !str_contains($photo, 'default_avatar')) {
                    @unlink($photo);
                }
                $photo = $target_path;
            }
        }
    }

    // Validate passwords match if changing
    $password_update = '';
    if (!empty($password) && $password === $confirm_password) {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $password_update = ", password = ?";
    } elseif (!empty($password) && $password !== $confirm_password) {
        $message = "Passwords do not match!";
        $message_type = "error";
    }

    // Update user in database
    if (empty($message)) {
        $query = "UPDATE users SET 
                  fullname = ?, 
                  email = ?, 
                  phone = ?, 
                  dob = ?, 
                  marital_status = ?, 
                  address = ?, 
                  religion = ?, 
                  gender = ?, 
                  photo = ? 
                  $password_update 
                  WHERE id = ?";
        
        $stmt = $db->prepare($query);
        
        if ($password_update) {
            $stmt->bind_param("ssssssssssi", 
                $fullname, $email, $phone, $dob, $marital_status, 
                $address, $religion, $gender, $photo, $hashed_password, $user_id);
        } else {
            $stmt->bind_param("sssssssssi", 
                $fullname, $email, $phone, $dob, $marital_status, 
                $address, $religion, $gender, $photo, $user_id);
        }
        
        if ($stmt->execute()) {
            $message = "Profile updated successfully!";
            $message_type = "success";
            
            // Refresh user data
            $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
            $stmt->close();
        } else {
            $message = "Error updating profile: " . $db->error;
            $message_type = "error";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile Settings | Employee Dashboard</title>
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
        
        /* Profile card styles */
        .profile-card {
            background: var(--card-bg);
            border-radius: var(--border-radius);
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: var(--shadow);
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        
        .profile-header {
            display: flex;
            align-items: center;
            gap: 30px;
            margin-bottom: 20px;
        }
        
        .profile-picture {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid var(--secondary);
        }
        
        .profile-info h2 {
            color: var(--primary);
            margin-bottom: 5px;
        }
        
        .profile-info p {
            color: var(--text-light);
            margin-bottom: 10px;
        }
        
        .form-row {
            display: flex;
            gap: 20px;
            margin-bottom: 20px;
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
        
        input, select, textarea {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: var(--border-radius);
            font-size: 16px;
            background-color: #f9f9f9;
        }
        
        textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .file-input {
            display: none;
        }
        
        .file-label {
            display: inline-block;
            padding: 10px 15px;
            background: var(--secondary);
            color: white;
            border-radius: var(--border-radius);
            cursor: pointer;
            transition: all 0.3s;
            text-align: center;
            margin-top: 10px;
        }
        
        .file-label:hover {
            opacity: 0.9;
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
        
        .btn-warning {
            background: var(--warning);
        }
        
        .btn-danger {
            background: var(--danger);
        }
        
        .message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: var(--border-radius);
            font-weight: 500;
        }
        
        .success {
            background-color: #d4edda;
            color: #155724;
        }
        
        .error {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        /* Password section */
        .password-section {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #eee;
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
            
            .form-row {
                flex-direction: column;
                gap: 0;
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
            
            .profile-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 20px;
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
        <a href="leave_request.php">
            <i class="fas fa-envelope"></i>
            <span>Request/Permission</span>
        </a>
        <a href="leave_status.php">
            <i class="fas fa-clipboard-check"></i>
            <span>Leave Status</span>
        </a>
        <a href="profile_settings.php" class="active">
            <i class="fas fa-user-cog"></i>
            <span>Profile Settings</span>
        </a>
    </div>
    
    <!-- Main Content -->
    <div class="content">
        <div class="page-header">
            <h1>Profile Settings</h1>
        </div>
        
        <?php if (!empty($message)): ?>
            <div class="message <?= $message_type ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>
        
        <div class="profile-card">
            <form method="POST" enctype="multipart/form-data">
                <div class="profile-header">
                    <div>
                        <img src="<?= htmlspecialchars($user['photo'] ?? 'images/default_avatar.png') ?>" 
                             alt="Profile Picture" class="profile-picture" id="profile-preview">
                    </div>
                    <div class="profile-info">
                        <h2><?= htmlspecialchars($user['fullname'] ?? 'Employee') ?></h2>
                        <p><?= htmlspecialchars($user['email'] ?? '') ?></p>
                        <p><?= htmlspecialchars($user['role'] ?? 'Employee') ?></p>
                        
                        <input type="file" name="photo" id="photo" class="file-input" accept="image/*">
                        <label for="photo" class="file-label">
                            <i class="fas fa-camera"></i> Change Photo
                        </label>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="fullname">Full Name</label>
                        <input type="text" id="fullname" name="fullname" 
                               value="<?= htmlspecialchars($user['fullname'] ?? '') ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" 
                               value="<?= htmlspecialchars($user['email'] ?? '') ?>" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="text" id="phone" name="phone" 
                               value="<?= htmlspecialchars($user['phone'] ?? '') ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="dob">Date of Birth</label>
                        <input type="date" id="dob" name="dob" 
                               value="<?= htmlspecialchars($user['dob'] ?? '') ?>">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="gender">Gender</label>
                        <select id="gender" name="gender">
                            <option value="">Select Gender</option>
                            <option value="male" <?= ($user['gender'] ?? '') === 'male' ? 'selected' : '' ?>>Male</option>
                            <option value="female" <?= ($user['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                            <option value="other" <?= ($user['gender'] ?? '') === 'other' ? 'selected' : '' ?>>Other</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="marital_status">Marital Status</label>
                        <select id="marital_status" name="marital_status">
                            <option value="">Select Status</option>
                            <option value="single" <?= ($user['marital_status'] ?? '') === 'single' ? 'selected' : '' ?>>Single</option>
                            <option value="married" <?= ($user['marital_status'] ?? '') === 'married' ? 'selected' : '' ?>>Married</option>
                            <option value="divorced" <?= ($user['marital_status'] ?? '') === 'divorced' ? 'selected' : '' ?>>Divorced</option>
                            <option value="widowed" <?= ($user['marital_status'] ?? '') === 'widowed' ? 'selected' : '' ?>>Widowed</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="religion">Religion</label>
                    <input type="text" id="religion" name="religion" 
                           value="<?= htmlspecialchars($user['religion'] ?? '') ?>">
                </div>
                
                <div class="form-group">
                    <label for="address">Address</label>
                    <textarea id="address" name="address"><?= htmlspecialchars($user['address'] ?? '') ?></textarea>
                </div>
                
                <div class="password-section">
                    <h3>Change Password</h3>
                    <p>Leave blank to keep current password</p>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="password">New Password</label>
                            <input type="password" id="password" name="password">
                        </div>
                        
                        <div class="form-group">
                            <label for="confirm_password">Confirm Password</label>
                            <input type="password" id="confirm_password" name="confirm_password">
                        </div>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-save"></i> Save Changes
                </button>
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
        
        // Preview profile picture before upload
        const photoInput = document.getElementById('photo');
        const profilePreview = document.getElementById('profile-preview');
        
        if (photoInput && profilePreview) {
            photoInput.addEventListener('change', function(e) {
                if (this.files && this.files[0]) {
                    const reader = new FileReader();
                    
                    reader.onload = function(e) {
                        profilePreview.src = e.target.result;
                    }
                    
                    reader.readAsDataURL(this.files[0]);
                }
            });
        }
    </script>
</body>
</html>