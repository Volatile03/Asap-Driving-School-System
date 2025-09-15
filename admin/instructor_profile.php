<?php
session_start();
require_once 'db_connection.php';
require_once 'auth.php';
verifyInstructor();

// Check if user is logged in and is an instructor
if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Get instructor information
$instructorData = [];
try {
    $stmt = $conn->prepare("SELECT i.*, u.first_name, u.last_name, u.email, u.phone, u.dob FROM instructors i JOIN users u ON i.user_id = u.id WHERE i.user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $instructorData = $stmt->fetch();
    
    if(!$instructorData) {
        header("Location: dashboard.php");
        exit();
    }
} catch(PDOException $e) {
    die("Error checking instructor status: " . $e->getMessage());
}

// Get courses taught by this instructor
$coursesTaught = [];
try {
    $stmt = $conn->prepare("
        SELECT c.id, c.name, c.description, COUNT(a.id) as student_count
        FROM courses c
        JOIN appointments a ON c.id = a.course_id
        WHERE a.instructor_id = ?
        GROUP BY c.id
    ");
    $stmt->execute([$instructorData['id']]);
    $coursesTaught = $stmt->fetchAll();
} catch(PDOException $e) {
    // Silently fail - not critical for profile display
}

// Handle profile update
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $phone = trim($_POST['phone']);
    $bio = trim($_POST['bio']);
    $specialization = trim($_POST['specialization']);
    $years_experience = trim($_POST['years_experience']);
    
    try {
        // Start transaction
        $conn->beginTransaction();
        
        // Update users table
        $stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ?, phone = ? WHERE id = ?");
        $stmt->execute([$first_name, $last_name, $phone, $_SESSION['user_id']]);
        
        // Update instructors table
        $stmt = $conn->prepare("UPDATE instructors SET bio = ?, specialization = ?, years_experience = ? WHERE user_id = ?");
        $stmt->execute([$bio, $specialization, $years_experience, $_SESSION['user_id']]);
        
        $conn->commit();
        $success = "Profile updated successfully!";
        
        // Refresh instructor data
        $stmt = $conn->prepare("SELECT i.*, u.first_name, u.last_name, u.email, u.phone, u.dob FROM instructors i JOIN users u ON i.user_id = u.id WHERE i.user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $instructorData = $stmt->fetch();
        
    } catch(PDOException $e) {
        $conn->rollBack();
        $error = "Error updating profile: " . $e->getMessage();
    }
}

// Handle password change
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Verify current password
    try {
        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        
        if(!password_verify($current_password, $user['password'])) {
            $password_error = "Current password is incorrect";
        } elseif($new_password !== $confirm_password) {
            $password_error = "New passwords do not match";
        } elseif(strlen($new_password) < 8) {
            $password_error = "Password must be at least 8 characters";
        } else {
            // Update password
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashed_password, $_SESSION['user_id']]);
            $password_success = "Password changed successfully!";
        }
    } catch(PDOException $e) {
        $password_error = "Error changing password: " . $e->getMessage();
    }
}

// Handle email change
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_email'])) {
    $current_email = trim($_POST['current_email']);
    $new_email = trim($_POST['new_email']);
    $password = $_POST['password'];
    
    try {
        // Verify current email and password
        $stmt = $conn->prepare("SELECT email, password FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        
        if(!$user || $user['email'] !== $current_email) {
            $email_error = "Current email is incorrect";
        } elseif(!password_verify($password, $user['password'])) {
            $email_error = "Password is incorrect";
        } elseif(!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
            $email_error = "Invalid email format";
        } else {
            // Check if new email already exists
            $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$new_email, $_SESSION['user_id']]);
            
            if($stmt->fetch()) {
                $email_error = "Email is already in use by another account";
            } else {
                // Update email
                $stmt = $conn->prepare("UPDATE users SET email = ? WHERE id = ?");
                $stmt->execute([$new_email, $_SESSION['user_id']]);
                
                $email_success = "Email changed successfully!";
                
                // Refresh instructor data
                $stmt = $conn->prepare("SELECT i.*, u.first_name, u.last_name, u.email, u.phone, u.dob FROM instructors i JOIN users u ON i.user_id = u.id WHERE i.user_id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $instructorData = $stmt->fetch();
            }
        }
    } catch(PDOException $e) {
        $email_error = "Error changing email: " . $e->getMessage();
    }
}

