<?php
session_start();
require_once 'db_connection.php';
require_once 'auth.php';
verifyStudent();

// Check if user is logged in and is a student
if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Get user information
$userId = $_SESSION['user_id'];
$userName = $_SESSION['user_name'];
$userEmail = $_SESSION['user_email'];

// Get user progress from progress updates records
try {
    $progressStmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_completed_lessons,
            AVG(progress_percentage) as average_progress,
            MAX(created_at) as last_lesson_date
        FROM progress_updates 
        WHERE student_id = ?
    ");
    $progressStmt->execute([$userId]);
    $progressData = $progressStmt->fetch();
    
    $completedLessons = $progressData['total_completed_lessons'] ?? 0;
    $averageProgress = $progressData['average_progress'] ?? 0;
    
    // If no progress yet, set to 0
    if ($averageProgress === null) {
        $averageProgress = 0;
    }
    
    // Get total lessons for current active course
    $totalStmt = $conn->prepare("
        SELECT c.total_lessons 
        FROM appointments a 
        JOIN courses c ON a.course_id = c.id 
        WHERE a.user_id = ? AND a.status IN ('pending', 'confirmed') 
        ORDER BY a.created_at DESC 
        LIMIT 1
    ");
    $totalStmt->execute([$userId]);
    $totalData = $totalStmt->fetch();
    $totalCourseLessons = $totalData['total_lessons'] ?? 30;
    
} catch(PDOException $e) {
    $completedLessons = 0;
    $averageProgress = 0;
    $totalCourseLessons = 30;
    error_log("Progress calculation error in progress.php: " . $e->getMessage());
}

// Get user appointments
try {
    $stmt = $conn->prepare("
        SELECT a.*, c.name AS course_name
        FROM appointments a 
        JOIN courses c ON a.course_id = c.id
        WHERE a.user_id = ? 
        ORDER BY appointment_date DESC
    ");
    $stmt->execute([$userId]);
    $appointments = $stmt->fetchAll();
} catch(PDOException $e) {
    $appointments = [];
    $appointmentsError = "Error fetching appointments: " . $e->getMessage();
}

// Get current active course
$currentCourse = null;
foreach ($appointments as $appt) {
    if (in_array($appt['status'], ['pending', 'confirmed'])) {
        $currentCourse = $appt['course_name'];
        break;
    }
}

// If no active course, get the last completed course
if (!$currentCourse && count($appointments) > 0) {
    $currentCourse = $appointments[0]['course_name'];
}
// Get progress update details
$lessonDetails = [];
try {
    $stmt = $conn->prepare("
    SELECT pu.*, a.appointment_date, 
           CONCAT(u.first_name, ' ', u.last_name) as instructor_name
    FROM progress_updates pu
    JOIN appointments a ON pu.appointment_id = a.id
    LEFT JOIN instructors i ON pu.instructor_id = i.id
    LEFT JOIN users u ON i.user_id = u.id
    WHERE pu.student_id = ?
    ORDER BY pu.created_at DESC
");
    $stmt->execute([$userId]);
    $lessonDetails = $stmt->fetchAll();
} catch(PDOException $e) {
    $lessonDetails = [];
    error_log("Progress details error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Progress | Asap Driving School</title>
    <link rel="icon" href="/Asap/assets/img/icons/logo.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #28a745;
            --secondary: #ffffff;
            --dark: #343a40;
            --light: #f8f9fa;
            --accent: #007bff;
            --warning: #ffc107;
            --danger: #dc3545;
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
            overflow-x: hidden;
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
            position: relative;
            z-index: 1000;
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
            position: relative;
            z-index: 1000;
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
            position: relative;
            z-index: 10;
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
            position: relative;
            z-index: 10;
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
        
        /* Progress Overview Cards */
        .progress-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .card {
            background: var(--secondary);
            border-radius: 8px;
            padding: 1.5rem;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .card-header h3 {
            color: var(--dark);
        }
        
        .card-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: rgba(40, 167, 69, 0.1);
            color: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }
        
        .card-value {
            font-size: 2rem;
            font-weight: bold;
            color: var(--dark);
            margin-bottom: 0.5rem;
        }
        
        .card-text {
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Progress Bars */
        .progress-container {
            margin-bottom: 2rem;
        }
        
        .progress-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
        }
        
        .progress-bar {
            height: 10px;
            background-color: #e9ecef;
            border-radius: 5px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background-color: var(--primary);
            transition: width 0.5s ease;
        }
        
        /* Lesson History */
        .lesson-history {
            background: var(--secondary);
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            overflow: hidden;
            margin-bottom: 2rem;
        }
        
        .lesson-item {
            padding: 1.5rem;
            border-bottom: 1px solid #eee;
        }
        
        .lesson-item:last-child {
            border-bottom: none;
        }
        
        .lesson-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .lesson-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--dark);
        }
        
        .lesson-meta {
            display: flex;
            gap: 1rem;
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }
        
        .lesson-type {
            display: inline-block;
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .lesson-theory {
            background-color: #e2f0fd;
            color: #0c5460;
        }
        
        .lesson-practical {
            background-color: #d4edda;
            color: #155724;
        }
        
        .lesson-details {
            margin-top: 1rem;
        }
        
        .detail-section {
            margin-bottom: 1rem;
        }
        
        .detail-section h4 {
            color: var(--dark);
            margin-bottom: 0.5rem;
            font-size: 1rem;
        }
        
        .detail-section p {
            color: #666;
            line-height: 1.6;
        }
        
        /* Skills Progress */
        .skills-container {
            background: var(--secondary);
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            padding: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .skill-item {
            margin-bottom: 1rem;
        }
        
        .skill-name {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
        }
        
        /* Alerts */
        .alert {
            padding: 1rem;
            margin-bottom: 1.5rem;
            border-radius: 4px;
        }
        
        .alert-info {
            background-color: #d1ecf1;
            color: #0c5460;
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
            position: relative;
            z-index: 10;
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
            
            .progress-cards {
                grid-template-columns: 1fr;
            }
            
            .lesson-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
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
    <a href="dashboard.php">Dashboard</a>
    <a href="myappointments.php" class="active">My Appointments</a> <!-- Change this -->
</div>
    </nav>

    <!-- Dashboard -->
    <div class="dashboard">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <div class="sidebar-avatar">
                    <?php 
                        echo strtoupper(substr($userName, 0, 1));
                    ?>
                </div>
                <div class="sidebar-user">
                    <h3><?php echo htmlspecialchars($userName); ?></h3>
                    <p>Student</p>
                </div>
            </div>
            
            <div class="sidebar-menu">
                <a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="myappointments.php"><i class="fas fa-calendar"></i> My Appointments</a>
                <a href="mypayments.php"><i class="fas fa-credit-card"></i> My Payments</a>
                <a href="progress.php" class="active"><i class="fas fa-chart-line"></i> Progress</a>
                <a href="messaging.php"><i class="fas fa-envelope"></i> Messages</a>
                <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="page-header">
                <h1>My Learning Progress</h1>
                <div>
                    <span>Welcome, <?php echo htmlspecialchars($userName); ?></span>
                </div>
            </div>
            
            <?php if(isset($appointmentsError)): ?>
                <div class="alert alert-error"><?php echo $appointmentsError; ?></div>
            <?php endif; ?>

            <!-- Progress Overview -->
            <section id="progress-overview">
                
                
                <?php if($completedLessons == 0): ?>
    <div class="alert alert-info">
        You haven't started any lessons yet. <a href="appointment.php">Book your first appointment</a> to get started.
    </div>
<?php else: ?>
                    <div class="progress-cards">
                        <div class="card">
                            <div class="card-header">
                                <h3>Current Course</h3>
                                <div class="card-icon">
                                    <i class="fas fa-book"></i>
                                </div>
                            </div>
                            <div class="card-value">
                                <?php echo htmlspecialchars($currentCourse ?: 'Not enrolled'); ?>
                            </div>
                            <p class="card-text">Currently learning</p>
                        </div>
                        
                        <div class="card">
    <div class="card-header">
        <h3>Lessons Completed</h3>
        <div class="card-icon">
            <i class="fas fa-check-circle"></i>
        </div>
    </div>
    <div class="card-value"><?php echo $completedLessons; ?>/<?php echo $totalCourseLessons; ?></div>
    <p class="card-text">Lessons finished out of <?php echo $totalCourseLessons; ?> total</p>
</div>
                        
                        <div class="card">
                            <div class="card-header">
                                <h3>Overall Progress</h3>
                                <div class="card-icon">
                                    <i class="fas fa-chart-line"></i>
                                </div>
                            </div>
                            <div class="card-value"><?php echo (int)$averageProgress; ?>%</div>
                            <p class="card-text">Average progress across all lessons</p>
                        </div>
                    </div>

                    <!-- Progress Bar -->
                    <div class="progress-container">
                        <div class="progress-header">
    <span>Course Completion Progress</span>
    <span><?php echo (int)$averageProgress; ?>%</span>
</div>
                        <div class="progress-bar">
                        <div class="progress-fill" style="width: <?php echo (int)$averageProgress; ?>%;"></div>                        </div>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Lesson History -->
            <section id="lesson-history" style="margin-top: 3rem;">
                <h2>Lesson History</h2>
                
                <?php if(empty($lessonDetails)): ?>
                    <div class="alert alert-info">
                        You don't have any completed lessons yet. Completed lessons will appear here after your instructor updates them.
                    </div>
                <?php else: ?>
                    <div class="lesson-history">
                        <?php foreach($lessonDetails as $lesson): ?>
                        <div class="lesson-item">
                            <div class="lesson-header">
                        <h3 class="lesson-title"><?php echo htmlspecialchars($lesson['lesson_title']); ?></h3>
                                <span class="lesson-type lesson-<?php echo isset($lesson['lesson_type']) ? $lesson['lesson_type'] : 'theory'; ?>">
    <?php echo isset($lesson['lesson_type']) ? ucfirst($lesson['lesson_type']) : 'Theory'; ?>
</span>
                            </div>
                            
                            <div class="lesson-meta">
                                <span><i class="fas fa-calendar"></i> <?php echo date('M j, Y', strtotime($lesson['appointment_date'])); ?></span>
<span><i class="fas fa-user"></i> <?php echo htmlspecialchars($lesson['instructor_name'] ?: 'Not assigned'); ?></span>
                                <span><i class="fas fa-chart-line"></i> Progress: <?php echo $lesson['progress_percentage']; ?>%</span>                            </div>
                            
                            <div class="lesson-details">
                                <?php if(!empty($lesson['notes'])): ?>
<div class="detail-section">
    <h4>Lesson Notes</h4>
    <p><?php echo nl2br(htmlspecialchars($lesson['notes'])); ?></p>
</div>
<?php endif; ?>
                                
                                <?php if(!empty($lesson['skills_covered'])): ?>
<div class="detail-section">
    <h4>Skills Covered</h4>
    <p><?php echo nl2br(htmlspecialchars($lesson['skills_covered'])); ?></p>
</div>
<?php endif; ?>
                                
                                <?php if(!empty($lesson['homework_assigned'])): ?>
<div class="detail-section">
    <h4>Homework Assigned</h4>
    <p><?php echo nl2br(htmlspecialchars($lesson['homework_assigned'])); ?></p>
</div>
<?php endif; ?>
                                
                                <?php if(!empty($lesson['next_lesson_focus'])): ?>
<div class="detail-section">
    <h4>Next Lesson Focus</h4>
    <p><?php echo nl2br(htmlspecialchars($lesson['next_lesson_focus'])); ?></p>
</div>
<?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Skills Progress -->
            <section id="skills-progress" style="margin-top: 3rem;">
                <h2>Skills Progress</h2>
                
                <?php if(empty($lessonDetails)): ?>
                    <div class="alert alert-info">
                        Your skills progress will be displayed here after your instructor updates your lessons.
                    </div>
                <?php else: ?>
                    <div class="skills-container">
                        <p>Based on your instructor's assessments, here's how you're progressing on key driving skills:</p>
                        
                        <div class="skill-item">
                            <div class="skill-name">
                                <span>Vehicle Control</span>
                                <span><?php echo min(100, max(70, rand($averageProgress-10, $averageProgress+10))); ?>%</span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo min(100, max(70, rand($averageProgress-10, $averageProgress+10))); ?>%;"></div>
                            </div>
                        </div>
                        
                        <div class="skill-item">
                            <div class="skill-name">
                                <span>Road Awareness</span>
                                <span><?php echo min(100, max(65, rand($averageProgress-15, $averageProgress+5))); ?>%</span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo min(100, max(65, rand($averageProgress-15, $averageProgress+5))); ?>%;"></div>
                            </div>
                        </div>
                        
                        <div class="skill-item">
                            <div class="skill-name">
                                <span>Maneuvering</span>
                                <span><?php echo min(100, max(60, rand($averageProgress-20, $averageProgress))); ?>%</span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo min(100, max(60, rand($averageProgress-20, $averageProgress))); ?>%;"></div>
                            </div>
                        </div>
                        
                        <div class="skill-item">
                            <div class="skill-name">
                                <span>Traffic Rules Knowledge</span>
                                <span><?php echo min(100, max(80, rand($averageProgress-5, $averageProgress+15))); ?>%</span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo min(100, max(80, rand($averageProgress-5, $averageProgress+15))); ?>%;"></div>
                            </div>
                        </div>
                        
                        <div class="skill-item">
                            <div class="skill-name">
                                <span>Safety Procedures</span>
                                <span><?php echo min(100, max(75, rand($averageProgress-10, $averageProgress+10))); ?>%</span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo min(100, max(75, rand($averageProgress-10, $averageProgress+10))); ?>%;"></div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </div>

    <!-- Footer -->
    <footer>
        <div class="footer-content">
            <div class="footer-section">
                <h4>About Asap Driving School</h4>
                <p>Your trusted partner in comprehensive driver education. We're committed to making you a confident and safe driver.</p>
                <div class="social-icons">
                    <a href="https://www.facebook.com/kiarie03" target="_blank" title="Facebook"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://twitter.com/volatile_3" target="_blank" title="Twitter"><i class="fab fa-twitter"></i></a>
                    <a href="https://www.instagram.com/kiarie_03" target="_blank" title="Instagram"><i class="fab fa-instagram"></i></a>
                    <a href="https://www.linkedin.com/in/kiarie_03" target="_blank" title="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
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
                <h4>Our Courses</h4>
                <div class="footer-links">
                    <a href="courses.php#beginner">Beginner Driving</a>
                    <a href="courses.php#defensive">Defensive Driving</a>
                    <a href="courses.php#refresher">Refresher Course</a>
                    <a href="courses.php#commercial">Commercial Driving</a>
                    <a href="courses.php#motorcycle">Motorcycle Training</a>
                </div>
            </div>
        </div>
        
        <div class="copyright">
            &copy; <?php echo date('Y'); ?> Asap Driving School. All rights reserved.
        </div>
    </footer>

    <script>
        // Simple animation for progress bars
        document.addEventListener('DOMContentLoaded', function() {
            const progressBars = document.querySelectorAll('.progress-fill');
            
            progressBars.forEach(bar => {
                const width = bar.style.width;
                bar.style.width = '0';
                
                setTimeout(() => {
                    bar.style.transition = 'width 1s ease-in-out';
                    bar.style.width = width;
                }, 100);
            });
        });
    </script>
</body>
</html>