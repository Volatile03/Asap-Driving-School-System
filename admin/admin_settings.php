<?php
session_start();
require_once 'db_connection.php';

// Check if admin is logged in and is super admin
if(!isset($_SESSION['admin_id'])) {
    header("Location: admin.php");
    exit();
}

$adminId = $_SESSION['admin_id'];
$adminName = $_SESSION['admin_name'];
$isSuperAdmin = isset($_SESSION['is_super_admin']) ? $_SESSION['is_super_admin'] : false;

// Get current settings from database
try {
    $stmt = $conn->prepare("SELECT setting_key, setting_value FROM system_settings");
    $stmt->execute();
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch(PDOException $e) {
    $error = "Error fetching settings: " . $e->getMessage();
}

// Handle form submissions
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Handle general settings update
    if(isset($_POST['update_general_settings'])) {
        try {
            $conn->beginTransaction();
            
            $stmt = $conn->prepare("INSERT INTO system_settings (setting_key, setting_value) 
                                  VALUES (:key, :value)
                                  ON DUPLICATE KEY UPDATE setting_value = :value");
            
            $stmt->execute([':key' => 'school_name', ':value' => $_POST['school_name']]);
            $stmt->execute([':key' => 'contact_email', ':value' => $_POST['contact_email']]);
            $stmt->execute([':key' => 'contact_phone', ':value' => $_POST['contact_phone']]);
            $stmt->execute([':key' => 'business_hours', ':value' => $_POST['business_hours']]);
            $stmt->execute([':key' => 'address', ':value' => $_POST['address']]);
            
            $conn->commit();
            $success = "General settings updated successfully!";
            
        } catch(PDOException $e) {
            $conn->rollBack();
            $error = "Error updating settings: " . $e->getMessage();
        }
        
        // Refresh settings
        try {
            $stmt = $conn->prepare("SELECT setting_key, setting_value FROM system_settings");
            $stmt->execute();
            $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch(PDOException $e) {
            $error = "Error refreshing settings: " . $e->getMessage();
        }
    }
    
    // Handle email settings update
    if(isset($_POST['update_email_settings'])) {
        try {
            $conn->beginTransaction();
            
            $stmt = $conn->prepare("INSERT INTO system_settings (setting_key, setting_value) 
                                  VALUES (:key, :value)
                                  ON DUPLICATE KEY UPDATE setting_value = :value");
            
            $stmt->execute([':key' => 'smtp_host', ':value' => $_POST['smtp_host']]);
            $stmt->execute([':key' => 'smtp_port', ':value' => $_POST['smtp_port']]);
            $stmt->execute([':key' => 'smtp_username', ':value' => $_POST['smtp_username']]);
            $stmt->execute([':key' => 'smtp_password', ':value' => $_POST['smtp_password']]);
            $stmt->execute([':key' => 'smtp_encryption', ':value' => $_POST['smtp_encryption']]);
            $stmt->execute([':key' => 'email_from', ':value' => $_POST['email_from']]);
            $stmt->execute([':key' => 'email_from_name', ':value' => $_POST['email_from_name']]);
            
            $conn->commit();
            $success = "Email settings updated successfully!";
            
        } catch(PDOException $e) {
            $conn->rollBack();
            $error = "Error updating email settings: " . $e->getMessage();
        }
        
        // Refresh settings
        try {
            $stmt = $conn->prepare("SELECT setting_key, setting_value FROM system_settings");
            $stmt->execute();
            $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch(PDOException $e) {
            $error = "Error refreshing settings: " . $e->getMessage();
        }
    }
    
    // Handle payment settings update
    if(isset($_POST['update_payment_settings'])) {
        try {
            $conn->beginTransaction();
            
            $stmt = $conn->prepare("INSERT INTO system_settings (setting_key, setting_value) 
                                  VALUES (:key, :value)
                                  ON DUPLICATE KEY UPDATE setting_value = :value");
            
            $stmt->execute([':key' => 'payment_currency', ':value' => $_POST['payment_currency']]);
            $stmt->execute([':key' => 'payment_methods', ':value' => implode(',', $_POST['payment_methods'] ?? [])]);
            $stmt->execute([':key' => 'mpesa_paybill', ':value' => $_POST['mpesa_paybill']]);
            $stmt->execute([':key' => 'mpesa_account', ':value' => $_POST['mpesa_account']]);
            $stmt->execute([':key' => 'bank_name', ':value' => $_POST['bank_name']]);
            $stmt->execute([':key' => 'bank_account', ':value' => $_POST['bank_account']]);
            $stmt->execute([':key' => 'bank_branch', ':value' => $_POST['bank_branch']]);
            
            $conn->commit();
            $success = "Payment settings updated successfully!";
            
            // Refresh settings
            $stmt = $conn->prepare("SELECT setting_key, setting_value FROM system_settings");
            $stmt->execute();
            $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            
        } catch(PDOException $e) {
            $conn->rollBack();
            $error = "Error updating payment settings: " . $e->getMessage();
        }
    }
    
    // Handle theme settings update
    if(isset($_POST['update_theme_settings'])) {
        try {
            $conn->beginTransaction();
            
            $stmt = $conn->prepare("INSERT INTO system_settings (setting_key, setting_value) 
                                  VALUES (:key, :value)
                                  ON DUPLICATE KEY UPDATE setting_value = :value");
            
            $stmt->execute([':key' => 'primary_color', ':value' => $_POST['primary_color']]);
            $stmt->execute([':key' => 'secondary_color', ':value' => $_POST['secondary_color']]);
            $stmt->execute([':key' => 'logo_url', ':value' => $_POST['logo_url']]);
            $stmt->execute([':key' => 'favicon_url', ':value' => $_POST['favicon_url']]);
            
            $conn->commit();
            $success = "Theme settings updated successfully!";
            
            // Refresh settings
            $stmt = $conn->prepare("SELECT setting_key, setting_value FROM system_settings");
            $stmt->execute();
            $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            
        } catch(PDOException $e) {
            $conn->rollBack();
            $error = "Error updating theme settings: " . $e->getMessage();
        }
    }
    
    // Handle password change
    if(isset($_POST['change_password'])) {
        $currentPassword = $_POST['current_password'];
        $newPassword = $_POST['new_password'];
        $confirmPassword = $_POST['confirm_password'];
        
        try {
            // Verify current password
            $stmt = $conn->prepare("SELECT u.password FROM users u JOIN admins a ON u.id = a.user_id WHERE a.id = ?");
            $stmt->execute([$adminId]);
            $admin = $stmt->fetch();
            
            if($admin && password_verify($currentPassword, $admin['password'])) {
                // Validate new password
                if($newPassword !== $confirmPassword) {
                    $error = "New passwords do not match";
                } elseif(strlen($newPassword) < 8) {
                    $error = "Password must be at least 8 characters long";
                } else {
                    // Update password
                    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE users u JOIN admins a ON u.id = a.user_id SET u.password = ? WHERE a.id = ?");
                    $stmt->execute([$hashedPassword, $adminId]);
                    
                    $success = "Password changed successfully!";
                }
            } else {
                $error = "Current password is incorrect";
            }
        } catch(PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
    
    // Handle email change
    if(isset($_POST['change_email'])) {
        $currentEmail = $_POST['current_email'];
        $newEmail = $_POST['new_email'];
        $password = $_POST['password'];
        
        try {
            // Verify current email and password
            $stmt = $conn->prepare("SELECT u.email, u.password FROM users u JOIN admins a ON u.id = a.user_id WHERE a.id = ?");
            $stmt->execute([$adminId]);
            $admin = $stmt->fetch();
            
            if(!$admin || $admin['email'] !== $currentEmail) {
                $error = "Current email is incorrect";
            } elseif(!password_verify($password, $admin['password'])) {
                $error = "Password is incorrect";
            } elseif(!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                $error = "Invalid email format";
            } else {
                // Check if new email already exists
                $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != (SELECT user_id FROM admins WHERE id = ?)");
                $stmt->execute([$newEmail, $adminId]);
                
                if($stmt->fetch()) {
                    $error = "Email is already in use by another account";
                } else {
                    // Update email
                    $stmt = $conn->prepare("UPDATE users u JOIN admins a ON u.id = a.user_id SET u.email = ? WHERE a.id = ?");
                    $stmt->execute([$newEmail, $adminId]);
                    
                    $success = "Email changed successfully!";
                }
            }
        } catch(PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Get current admin email
try {
    $stmt = $conn->prepare("SELECT u.email FROM users u JOIN admins a ON u.id = a.user_id WHERE a.id = ?");
    $stmt->execute([$adminId]);
    $currentAdminEmail = $stmt->fetch()['email'];
} catch(PDOException $e) {
    $error = "Error fetching current email: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Settings | Asap Driving School</title>
    <link rel="icon" href="/Asap/assets/img/icons/logo.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #28a745;
            --secondary: #ffffff;
            --dark: #343a40;
            --light: #f8f9fa;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            line-height: 1.6;
            color: #333;
            background-color: #f5f5f5;
        }
        
        /* Header Styles */
        header {
            background-color: var(--dark);
            color: var(--secondary);
            padding: 1rem 0;
        }
        
        .top-bar {
            display: flex;
            justify-content: space-between;
            padding: 0 5%;
            flex-wrap: wrap;
        }
        
        .contact-info {
            display: flex;
            gap: 1.5rem;
            align-items: center;
        }
        
        .contact-info i {
            color: var(--primary);
            margin-right: 0.5rem;
        }
        
        .social-links {
            display: flex;
            gap: 1rem;
            align-items: center;
        }
        
        .social-links a {
            color: var(--secondary);
            font-size: 1.1rem;
            transition: color 0.3s;
        }
        
        .social-links a:hover {
            color: var(--primary);
        }
        
        /* Navigation */
        nav {
            background-color: var(--secondary);
            padding: 1rem 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        
        .logo-img {
            height: 40px;
            width: auto;
        }
        
        .logo-text {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--primary);
        }
        
        .nav-links {
            display: flex;
            gap: 1.5rem;
        }
        
        .nav-links a {
            color: var(--dark);
            text-decoration: none;
            font-weight: 500;
            transition: color 0.3s;
        }
        
        .nav-links a:hover {
            color: var(--primary);
        }
        
        .nav-links a.active {
            color: var(--primary);
            font-weight: 600;
        }
        
        /* Dashboard Layout */
        .dashboard {
            display: grid;
            grid-template-columns: 250px 1fr;
            min-height: calc(100vh - 200px);
        }
        
        .sidebar {
            background-color: var(--dark);
            color: var(--secondary);
            padding: 2rem 1rem;
        }
        
        .sidebar-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .sidebar-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background-color: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--secondary);
        }
        
        .sidebar-user h3 {
            font-size: 1.1rem;
            margin-bottom: 0.2rem;
        }
        
        .sidebar-user p {
            font-size: 0.8rem;
            color: #aaa;
        }
        
        .sidebar-menu {
            display: grid;
            gap: 0.5rem;
        }
        
        .sidebar-menu a {
            color: var(--secondary);
            text-decoration: none;
            padding: 0.8rem 1rem;
            border-radius: 4px;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 0.8rem;
        }
        
        .sidebar-menu a:hover, .sidebar-menu a.active {
            background-color: var(--primary);
        }
        
        .sidebar-menu i {
            width: 20px;
            text-align: center;
        }
        
        .main-content {
            padding: 2rem;
            background-color: var(--light);
        }
        
        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }
        
        .dashboard-header h1 {
            color: var(--dark);
        }
        
        /* Forms */
        .form-container {
            background: var(--secondary);
            padding: 2rem;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }
        
        .account-form {
            background: var(--secondary);
            padding: 2rem;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }
        
        .form-title {
            margin-bottom: 1.5rem;
            color: var(--dark);
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #eee;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: var(--dark);
        }
        
        .form-group input, 
        .form-group select, 
        .form-group textarea {
            width: 100%;
            padding: 0.8rem;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 1rem;
        }
        
        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
        }
        
        .form-checkbox {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
        }
        
        .form-checkbox input {
            width: auto;
        }
        
        .color-preview {
            width: 30px;
            height: 30px;
            border-radius: 4px;
            display: inline-block;
            vertical-align: middle;
            margin-left: 10px;
            border: 1px solid #ddd;
        }
        
        .btn {
            display: inline-block;
            background-color: var(--primary);
            color: var(--secondary);
            padding: 0.8rem 1.5rem;
            border: none;
            border-radius: 4px;
            text-decoration: none;
            font-weight: bold;
            transition: all 0.3s;
            cursor: pointer;
        }
        
        .btn:hover {
            background-color: #218838;
            transform: translateY(-2px);
        }
        
        /* Tabs */
        .tabs {
            display: flex;
            border-bottom: 1px solid #ddd;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }
        
        .tab {
            padding: 0.8rem 1.5rem;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            transition: all 0.3s;
        }
        
        .tab:hover {
            background-color: #f8f9fa;
        }
        
        .tab.active {
            border-bottom-color: var(--primary);
            font-weight: 600;
            color: var(--primary);
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
        }
        
        /* Alerts */
        .alert {
            padding: 1rem;
            margin-bottom: 1.5rem;
            border-radius: 4px;
        }
        
        .alert-success {
            background-color: #d4edda;
            color: #155724;
        }
        
        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        /* Password strength meter */
        .password-strength {
            margin-top: 0.5rem;
            font-size: 0.8rem;
        }
        
        .strength-weak {
            color: #dc3545;
        }
        
        .strength-medium {
            color: #ffc107;
        }
        
        .strength-strong {
            color: #28a745;
        }
        
        /* Footer */
        footer {
            background-color: var(--dark);
            color: var(--secondary);
            padding: 4rem 5% 0;
        }
        
        .footer-content {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 2.5rem;
            margin-bottom: 3rem;
        }
        
        .footer-section h4 {
            margin-bottom: 1.5rem;
            color: var(--primary);
            font-size: 1.2rem;
        }
        
        .footer-section p {
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .footer-section i {
            color: var(--primary);
            width: 1.2rem;
        }
        
        .footer-links {
            display: grid;
            gap: 0.8rem;
        }
        
        .footer-links a {
            color: var(--secondary);
            text-decoration: none;
            transition: color 0.3s;
        }
        
        .footer-links a:hover {
            color: var(--primary);
        }
        
        .social-icons {
            display: flex;
            gap: 1rem;
            margin-top: 1.5rem;
        }
        
        .social-icons a {
            color: var(--secondary);
            font-size: 1.3rem;
            transition: color 0.3s;
        }
        
        .social-icons a:hover {
            color: var(--primary);
        }
        
        .copyright {
            text-align: center;
            padding: 1.5rem;
            background-color: #222;
            color: var(--secondary);
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .dashboard {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                display: none;
            }
        }
        
        @media (max-width: 768px) {
            .top-bar {
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }
            
            .contact-info {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .nav-links {
                gap: 1rem;
                flex-wrap: wrap;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header>
        <div class="top-bar">
            <div class="contact-info">
                <span><i class="fas fa-map-marker-alt"></i> Langata, Nairobi County, Kenya</span>
                <span><i class="fas fa-clock"></i> Mon-Fri: 8:00 AM - 4:00 PM</span>
                <span><i class="fas fa-phone-alt"></i> +254 791 532 156</span>
            </div>
            <div class="social-links">
                <a href="https://www.facebook.com/kiarie03" target="_blank" title="Facebook"><i class="fab fa-facebook-f"></i></a>
                <a href="https://twitter.com/volatile_3" target="_blank" title="Twitter"><i class="fab fa-twitter"></i></a>
                <a href="https://www.instagram.com/kiarie_03" target="_blank" title="Instagram"><i class="fab fa-instagram"></i></a>
                <a href="https://www.linkedin.com/in/kiarie_03" target="_blank" title="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
                <a href="https://wa.me/254791532156" target="_blank" title="WhatsApp"><i class="fab fa-whatsapp"></i></a>
            </div>
        </div>
    </header>

    <!-- Navigation -->
    <nav>
        <a href="index.php" class="logo">
            <img src="/Asap/assets/img/icons/logo.png" alt="Asap Driving School Logo" class="logo-img">
            <span class="logo-text">Asap Driving School</span>
        </a>
        <div class="nav-links">
            <a href="index.php">Home</a>
            <a href="about.php">About</a>
            <a href="courses.php">Courses</a>
            <a href="appointment.php">Appointment</a>
            <a href="contact.php">Contact</a>
            <a href="logout.php">Logout</a>
        </div>
    </nav>

    <!-- Dashboard Content -->
    <div class="dashboard">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <div class="sidebar-avatar">
                    <?php echo strtoupper(substr($adminName, 0, 1)); ?>
                </div>
                <div class="sidebar-user">
                    <h3><?php echo htmlspecialchars($adminName); ?></h3>
                    <p><?php echo $isSuperAdmin ? 'Super Admin' : 'Admin'; ?></p>
                </div>
            </div>
            
            <div class="sidebar-menu">
                <a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="admin_students.php"><i class="fas fa-users"></i> Students</a>
                <a href="admin_instructors.php"><i class="fas fa-chalkboard-teacher"></i> Instructors</a>
                <a href="admin_courses.php"><i class="fas fa-book"></i> Courses</a>
                <a href="admin_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a>
                <a href="admin_payments.php"><i class="fas fa-credit-card"></i> Payments</a>
                <a href="admin_reports.php"><i class="fas fa-chart-bar"></i> Reports</a>
                <?php if($isSuperAdmin): ?>
                    <a href="admin_vehicles.php"><i class="fas fa-car"></i> Vehicles</a>
                    <a href="admin_settings.php" class="active"><i class="fas fa-cog"></i> Settings</a>
                    <a href="admin_users.php"><i class="fas fa-user-shield"></i> Admin Users</a>
                    <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <div class="dashboard-header">
                <h1>System Settings</h1>
                <div>
                    <span>Welcome, <?php echo htmlspecialchars($adminName); ?></span>
                </div>
            </div>

            <?php if(isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if(isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>

            <!-- Settings Tabs -->
            <div class="tabs">
                <div class="tab active" onclick="openTab(event, 'general-settings')">General</div>
                <div class="tab" onclick="openTab(event, 'email-settings')">Email</div>
                <div class="tab" onclick="openTab(event, 'payment-settings')">Payments</div>
                <div class="tab" onclick="openTab(event, 'theme-settings')">Theme</div>
                <div class="tab" onclick="openTab(event, 'account-settings')">Account</div>
            </div>

            <!-- General Settings Tab -->
            <div id="general-settings" class="tab-content active">
                <div class="form-container">
                    <h3 class="form-title">General Settings</h3>
                    <form method="POST">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="school_name">School Name</label>
                                <input type="text" id="school_name" name="school_name" value="<?php echo htmlspecialchars($settings['school_name'] ?? 'Asap Driving School'); ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="contact_email">Contact Email</label>
                                <input type="email" id="contact_email" name="contact_email" value="<?php echo htmlspecialchars($settings['contact_email'] ?? 'kvolatile2@gmail.com'); ?>" required>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="contact_phone">Contact Phone</label>
                                <input type="tel" id="contact_phone" name="contact_phone" value="<?php echo htmlspecialchars($settings['contact_phone'] ?? '+254 791 532 156'); ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="business_hours">Business Hours</label>
                                <input type="text" id="business_hours" name="business_hours" value="<?php echo htmlspecialchars($settings['business_hours'] ?? 'Mon-Fri: 8:00 AM - 4:00 PM'); ?>" required>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="address">Address</label>
                            <textarea id="address" name="address" required><?php echo htmlspecialchars($settings['address'] ?? 'Langata, Nairobi County, Kenya'); ?></textarea>
                        </div>
                        
                        <button type="submit" name="update_general_settings" class="btn">Save General Settings</button>
                    </form>
                </div>
            </div>

            <!-- Email Settings Tab -->
            <div id="email-settings" class="tab-content">
                <div class="form-container">
                    <h3 class="form-title">Email Settings</h3>
                    <form method="POST">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="smtp_host">SMTP Host</label>
                                <input type="text" id="smtp_host" name="smtp_host" value="<?php echo htmlspecialchars($settings['smtp_host'] ?? 'smtp.example.com'); ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="smtp_port">SMTP Port</label>
                                <input type="number" id="smtp_port" name="smtp_port" value="<?php echo htmlspecialchars($settings['smtp_port'] ?? '587'); ?>" required>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="smtp_username">SMTP Username</label>
                                <input type="text" id="smtp_username" name="smtp_username" value="<?php echo htmlspecialchars($settings['smtp_username'] ?? 'username@example.com'); ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="smtp_password">SMTP Password</label>
                                <input type="password" id="smtp_password" name="smtp_password" value="<?php echo htmlspecialchars($settings['smtp_password'] ?? ''); ?>" required>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="smtp_encryption">SMTP Encryption</label>
                                <select id="smtp_encryption" name="smtp_encryption" required>
                                    <option value="tls" <?php echo ($settings['smtp_encryption'] ?? 'tls') === 'tls' ? 'selected' : ''; ?>>TLS</option>
                                    <option value="ssl" <?php echo ($settings['smtp_encryption'] ?? 'tls') === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                                    <option value="" <?php echo ($settings['smtp_encryption'] ?? 'tls') === '' ? 'selected' : ''; ?>>None</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="email_from">From Email</label>
                                <input type="email" id="email_from" name="email_from" value="<?php echo htmlspecialchars($settings['email_from'] ?? 'noreply@asapdrivingschool.com'); ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="email_from_name">From Name</label>
                                <input type="text" id="email_from_name" name="email_from_name" value="<?php echo htmlspecialchars($settings['email_from_name'] ?? 'Asap Driving School'); ?>" required>
                            </div>
                        </div>
                        
                        <button type="submit" name="update_email_settings" class="btn">Save Email Settings</button>
                    </form>
                </div>
            </div>

            <!-- Payment Settings Tab -->
            <div id="payment-settings" class="tab-content">
                <div class="form-container">
                    <h3 class="form-title">Payment Settings</h3>
                    <form method="POST">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="payment_currency">Currency</label>
                                <select id="payment_currency" name="payment_currency" required>
                                    <option value="KES" <?php echo ($settings['payment_currency'] ?? 'KES') === 'KES' ? 'selected' : ''; ?>>Kenyan Shilling (KES)</option>
                                    <option value="USD" <?php echo ($settings['payment_currency'] ?? 'KES') === 'USD' ? 'selected' : ''; ?>>US Dollar (USD)</option>
                                    <option value="EUR" <?php echo ($settings['payment_currency'] ?? 'KES') === 'EUR' ? 'selected' : ''; ?>>Euro (EUR)</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label>Payment Methods</label>
                            <div class="form-checkbox">
                                <input type="checkbox" id="method_mpesa" name="payment_methods[]" value="mpesa" <?php echo isset($settings['payment_methods']) && strpos($settings['payment_methods'], 'mpesa') !== false ? 'checked' : ''; ?>>
                                <label for="method_mpesa">M-Pesa</label>
                            </div>
                            <div class="form-checkbox">
                                <input type="checkbox" id="method_bank" name="payment_methods[]" value="bank" <?php echo isset($settings['payment_methods']) && strpos($settings['payment_methods'], 'bank') !== false ? 'checked' : ''; ?>>
                                <label for="method_bank">Bank Transfer</label>
                            </div>
                            <div class="form-checkbox">
                                <input type="checkbox" id="method_cash" name="payment_methods[]" value="cash" <?php echo isset($settings['payment_methods']) && strpos($settings['payment_methods'], 'cash') !== false ? 'checked' : ''; ?>>
                                <label for="method_cash">Cash</label>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="mpesa_paybill">M-Pesa Paybill Number</label>
                                <input type="text" id="mpesa_paybill" name="mpesa_paybill" value="<?php echo htmlspecialchars($settings['mpesa_paybill'] ?? ''); ?>">
                            </div>
                            <div class="form-group">
                                <label for="mpesa_account">M-Pesa Account Number</label>
                                <input type="text" id="mpesa_account" name="mpesa_account" value="<?php echo htmlspecialchars($settings['mpesa_account'] ?? ''); ?>">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="bank_name">Bank Name</label>
                                <input type="text" id="bank_name" name="bank_name" value="<?php echo htmlspecialchars($settings['bank_name'] ?? ''); ?>">
                            </div>
                            <div class="form-group">
                                <label for="bank_account">Bank Account Number</label>
                                <input type="text" id="bank_account" name="bank_account" value="<?php echo htmlspecialchars($settings['bank_account'] ?? ''); ?>">
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="bank_branch">Bank Branch</label>
                            <input type="text" id="bank_branch" name="bank_branch" value="<?php echo htmlspecialchars($settings['bank_branch'] ?? ''); ?>">
                        </div>
                        
                        <button type="submit" name="update_payment_settings" class="btn">Save Payment Settings</button>
                    </form>
                </div>
            </div>

            <!-- Theme Settings Tab -->
            <div id="theme-settings" class="tab-content">
                <div class="form-container">
                    <h3 class="form-title">Theme Settings</h3>
                    <form method="POST">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="primary_color">Primary Color</label>
                                <input type="color" id="primary_color" name="primary_color" value="<?php echo htmlspecialchars($settings['primary_color'] ?? '#28a745'); ?>">
                                <span class="color-preview" style="background-color: <?php echo htmlspecialchars($settings['primary_color'] ?? '#28a745'); ?>"></span>
                            </div>
                            <div class="form-group">
                                <label for="secondary_color">Secondary Color</label>
                                <input type="color" id="secondary_color" name="secondary_color" value="<?php echo htmlspecialchars($settings['secondary_color'] ?? '#ffffff'); ?>">
                                <span class="color-preview" style="background-color: <?php echo htmlspecialchars($settings['secondary_color'] ?? '#ffffff'); ?>"></span>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="logo_url">Logo URL</label>
                                <input type="text" id="logo_url" name="logo_url" value="<?php echo htmlspecialchars($settings['logo_url'] ?? '/Asap/assets/img/icons/logo.png'); ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="favicon_url">Favicon URL</label>
                                <input type="text" id="favicon_url" name="favicon_url" value="<?php echo htmlspecialchars($settings['favicon_url'] ?? '/Asap/assets/img/icons/logo.png'); ?>" required>
                            </div>
                        </div>
                        
                        <button type="submit" name="update_theme_settings" class="btn">Save Theme Settings</button>
                    </form>
                </div>
            </div>

            <!-- Account Settings Tab -->
            <div id="account-settings" class="tab-content">
                <div class="account-form">
                    <h3><i class="fas fa-key"></i> Change Password</h3>
                    <form method="POST">
                        <div class="form-group">
                            <label for="current_password">Current Password</label>
                            <input type="password" id="current_password" name="current_password" required>
                        </div>
                        <div class="form-group">
                            <label for="new_password">New Password</label>
                            <input type="password" id="new_password" name="new_password" required oninput="checkPasswordStrength(this.value)">
                            <div id="passwordStrength" class="password-strength"></div>
                        </div>
                        <div class="form-group">
                            <label for="confirm_password">Confirm New Password</label>
                            <input type="password" id="confirm_password" name="confirm_password" required>
                        </div>
                        <button type="submit" name="change_password" class="btn">Change Password</button>
                    </form>
                </div>

                <div class="account-form">
                    <h3><i class="fas fa-envelope"></i> Change Email</h3>
                    <form method="POST">
                        <div class="form-group">
                            <label for="current_email">Current Email</label>
                            <input type="email" id="current_email" name="current_email" value="<?php echo htmlspecialchars($currentAdminEmail ?? ''); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="new_email">New Email</label>
                            <input type="email" id="new_email" name="new_email" required>
                        </div>
                        <div class="form-group">
                            <label for="password">Password</label>
                            <input type="password" id="password" name="password" required>
                        </div>
                        <button type="submit" name="change_email" class="btn">Change Email</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer>
        <div class="footer-content">
            <div class="footer-section">
                <h4>About Us</h4>
                <p>Asap Driving School is committed to providing quality driver education that empowers students to become safe and responsible drivers.</p>
                <div class="social-icons">
                    <a href="https://www.facebook.com/kiarie03" target="_blank" title="Facebook"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://twitter.com/volatile_3" target="_blank" title="Twitter"><i class="fab fa-twitter"></i></a>
                    <a href="https://www.instagram.com/kiarie_03" target="_blank" title="Instagram"><i class="fab fa-instagram"></i></a>
                </div>
            </div>
            <div class="footer-section">
                <h4>Quick Links</h4>
                <div class="footer-links">
                    <a href="index.php">Home</a>
                    <a href="about.php">About Us</a>
                    <a href="courses.php">Courses</a>
                    <a href="appointment.php">Book Appointment</a>
                    <a href="contact.php">Contact Us</a>
                </div>
            </div>
            <div class="footer-section">
                <h4>Contact Info</h4>
                <p><i class="fas fa-map-marker-alt"></i> Langata, Nairobi County, Kenya</p>
                <p><i class="fas fa-phone-alt"></i> +254 791 532 156</p>
                <p><i class="fas fa-envelope"></i> kvolatile2@gmail.com</p>
                <p><i class="fas fa-clock"></i> Mon-Fri: 8:00 AM - 4:00 PM</p>
            </div>
        </div>
        <div class="copyright">
            &copy; <?php echo date('Y'); ?> Asap Driving School. All Rights Reserved.
        </div>
    </footer>

    <script>
        // Tab functionality
        function openTab(evt, tabName) {
            const tabContents = document.getElementsByClassName("tab-content");
            for (let i = 0; i < tabContents.length; i++) {
                tabContents[i].classList.remove("active");
            }
            
            const tabs = document.getElementsByClassName("tab");
            for (let i = 0; i < tabs.length; i++) {
                tabs[i].classList.remove("active");
            }
            
            document.getElementById(tabName).classList.add("active");
            evt.currentTarget.classList.add("active");
        }
        
        // Update color preview when color input changes
        document.getElementById('primary_color')?.addEventListener('input', function() {
            document.querySelectorAll('.color-preview')[0].style.backgroundColor = this.value;
        });
        
        document.getElementById('secondary_color')?.addEventListener('input', function() {
            document.querySelectorAll('.color-preview')[1].style.backgroundColor = this.value;
        });
        
        // Password strength checker
        function checkPasswordStrength(password) {
            const strengthText = document.getElementById('passwordStrength');
            let strength = 0;
            
            if (password.length >= 8) strength++;
            if (password.length >= 12) strength++;
            
            if (password.match(/([a-z].*[A-Z])|([A-Z].*[a-z])/)) strength++;
            
            if (password.match(/([0-9])/)) strength++;
            
            if (password.match(/([!,%,&,@,#,$,^,*,?,_,~])/)) strength++;
            
            if (strength <= 2) {
                strengthText.textContent = "Weak password";
                strengthText.className = "password-strength strength-weak";
            } else if (strength <= 4) {
                strengthText.textContent = "Medium strength password";
                strengthText.className = "password-strength strength-medium";
            } else {
                strengthText.textContent = "Strong password";
                strengthText.className = "password-strength strength-strong";
            }
        }
    </script>
</body>
</html>