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
$isInstructor = false;
$instructorData = [];
try {
    $stmt = $conn->prepare("SELECT i.*, u.first_name, u.last_name, u.email, u.phone 
                          FROM instructors i 
                          JOIN users u ON i.user_id = u.id 
                          WHERE i.user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $instructorData = $stmt->fetch();
    
    if($instructorData) {
        $isInstructor = true;
        $_SESSION['instructor_id'] = $instructorData['id'];
        $_SESSION['instructor_name'] = $instructorData['first_name'] . ' ' . $instructorData['last_name'];
    } else {
        header("Location: dashboard.php");
        exit();
    }
} catch(PDOException $e) {
    die("Error checking instructor status: " . $e->getMessage());
}

// Get instructor's assigned students with more details
$students = [];
try {
    $stmt = $conn->prepare("
        SELECT DISTINCT u.id, u.first_name, u.last_name, u.email, u.phone, u.dob,
               (SELECT COUNT(*) FROM progress_updates WHERE student_id = u.id AND instructor_id = ?) as total_lessons,               (SELECT COUNT(*) FROM appointments WHERE user_id = u.id AND instructor_id = ? AND status = 'completed') as completed_lessons,
               (SELECT MAX(appointment_date) FROM appointments WHERE user_id = u.id AND instructor_id = ?) as last_lesson_date,
               (SELECT COALESCE(AVG(progress), 0) FROM appointments WHERE user_id = u.id AND instructor_id = ?) as avg_progress,
               (SELECT c.name FROM appointments a JOIN courses c ON a.course_id = c.id 
                WHERE a.user_id = u.id AND a.instructor_id = ? AND a.status IN ('pending', 'confirmed') 
                ORDER BY a.appointment_date DESC LIMIT 1) as current_course
        FROM users u
        JOIN appointments a ON u.id = a.user_id
        WHERE a.instructor_id = ?
        ORDER BY u.last_name, u.first_name
    ");
    $stmt->execute([
    $_SESSION['instructor_id'], // For total_lessons
    $_SESSION['instructor_id'], // For completed_lessons
    $_SESSION['instructor_id'], // For last_lesson_date
    $_SESSION['instructor_id'], // For avg_progress
    $_SESSION['instructor_id'], // For current_course
    $_SESSION['instructor_id']  // For WHERE clause
]);
    $students = $stmt->fetchAll();
} catch(PDOException $e) {
    $error = "Error fetching students: " . $e->getMessage();
}

// Get detailed student information when requested
$studentDetails = null;
if (isset($_GET['student_id'])) {
    $studentId = $_GET['student_id'];
    
    try {
        // Verify this student is assigned to the instructor
        $verifyStmt = $conn->prepare("
            SELECT COUNT(*) as count 
            FROM appointments 
            WHERE user_id = ? AND instructor_id = ?
        ");
        $verifyStmt->execute([$studentId, $_SESSION['instructor_id']]);
        $verification = $verifyStmt->fetch();
        
        if ($verification['count'] > 0) {
            // Get student basic information
            $studentStmt = $conn->prepare("
                SELECT id, first_name, last_name, email, phone, dob, created_at
                FROM users 
                WHERE id = ?
            ");
            $studentStmt->execute([$studentId]);
            $studentDetails = $studentStmt->fetch();
            
            // Get student statistics
            $statsStmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_lessons,
        SUM(CASE WHEN progress_percentage >= 100 THEN 1 ELSE 0 END) as completed_lessons,
        AVG(progress_percentage) as progress_percentage,
        MAX(created_at) as last_lesson_date
    FROM progress_updates 
    WHERE student_id = ? AND instructor_id = ?
");
            $statsStmt->execute([$studentId, $_SESSION['instructor_id']]);
            $studentDetails['stats'] = $statsStmt->fetch();
            
            // Get current course
            $courseStmt = $conn->prepare("
                SELECT c.name, c.duration_months, a.appointment_date as start_date, a.status
                FROM appointments a
                JOIN courses c ON a.course_id = c.id
                WHERE a.user_id = ? AND a.instructor_id = ? 
                AND a.status IN ('pending', 'confirmed')
                ORDER BY a.appointment_date DESC
                LIMIT 1
            ");
            $courseStmt->execute([$studentId, $_SESSION['instructor_id']]);
            $studentDetails['current_course'] = $courseStmt->fetch();
            
            // Get recent lessons
            $lessonsStmt = $conn->prepare("
                SELECT appointment_date, lesson_type, progress, status, lesson_title
                FROM appointments
                WHERE user_id = ? AND instructor_id = ?
                ORDER BY appointment_date DESC
                LIMIT 5
            ");
            $lessonsStmt->execute([$studentId, $_SESSION['instructor_id']]);
            $studentDetails['recent_lessons'] = $lessonsStmt->fetchAll();
            
            // Get completed lessons with progress from progress_updates
$progressStmt = $conn->prepare("
    SELECT 
        pu.id as lesson_number,
        pu.lesson_title,
        NULL as lesson_type, -- This field doesn't exist in progress_updates
        pu.progress_percentage,
        pu.skills_covered,
        pu.created_at as completed_at
    FROM progress_updates pu
    WHERE pu.student_id = ? AND pu.instructor_id = ?
    ORDER BY pu.created_at DESC
    LIMIT 10
");
$progressStmt->execute([$studentId, $_SESSION['instructor_id']]);
$studentDetails['lesson_progress'] = $progressStmt->fetchAll();
        }
    } catch(PDOException $e) {
        $error = "Error fetching student details: " . $e->getMessage();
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
    // Silently fail, don't disrupt the page for this
}

// Handle sending message to student
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_message'])) {
    $student_id = $_POST['student_id'];
    $message = $_POST['message'];
    
    try {
        $stmt = $conn->prepare("
            INSERT INTO messages (sender_id, receiver_id, message, is_instructor_message, sent_at)
            VALUES (?, ?, ?, 1, NOW())
        ");
        $stmt->execute([$_SESSION['user_id'], $student_id, $message]);
        
        $success = "Message sent successfully!";
    } catch(PDOException $e) {
        $error = "Error sending message: " . $e->getMessage();
    }
    
    // Refresh the page to show updated data
    header("Location: instructor_students.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Students | Asap Driving School</title>
    <link rel="icon" href="/Asap/assets/img/icons/logo.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Consistent with dashboard.php styles */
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
        
        /* Student Cards Grid */
        .students-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .student-card {
            background: var(--secondary);
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            overflow: hidden;
            transition: transform 0.3s;
        }
        
        .student-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .student-card-header {
            background-color: var(--primary);
            color: var(--secondary);
            padding: 1rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .student-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background-color: rgba(255,255,255,0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            font-weight: bold;
        }
        
        .student-info h3 {
            margin-bottom: 0.2rem;
        }
        
        .student-info p {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        .student-card-body {
            padding: 1.5rem;
        }
        
        .student-stats {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        .stat-item {
            text-align: center;
        }
        
        .stat-value {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--primary);
        }
        
        .stat-label {
            font-size: 0.8rem;
            color: #666;
        }
        
        .student-actions {
            display: flex;
            gap: 0.5rem;
            margin-top: 1rem;
        }
        
        .btn {
            display: inline-block;
            background-color: var(--primary);
            color: var(--secondary);
            padding: 0.6rem 1rem;
            border: none;
            border-radius: 4px;
            text-decoration: none;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
            font-size: 0.9rem;
            flex: 1;
            text-align: center;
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
            padding: 0.5rem;
        }
        
        /* Progress Bar */
        .progress-container {
            margin: 1rem 0;
        }
        
        .progress-bar {
            height: 8px;
            background-color: #e9ecef;
            border-radius: 4px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background-color: var(--primary);
            width: 0%;
            transition: width 0.5s ease;
        }
        
        /* Student Details Modal */
        .student-details-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.7);
            z-index: 1000;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        
        .student-details-content {
            background: white;
            width: 90%;
            max-width: 800px;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .student-details-header {
            padding: 1.5rem;
            background-color: var(--dark);
            color: var(--secondary);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .student-details-header h2 {
            margin: 0;
            color: white;
        }
        
        .student-details-body {
            padding: 1.5rem;
        }
        
        .student-profile {
            display: grid;
            grid-template-columns: 100px 1fr;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .student-profile-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background-color: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            font-weight: bold;
            color: white;
        }
        
        .student-profile-info h3 {
            margin-bottom: 0.5rem;
            color: var(--dark);
        }
        
        .student-profile-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }
        
        .detail-item {
            display: flex;
            flex-direction: column;
        }
        
        .detail-label {
            font-size: 0.8rem;
            color: #666;
            margin-bottom: 0.3rem;
        }
        
        .detail-value {
            font-weight: 500;
        }
        
        .progress-section {
            margin-bottom: 2rem;
        }
        
        .section-title {
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #eee;
            color: var(--dark);
        }
        
        .lesson-progress-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 1rem;
        }
        
        .lesson-progress-card {
            background: #f8f9fa;
            border-radius: 6px;
            padding: 1rem;
            border-left: 4px solid var(--primary);
        }
        
        .lesson-title {
            font-weight: bold;
            margin-bottom: 0.5rem;
            color: var(--dark);
        }
        
        .lesson-meta {
            display: flex;
            justify-content: space-between;
            font-size: 0.8rem;
            color: #666;
            margin-bottom: 0.5rem;
        }
        
        .lesson-type {
            display: inline-block;
            padding: 0.2rem 0.5rem;
            border-radius: 12px;
            font-size: 0.7rem;
            background-color: #e9ecef;
        }
        
        .lesson-type.theory {
            background-color: #e2f0fd;
            color: #0c5460;
        }
        
        .lesson-type.practical {
            background-color: #d4edda;
            color: #155724;
        }
        
        /* Modal */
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
            width: 90%;
            max-width: 500px;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        
        .modal-header {
            padding: 1rem 1.5rem;
            background-color: var(--dark);
            color: var(--secondary);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-header h3 {
            margin: 0;
        }
        
        .close-modal {
            background: none;
            border: none;
            color: var(--secondary);
            font-size: 1.5rem;
            cursor: pointer;
        }
        
        .modal-body {
            padding: 1.5rem;
        }
        
        /* Forms */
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
        
        /* Responsive */
        @media (max-width: 992px) {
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
            
            .students-grid {
                grid-template-columns: 1fr;
            }
            
            .student-actions {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
            }
            
            .student-profile {
                grid-template-columns: 1fr;
                text-align: center;
            }
            
            .lesson-progress-grid {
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
                    <?php 
                        echo strtoupper(substr($instructorData['first_name'], 0, 1));
                    ?>
                </div>
                <div class="sidebar-user">
                    <h3><?php echo htmlspecialchars($instructorData['first_name'] . ' ' . $instructorData['last_name']); ?></h3>
                    <p>Instructor</p>
                </div>
            </div>
            
            <div class="sidebar-menu">
                <a href="instructor.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="instructor_students.php" class="active"><i class="fas fa-users"></i> My Students</a>
                <a href="progress_update.php"><i class="fas fa-chart-line"></i> Update Progress</a>
                <a href="instructor_schedule.php"><i class="fas fa-calendar-alt"></i> Schedule</a>
                <a href="instructor_messages.php"><i class="fas fa-envelope"></i> Messages <?php if($unreadCount > 0): ?><span class="badge"><?php echo $unreadCount; ?></span><?php endif; ?></a>
                <a href="instructor_profile.php"><i class="fas fa-user"></i> Profile</a>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="page-header">
                <h1>My Students</h1>
                <div>
                    <span>Total Students: <?php echo count($students); ?></span>
                </div>
            </div>
            
            <?php if(isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if(isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <!-- Students Grid -->
            <div class="students-grid">
                <?php if(empty($students)): ?>
                    <div class="alert alert-error">No students assigned to you yet.</div>
                <?php else: ?>
                    <?php foreach($students as $student): ?>
                        <?php 
    // Use the actual progress percentage from the database
    $displayProgress = $student['avg_progress'] ? round($student['avg_progress']) : 0;
?>
                        <div class="student-card">
                            <div class="student-card-header">
                                <div class="student-avatar">
                                    <?php echo strtoupper(substr($student['first_name'], 0, 1)); ?>
                                </div>
                                <div class="student-info">
                                    <h3><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></h3>
                                    <p><?php echo htmlspecialchars($student['email']); ?></p>
                                </div>
                            </div>
                            <div class="student-card-body">
                                <div class="student-stats">
                                    <div class="stat-item">
                                        <div class="stat-value"><?php echo $student['total_lessons']; ?></div>
                                        <div class="stat-label">Total Lessons</div>
                                    </div>
                                    <div class="stat-item">
                                        <div class="stat-value"><?php echo $student['completed_lessons']; ?></div>
                                        <div class="stat-label">Completed</div>
                                    </div>
                                </div>
                                
                                <div class="progress-container">
                                    <div class="progress-bar">
                                        <div class="progress-fill" style="width: <?php echo $displayProgress; ?>%"></div>
                                    </div>
                                    <small>Progress: <?php echo $displayProgress; ?>%</small>
                                </div>
                                
                                <?php if($student['current_course']): ?>
                                    <div style="margin: 0.5rem 0; font-size: 0.9rem;">
                                        <strong>Current Course:</strong> <?php echo htmlspecialchars($student['current_course']); ?>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="student-actions">
                                    <button class="btn btn-outline btn-sm" onclick="viewStudentDetails(<?php echo $student['id']; ?>)">
                                        <i class="fas fa-info-circle"></i> Details
                                    </button>
                                    <button class="btn btn-sm" onclick="openMessageModal(<?php echo $student['id']; ?>, '<?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>')">
                                        <i class="fas fa-envelope"></i> Message
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Student Details Modal -->
    <?php if($studentDetails): ?>
    <div class="student-details-modal" id="studentDetailsModal">
        <div class="student-details-content">
            <div class="student-details-header">
                <h2>Student Details</h2>
                <button class="close-modal" onclick="closeStudentDetails()">&times;</button>
            </div>
            <div class="student-details-body">
                <div class="student-profile">
                    <div class="student-profile-avatar">
                        <?php echo strtoupper(substr($studentDetails['first_name'], 0, 1)); ?>
                    </div>
                    <div class="student-profile-info">
                        <h3><?php echo htmlspecialchars($studentDetails['first_name'] . ' ' . $studentDetails['last_name']); ?></h3>
                        <div class="student-profile-details">
                            <div class="detail-item">
                                <span class="detail-label">Email</span>
                                <span class="detail-value"><?php echo htmlspecialchars($studentDetails['email']); ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Phone</span>
                                <span class="detail-value"><?php echo htmlspecialchars($studentDetails['phone']); ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Date of Birth</span>
                                <span class="detail-value"><?php echo date('M j, Y', strtotime($studentDetails['dob'])); ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Member Since</span>
                                <span class="detail-value"><?php echo date('M j, Y', strtotime($studentDetails['created_at'])); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Progress Overview -->
                <div class="progress-section">
                    <h3 class="section-title">Progress Overview</h3>
                    <div class="student-stats" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem;">
                        <div class="stat-item">
                            <div class="stat-value"><?php echo $studentDetails['stats']['total_lessons']; ?></div>
                            <div class="stat-label">Total Lessons</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value"><?php echo $studentDetails['stats']['completed_lessons']; ?></div>
                            <div class="stat-label">Completed</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value"><?php echo round($studentDetails['stats']['progress_percentage']); ?>%</div>
                            <div class="stat-label">Average Progress</div>
                        </div>
                    </div>
                    
                    <?php if($studentDetails['current_course']): ?>
                    <div style="margin-top: 1.5rem;">
                        <h4>Current Course</h4>
                        <p><strong><?php echo htmlspecialchars($studentDetails['current_course']['name']); ?></strong> - 
                        Started: <?php echo date('M j, Y', strtotime($studentDetails['current_course']['start_date'])); ?></p>
                        <p>Duration: <?php echo $studentDetails['current_course']['duration_months']; ?> months</p>
                        <p>Status: <span style="text-transform: capitalize;"><?php echo $studentDetails['current_course']['status']; ?></span></p>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Recent Lessons -->
                <?php if(!empty($studentDetails['recent_lessons'])): ?>
                <div class="progress-section">
                    <h3 class="section-title">Recent Lessons</h3>
                    <div class="lesson-progress-grid">
                        <?php foreach($studentDetails['recent_lessons'] as $lesson): ?>
                        <div class="lesson-progress-card">
                            <div class="lesson-title"><?php echo htmlspecialchars($lesson['lesson_title'] ?: 'Driving Lesson'); ?></div>
                            <div class="lesson-meta">
                                <span><?php echo date('M j, Y', strtotime($lesson['appointment_date'])); ?></span>
                                <span class="lesson-type <?php echo $lesson['lesson_type']; ?>"><?php echo ucfirst($lesson['lesson_type']); ?></span>
                            </div>
                            <div class="progress-container">
                                <div class="progress-bar">
                                    <div class="progress-fill" style="width: <?php echo $lesson['progress']; ?>%"></div>
                                </div>
                                <small>Progress: <?php echo $lesson['progress']; ?>%</small>
                            </div>
                            <div style="margin-top: 0.5rem;">
                                <span class="detail-label">Status:</span>
                                <span style="text-transform: capitalize;"><?php echo $lesson['status']; ?></span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Lesson Progress -->
<?php if(!empty($studentDetails['lesson_progress'])): ?>
<div class="progress-section">
    <h3 class="section-title">Lesson Progress</h3>
    <div class="lesson-progress-grid">
        <?php foreach($studentDetails['lesson_progress'] as $lesson): ?>
        <div class="lesson-progress-card">
            <div class="lesson-title"><?php echo htmlspecialchars($lesson['lesson_title']); ?></div>
            <div class="lesson-meta">
                <span>Updated: <?php echo date('M j, Y', strtotime($lesson['completed_at'])); ?></span>
            </div>
            <div class="progress-container">
                <div class="progress-bar">
                    <div class="progress-fill" style="width: <?php echo $lesson['progress_percentage']; ?>%"></div>
                </div>
                <small>Progress: <?php echo $lesson['progress_percentage']; ?>%</small>
            </div>
            <?php if($lesson['skills_covered']): ?>
            <div style="margin-top: 0.5rem;">
                <span class="detail-label">Skills:</span>
                <span><?php echo htmlspecialchars($lesson['skills_covered']); ?></span>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
                
                <div class="student-actions" style="margin-top: 2rem;">
                    <button class="btn btn-outline" onclick="openMessageModal(<?php echo $studentDetails['id']; ?>, '<?php echo htmlspecialchars($studentDetails['first_name'] . ' ' . $studentDetails['last_name']); ?>')">
                        <i class="fas fa-envelope"></i> Send Message
                    </button>
                    <button class="btn" onclick="closeStudentDetails()">
                        <i class="fas fa-times"></i> Close
                    </button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Message Modal -->
    <div class="modal" id="messageModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Send Message to <span id="studentName"></span></h3>
                <button class="close-modal" onclick="closeMessageModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" action="">
                    <input type="hidden" name="student_id" id="messageStudentId">
                    <div class="form-group">
                        <label for="message">Your Message</label>
                        <textarea name="message" id="message" required placeholder="Type your message here..."></textarea>
                    </div>
                    <div class="student-actions">
                        <button type="button" class="btn btn-outline" onclick="closeMessageModal()">Cancel</button>
                        <button type="submit" name="send_message" class="btn">Send Message</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Footer -->
    <footer>
        <div class="footer-content">
            <div class="footer-section">
                <h4>About Asap Driving School</h4>
                <p>Your trusted partner in driving education. We offer comprehensive driving courses tailored to your needs.</p>
                <div class="social-icons">
                    <a href="https://www.facebook.com/kiarie03" target="_blank" title="Facebook"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://twitter.com/volatile_3" target="_blank" title="Twitter"><i class="fab fa-twitter"></i></a>
                    <a href="https://www.instagram.com/kiarie_03" target="_blank" title="Instagram"><i class="fab fa-instagram"></i></a>
                    <a href="https://www.linkedin.com/in/kiarie_03" target="_blank" title="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
                    <a href="https://wa.me/254791532156" target="_blank" title="WhatsApp"><i class="fab fa-whatsapp"></i></a>
                </div>
            </div>
            
            <div class="footer-section">
                <h4>Quick Links</h4>
                <div class="footer-links">
                    <a href="index.php">Home</a>
                    <a href="about.php">About Us</a>
                    <a href="courses.php">Our Courses</a>
                    <a href="appointment.php">Book Appointment</a>
                    <a href="contact.php">Contact Us</a>
                </div>
            </div>
            
            <div class="footer-section">
                <h4>Contact Information</h4>
                <p><i class="fas fa-map-marker-alt"></i> Langata, Nairobi County, Kenya</p>
                <p><i class="fas fa-phone-alt"></i> +254 791 532 156</p>
                <p><i class="fas fa-envelope"></i> info@asapdrivingschool.com</p>
                <p><i class="fas fa-clock"></i> Mon-Fri: 8:00 AM - 4:00 PM</p>
            </div>
        </div>
        
        <div class="copyright">
            <p>&copy; <?php echo date('Y'); ?> Asap Driving School. All rights reserved.</p>
        </div>
    </footer>
    
    <script>
        // Function to view student details
        function viewStudentDetails(studentId) {
            window.location.href = 'instructor_students.php?student_id=' + studentId;
        }
        
        // Function to close student details modal
        function closeStudentDetails() {
            window.location.href = 'instructor_students.php';
        }
        
        // Function to open message modal
        function openMessageModal(studentId, studentName) {
            document.getElementById('messageStudentId').value = studentId;
            document.getElementById('studentName').textContent = studentName;
            document.getElementById('messageModal').style.display = 'flex';
        }
        
        // Function to close message modal
        function closeMessageModal() {
            document.getElementById('messageModal').style.display = 'none';
        }
        
        // Show student details modal if student_id is in URL
        <?php if(isset($_GET['student_id']) && $studentDetails): ?>
            document.addEventListener('DOMContentLoaded', function() {
                document.getElementById('studentDetailsModal').style.display = 'flex';
            });
        <?php endif; ?>
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            const studentModal = document.getElementById('studentDetailsModal');
            const messageModal = document.getElementById('messageModal');
            
            if (event.target == studentModal) {
                closeStudentDetails();
            }
            
            if (event.target == messageModal) {
                closeMessageModal();
            }
        }
    </script>
</body>
</html>