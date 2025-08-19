<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
$db = new mysqli('localhost', 'root', '', 'attendance_db');
$id = intval($_GET['id'] ?? 0);
$error = '';
$success = '';

// Fetch user
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
if (!$user) { die("User not found."); }

// Update on form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = $_POST['fullname'];
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $dob = $_POST['dob'];
    $marital_status = $_POST['marital_status'];
    $gender = $_POST['gender'];
    $religion = $_POST['religion'];
    $address = $_POST['address'];
    $role = $_POST['role'];

    $photo = $_FILES['photo'];
    $filename = $user['photo'];

    if ($photo['error'] === UPLOAD_ERR_OK) {
        $ext = pathinfo($photo['name'], PATHINFO_EXTENSION);
        $filename = 'uploads/' . uniqid() . '.' . $ext;
        move_uploaded_file($photo['tmp_name'], $filename);
    }

    $stmt = $db->prepare("UPDATE users SET fullname=?, email=?, phone=?, dob=?, marital_status=?, gender=?, religion=?, address=?, role=?, photo=? WHERE id=?");
    $stmt->bind_param("ssssssssssi", $fullname, $email, $phone, $dob, $marital_status, $gender, $religion, $address, $role, $filename, $id);

    if ($stmt->execute()) {
        $success = "User updated successfully.";
        $user = array_merge($user, $_POST);
        $user['photo'] = $filename;
    } else {
        $error = "Update failed: " . $db->error;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Edit User</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #34495e;
            --accent: #3498db;
            --success: #27ae60;
            --danger: #e74c3c;
        }

        body {
            font-family: 'Segoe UI', sans-serif;
            margin: 0;
            padding: 0;
            background-color: #f5f7fa;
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
            font-size: 16px;
        }

        .sidebar a:hover, .sidebar a.active {
            background: var(--accent);
            border-left: 4px solid white;
        }

        .sidebar a i {
            margin-right: 10px;
        }

        .content {
            margin-left: 250px;
            padding: 30px;
        }

        .card {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.08);
            max-width: 900px;
        }

        .card h3 {
            margin-top: 0;
            color: var(--primary);
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 5px;
            color: var(--secondary);
        }

        input, select, textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
        }

        textarea {
            resize: vertical;
        }

        .btn {
            background: var(--accent);
            color: white;
            padding: 10px 18px;
            border: none;
            border-radius: 4px;
            font-size: 14px;
            cursor: pointer;
            text-decoration: none;
        }

        .btn:hover {
            background: #2980b9;
        }

        .error {
            color: var(--danger);
            margin-bottom: 15px;
            font-weight: 600;
        }

        .success {
            color: var(--success);
            margin-bottom: 15px;
            font-weight: 600;
        }

        img {
            max-width: 100px;
            border-radius: 8px;
            margin-top: 8px;
        }

        @media (max-width: 768px) {
            .sidebar { width: 70px; }
            .sidebar a span { display: none; }
            .content { margin-left: 70px; padding: 15px; }
            .form-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="header">
        <h2>Admin Dashboard</h2>
        <div>
            <span style="margin-right: 20px;"><?= htmlspecialchars($_SESSION['username']) ?></span>
            <a href="logout.php" class="btn">Logout</a>
        </div>
    </div>

   <div class="sidebar">
        <a href="#" class="active">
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
        <a href="monthly_summary.php">
            <i class="fas fa-calendar-alt"></i>
            <span>Monthly Summary</span>
        </a>
    </div>


    <div class="content">
        <div class="card">
            <h3>Edit User</h3>

            <?php if ($error): ?><div class="error"><?= $error ?></div><?php endif; ?>
            <?php if ($success): ?><div class="success"><?= $success ?></div><?php endif; ?>

            <form method="post" enctype="multipart/form-data">
                <div class="form-grid">
                    <div class="form-group"><label>Full Name</label><input type="text" name="fullname" value="<?= $user['fullname'] ?>" required></div>
                    <div class="form-group"><label>Email</label><input type="email" name="email" value="<?= $user['email'] ?>" required></div>
                    <div class="form-group"><label>Phone</label><input type="text" name="phone" value="<?= $user['phone'] ?>"></div>
                    <div class="form-group"><label>Date of Birth</label><input type="date" name="dob" value="<?= $user['dob'] ?>"></div>

                    <div class="form-group"><label>Marital Status</label>
                        <select name="marital_status">
                            <option value="single" <?= $user['marital_status'] == 'single' ? 'selected' : '' ?>>Single</option>
                            <option value="married" <?= $user['marital_status'] == 'married' ? 'selected' : '' ?>>Married</option>
                        </select>
                    </div>

                    <div class="form-group"><label>Gender</label>
                        <select name="gender">
                            <option value="male" <?= $user['gender'] == 'male' ? 'selected' : '' ?>>Male</option>
                            <option value="female" <?= $user['gender'] == 'female' ? 'selected' : '' ?>>Female</option>
                            <option value="other" <?= $user['gender'] == 'other' ? 'selected' : '' ?>>Other</option>
                        </select>
                    </div>

                    <div class="form-group"><label>Religion</label><input type="text" name="religion" value="<?= $user['religion'] ?>"></div>
                    <div class="form-group"><label>Role</label>
                        <select name="role">
                            <option value="admin" <?= $user['role'] == 'admin' ? 'selected' : '' ?>>Admin</option>
                            <option value="employee" <?= $user['role'] == 'employee' ? 'selected' : '' ?>>Employee</option>
                        </select>
                    </div>

                    <div class="form-group" style="grid-column: span 2;"><label>Address</label><textarea name="address"><?= $user['address'] ?></textarea></div>

                    <div class="form-group" style="grid-column: span 2;">
                        <label>Profile Photo</label>
                        <input type="file" name="photo" accept="image/*">
                        <?php if ($user['photo']): ?>
                            <img src="<?= $user['photo'] ?>" alt="Profile Photo">
                        <?php endif; ?>
                    </div>
                </div>

                <div style="margin-top: 20px;">
                    <button type="submit" class="btn">Update</button>
                    <a href="manage_users.php" class="btn" style="background: var(--danger); margin-left: 10px;">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