// Get unread message count for the instructor
$unreadCount = 0;
try {
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM messages WHERE receiver_id = ? AND is_read = 0");
    $stmt->execute([$_SESSION['user_id']]);
    $result = $stmt->fetch();
    $unreadCount = $result['count'];
} catch(PDOException $e) {
    // Silently fail
}

// Get upcoming lessons count
$upcomingLessons = 0;
try {
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM appointments WHERE instructor_id = ? AND appointment_date >= CURDATE()");
    $stmt->execute([$instructorData['id']]);
    $result = $stmt->fetch();
    $upcomingLessons = $result['count'];
} catch(PDOException $e) {
    // Silently fail
}

// Get total students count
$totalStudents = 0;
try {
    $stmt = $conn->prepare("SELECT COUNT(DISTINCT user_id) as count FROM appointments WHERE instructor_id = ?");
    $stmt->execute([$instructorData['id']]);
    $result = $stmt->fetch();
    $totalStudents = $result['count'];
} catch(PDOException $e) {
    // Silently fail
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | Asap Driving School</title>
    <meta name="description" content="Instructor profile management for Asap Driving School">
    <link rel="icon" href="/Asap/assets/img/icons/logo.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #28a745;
            --secondary: #ffffff;
            --dark: #343a40;
            --light: #f8f9fa;
            --danger: #dc3545;
            --warning: #ffc107;
            --info: #17a2b8;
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
            display: flex;
            min-height: calc(100vh - 150px);
        }
        
        .sidebar {
            width: 250px;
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
            display: flex;
            align-items: center;
            gap: 0.8rem;
            transition: all 0.3s;
        }
        
        .sidebar-menu a:hover, .sidebar-menu a.active {
            background-color: var(--primary);
        }
        
        .sidebar-menu a i {
            width: 20px;
            text-align: center;
        }
        
        .badge {
            background-color: var(--primary);
            color: white;
            border-radius: 10px;
            padding: 0.2rem 0.5rem;
            font-size: 0.7rem;
            margin-left: auto;
        }
        
        .main-content {
            flex: 1;
            padding: 2rem;
            background-color: var(--light);
        }
        
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }
        
        .page-header h1 {
            color: var(--dark);
            font-size: 1.8rem;
        }
        
        /* Profile Layout */
        .profile-container {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 2rem;
        }
        
        .profile-card {
            background: var(--secondary);
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            padding: 2rem;
            text-align: center;
            margin-bottom: 2rem;
        }
        
        .profile-avatar {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            background-color: var(--primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 4rem;
            margin: 0 auto 1.5rem;
            text-transform: uppercase;
        }
        
        .profile-name {
            font-size: 1.5rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
        }
        
        .profile-title {
            color: var(--primary);
            margin-bottom: 1.5rem;
            font-weight: 500;
        }
        
        .profile-stats {
            margin-top: 2rem;
        }
        
        .profile-stat {
            display: flex;
            justify-content: space-between;
            padding: 0.8rem 0;
            border-bottom: 1px solid #eee;
        }
        
        .profile-stat:last-child {
            border-bottom: none;
        }
        
        .profile-stat-label {
            color: #666;
        }
        
        .profile-stat-value {
            font-weight: 500;
        }
        
        .profile-content {
            background: var(--secondary);
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            padding: 2rem;
        }
        
        .profile-section {
            margin-bottom: 2.5rem;
        }
        
        .profile-section:last-child {
            margin-bottom: 0;
        }
        
        .profile-section-header {
            font-size: 1.3rem;
            font-weight: bold;
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #eee;
            color: var(--dark);
        }
        
        /* Forms */
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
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
            min-height: 120px;
            resize: vertical;
        }
        
        .password-toggle {
            position: relative;
        }
        
        .password-toggle i {
            position: absolute;
            right: 10px;
            top: 38px;
            cursor: pointer;
            color: #999;
        }
        
        /* Courses */
        .courses-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-top: 1.5rem;
        }
        
        .course-card {
            background: var(--light);
            border-radius: 8px;
            padding: 1.5rem;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        
        .course-card:hover {
            transform: translateY(-5px);
        }
        
        .course-name {
            font-weight: bold;
            margin-bottom: 0.5rem;
            color: var(--dark);
        }
        
        .course-description {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 1rem;
        }
        
        .course-stats {
            display: flex;
            justify-content: space-between;
            font-size: 0.8rem;
            color: #666;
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
        
        /* Buttons */
        .btn {
            display: inline-block;
            background-color: var(--primary);
            color: var(--secondary);
            padding: 0.8rem 1.5rem;
            border: none;
            border-radius: 4px;
            text-decoration: none;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn:hover {
            background-color: #218838;
            transform: translateY(-2px);
        }
        
        .btn-outline {
            background-color: transparent;
            border: 1px solid var(--primary);
            color: var(--primary);
        }
        
        .btn-outline:hover {
            background-color: var(--primary);
            color: var(--secondary);
        }
        
        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.8rem;
        }
        
        /* Tabs */
        .tabs {
            display: flex;
            border-bottom: 1px solid #ddd;
            margin-bottom: 1.5rem;
        }
        
        .tab {
            padding: 0.8rem 1.5rem;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            transition: all 0.3s;
        }
        
        .tab.active {
            border-bottom-color: var(--primary);
            color: var(--primary);
            font-weight: bold;
        }
        
        .tab:hover:not(.active) {
            border-bottom-color: #ccc;
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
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
            margin-top: 1rem;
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
            
            .social-links {
                justify-content: center;
                margin-top: 1rem;
            }
            
            .nav-links {
                gap: 1rem;
                flex-wrap: wrap;
                justify-content: center;
            }
            
            .dashboard {
                flex-direction: column;
            }
            
            .sidebar {
                width: 100%;
                padding: 1rem;
            }
            
            .sidebar-menu {
                grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            }
            
            .profile-container {
                grid-template-columns: 1fr;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .footer-content {
                grid-template-columns: 1fr;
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

    <!-- Dashboard -->
    <div class="dashboard">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <div class="sidebar-avatar">
                    <?php echo strtoupper(substr($instructorData['first_name'], 0, 1)) . strtoupper(substr($instructorData['last_name'], 0, 1)); ?>
                </div>
                <div class="sidebar-user">
                    <h3><?php echo htmlspecialchars($instructorData['first_name'] . ' ' . $instructorData['last_name']); ?></h3>
                    <p>Instructor</p>
                </div>
            </div>
            
            <div class="sidebar-menu">
                <a href="instructor.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="instructor_students.php"><i class="fas fa-users"></i> My Students</a>
                <a href="progress_update.php"><i class="fas fa-chart-line"></i> Update Progress</a>
                <a href="instructor_schedule.php"><i class="fas fa-calendar-alt"></i> Schedule</a>
                <a href="instructor_messages.php"><i class="fas fa-envelope"></i> Messages <?php if($unreadCount > 0): ?><span class="badge"><?php echo $unreadCount; ?></span><?php endif; ?></a>
                <a href="instructor_profile.php" class="active"><i class="fas fa-user"></i> Profile</a>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="page-header">
                <h1>My Profile</h1>
                <div>
                    <span>Today: <?php echo date('F j, Y'); ?></span>
                </div>
            </div>
            
            <?php if(isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if(isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="profile-container">
                <!-- Profile Sidebar -->
                <div>
                    <div class="profile-card">
                        <div class="profile-avatar">
                            <?php echo strtoupper(substr($instructorData['first_name'], 0, 1) . strtoupper(substr($instructorData['last_name'], 0, 1))); ?>
                        </div>
                        <h2 class="profile-name"><?php echo htmlspecialchars($instructorData['first_name'] . ' ' . $instructorData['last_name']); ?></h2>
                        <p class="profile-title">Certified Driving Instructor</p>
                        
                        <div class="profile-stats">
                            <div class="profile-stat">
                                <span class="profile-stat-label">Experience:</span>
                                <span class="profile-stat-value"><?php echo htmlspecialchars($instructorData['years_experience'] ?? '0'); ?> years</span>
                            </div>
                            <div class="profile-stat">
                                <span class="profile-stat-label">Rating:</span>
                                <span class="profile-stat-value">4.8 <i class="fas fa-star" style="color: gold;"></i></span>
                            </div>
                            <div class="profile-stat">
                                <span class="profile-stat-label">Students:</span>
                                <span class="profile-stat-value"><?php echo $totalStudents; ?></span>
                            </div>
                            <div class="profile-stat">
                                <span class="profile-stat-label">Upcoming:</span>
                                <span class="profile-stat-value"><?php echo $upcomingLessons; ?> lessons</span>
                            </div>
                        </div>
                    </div>
                    
                    <?php if(!empty($coursesTaught)): ?>
                    <div class="profile-card">
                        <h3 class="profile-section-header">Courses I Teach</h3>
                        <div class="courses-grid">
                            <?php foreach($coursesTaught as $course): ?>
                                <div class="course-card">
                                    <div class="course-name"><?php echo htmlspecialchars($course['name']); ?></div>
                                    <div class="course-description"><?php echo htmlspecialchars(substr($course['description'], 0, 100)); ?>...</div>
                                    <div class="course-stats">
                                        <span><?php echo $course['student_count']; ?> students</span>
                                        <span><i class="fas fa-star" style="color: gold;"></i> 4.8</span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Profile Content -->
                <div class="profile-content">
                    <div class="tabs">
                        <div class="tab active" onclick="openTab(event, 'personal-info')">Personal Info</div>
                        <div class="tab" onclick="openTab(event, 'password')">Password</div>
                        <div class="tab" onclick="openTab(event, 'email')">Email</div>
                    </div>
                    
                    <!-- Personal Information Tab -->
                    <div id="personal-info" class="tab-content active">
                        <form method="POST">
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="first_name">First Name</label>
                                    <input type="text" id="first_name" name="first_name" value="<?php echo htmlspecialchars($instructorData['first_name']); ?>" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="last_name">Last Name</label>
                                    <input type="text" id="last_name" name="last_name" value="<?php echo htmlspecialchars($instructorData['last_name']); ?>" required>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="phone">Phone Number</label>
                                    <input type="tel" id="phone" name="phone" value="<?php echo htmlspecialchars($instructorData['phone']); ?>" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="years_experience">Years of Experience</label>
                                    <input type="number" id="years_experience" name="years_experience" min="0" value="<?php echo htmlspecialchars($instructorData['years_experience']); ?>" required>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="specialization">Specialization</label>
                                <input type="text" id="specialization" name="specialization" value="<?php echo htmlspecialchars($instructorData['specialization']); ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="bio">Bio</label>
                                <textarea id="bio" name="bio" required><?php echo htmlspecialchars($instructorData['bio']); ?></textarea>
                            </div>
                            
                            <button type="submit" name="update_profile" class="btn">Update Profile</button>
                        </form>
                    </div>
                    
                    <!-- Password Tab -->
                    <div id="password" class="tab-content">
                        <?php if(isset($password_success)): ?>
                            <div class="alert alert-success"><?php echo $password_success; ?></div>
                        <?php endif; ?>
                        
                        <?php if(isset($password_error)): ?>
                            <div class="alert alert-error"><?php echo $password_error; ?></div>
                        <?php endif; ?>
                        
                        <form method="POST">
                            <div class="form-group password-toggle">
                                <label for="current_password">Current Password</label>
                                <input type="password" id="current_password" name="current_password" required>
                                <i class="fas fa-eye" onclick="togglePassword('current_password')"></i>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group password-toggle">
                                    <label for="new_password">New Password</label>
                                    <input type="password" id="new_password" name="new_password" required minlength="8">
                                    <i class="fas fa-eye" onclick="togglePassword('new_password')"></i>
                                </div>
                                
                                <div class="form-group password-toggle">
                                    <label for="confirm_password">Confirm Password</label>
                                    <input type="password" id="confirm_password" name="confirm_password" required>
                                    <i class="fas fa-eye" onclick="togglePassword('confirm_password')"></i>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <div class="password-requirements">
                                    <p><strong>Password Requirements:</strong></p>
                                    <ul>
                                        <li>At least 8 characters long</li>
                                        <li>Contains uppercase and lowercase letters</li>
                                        <li>Contains at least one number</li>
                                        <li>Contains at least one special character</li>
                                    </ul>
                                </div>
                            </div>
                            
                            <button type="submit" name="change_password" class="btn">Change Password</button>
                        </form>
                    </div>
                    
                    <!-- Email Tab -->
                    <div id="email" class="tab-content">
                        <?php if(isset($email_success)): ?>
                            <div class="alert alert-success"><?php echo $email_success; ?></div>
                        <?php endif; ?>
                        
                        <?php if(isset($email_error)): ?>
                            <div class="alert alert-error"><?php echo $email_error; ?></div>
                        <?php endif; ?>
                        
                        <form method="POST">
                            <div class="form-group">
                                <label for="current_email">Current Email</label>
                                <input type="email" id="current_email" name="current_email" value="<?php echo htmlspecialchars($instructorData['email']); ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="new_email">New Email</label>
                                <input type="email" id="new_email" name="new_email" required>
                            </div>
                            
                            <div class="form-group password-toggle">
                                <label for="password">Confirm Password</label>
                                <input type="password" id="password" name="password" required>
                                <i class="fas fa-eye" onclick="togglePassword('password')"></i>
                            </div>
                            
                            <button type="submit" name="change_email" class="btn">Change Email</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer>
        <div class="footer-content">
            <div class="footer-section">
                <h4>About Us</h4>
                <p>Asap Driving School is committed to providing quality driving education with experienced instructors and comprehensive courses.</p>
                <p><i class="fas fa-award"></i> Certified by NTSA</p>
                <p><i class="fas fa-users"></i> 1000+ Students Trained</p>
            </div>
            
            <div class="footer-section">
                <h4>Quick Links</h4>
                <div class="footer-links">
                    <a href="index.php"><i class="fas fa-home"></i> Home</a>
                                        <a href="about.php"><i class="fas fa-info-circle"></i> About</a>
                    <a href="courses.php"><i class="fas fa-graduation-cap"></i> Courses</a>
                    <a href="appointment.php"><i class="fas fa-calendar-check"></i> Appointment</a>
                    <a href="contact.php"><i class="fas fa-envelope"></i> Contact</a>
                </div>
            </div>
            
            <div class="footer-section">
                <h4>Contact Info</h4>
                <p><i class="fas fa-map-marker-alt"></i> Langata, Nairobi County, Kenya</p>
                <p><i class="fas fa-phone-alt"></i> +254 791 532 156</p>
                <p><i class="fas fa-envelope"></i> kvolatile2@gmail.com</p>
                <p><i class="fas fa-clock"></i> Mon-Fri: 8:00 AM - 4:00 PM</p>
            </div>
            
            <div class="footer-section">
                <h4>Follow Us</h4>
                <div class="social-icons">
                    <a href="https://www.facebook.com/kiarie03" target="_blank" title="Facebook"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://twitter.com/volatile_3" target="_blank" title="Twitter"><i class="fab fa-twitter"></i></a>
                    <a href="https://www.instagram.com/kiarie_03" target="_blank" title="Instagram"><i class="fab fa-instagram"></i></a>
                    <a href="https://www.linkedin.com/in/kiarie_03" target="_blank" title="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
                    <a href="https://wa.me/254791532156" target="_blank" title="WhatsApp"><i class="fab fa-whatsapp"></i></a>
                </div>
            </div>
        </div>
        
        <div class="copyright">
            &copy; <?php echo date('Y'); ?> Asap Driving School. All Rights Reserved.
        </div>
    </footer>

    <script>
        // Tab functionality
        function openTab(evt, tabName) {
            // Hide all tab content
            const tabContents = document.getElementsByClassName("tab-content");
            for (let i = 0; i < tabContents.length; i++) {
                tabContents[i].classList.remove("active");
            }
            
            // Remove active class from all tabs
            const tabs = document.getElementsByClassName("tab");
            for (let i = 0; i < tabs.length; i++) {
                tabs[i].classList.remove("active");
            }
            
            // Show the current tab and add active class
            document.getElementById(tabName).classList.add("active");
            evt.currentTarget.classList.add("active");
        }
        
        // Password toggle functionality
        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            const icon = input.nextElementSibling;
            
            if (input.type === "password") {
                input.type = "text";
                icon.classList.remove("fa-eye");
                icon.classList.add("fa-eye-slash");
            } else {
                input.type = "password";
                icon.classList.remove("fa-eye-slash");
                icon.classList.add("fa-eye");
            }
        }
        
        // Password strength validation
        document.getElementById("new_password").addEventListener("input", function() {
            const password = this.value;
            const requirements = {
                length: password.length >= 8,
                uppercase: /[A-Z]/.test(password),
                lowercase: /[a-z]/.test(password),
                number: /[0-9]/.test(password),
                special: /[^A-Za-z0-9]/.test(password)
            };
            
            // Update UI based on requirements
            const requirementItems = document.querySelectorAll(".password-requirements li");
            requirementItems[0].style.color = requirements.length ? "green" : "red";
            requirementItems[1].style.color = (requirements.uppercase && requirements.lowercase) ? "green" : "red";
            requirementItems[2].style.color = requirements.number ? "green" : "red";
            requirementItems[3].style.color = requirements.special ? "green" : "red";
        });
    </script>
</body>
</html>