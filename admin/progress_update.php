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

// Get instructor's students
$students = [];
try {
    $stmt = $conn->prepare("
        SELECT DISTINCT u.id, u.first_name, u.last_name, u.email, 
               c.name as course_name, a.id as appointment_id
        FROM appointments a
        JOIN users u ON a.user_id = u.id
        JOIN courses c ON a.course_id = c.id
        WHERE a.instructor_id = ? 
        AND a.status IN ('confirmed', 'in-progress')
        ORDER BY u.first_name, u.last_name
    ");
    $stmt->execute([$_SESSION['instructor_id']]);
    $students = $stmt->fetchAll();
} catch(PDOException $e) {
    $studentsError = "Error fetching students: " . $e->getMessage();
}

// Get student appointments for selected student
$studentAppointments = [];
$selectedStudentName = "Selected Student"; // Initialize default value

if(isset($_GET['student_id'])) {
    $studentId = $_GET['student_id'];
    try {
        // First, get the student's name
        $nameStmt = $conn->prepare("
            SELECT first_name, last_name 
            FROM users 
            WHERE id = ?
        ");
        $nameStmt->execute([$studentId]);
        $student = $nameStmt->fetch();
        
        if($student) {
            $selectedStudentName = htmlspecialchars($student['first_name'] . ' ' . $student['last_name']);
        }
        
        // Then get the appointments
        $stmt = $conn->prepare("
            SELECT a.*, c.name as course_name
            FROM appointments a
            JOIN courses c ON a.course_id = c.id
            WHERE a.user_id = ? 
            AND a.instructor_id = ?
            ORDER BY a.appointment_date DESC
        ");
        $stmt->execute([$studentId, $_SESSION['instructor_id']]);
        $studentAppointments = $stmt->fetchAll();
    } catch(PDOException $e) {
        $appointmentsError = "Error fetching appointments: " . $e->getMessage();
    }
}

// Handle progress update submission
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_progress'])) {
    $appointmentId = $_POST['appointment_id'];
    $studentId = $_POST['student_id'];
    $lessonTitle = $_POST['lesson_title'];
    $skillsCovered = $_POST['skills_covered'];
    $progressPercentage = $_POST['progress_percentage'];
    $notes = $_POST['notes'];
    $homeworkAssigned = $_POST['homework_assigned'];
    $nextLessonFocus = $_POST['next_lesson_focus'];
    
    try {
        // Insert progress update
        $stmt = $conn->prepare("
            INSERT INTO progress_updates 
            (appointment_id, instructor_id, student_id, lesson_title, skills_covered, 
             progress_percentage, notes, homework_assigned, next_lesson_focus)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $appointmentId,
            $_SESSION['instructor_id'],
            $studentId,
            $lessonTitle,
            $skillsCovered,
            $progressPercentage,
            $notes,
            $homeworkAssigned,
            $nextLessonFocus
        ]);
        
        // Update appointment progress
        $updateStmt = $conn->prepare("
            UPDATE appointments 
            SET progress = ?, 
                lesson_title = ?,
                skills_covered = ?,
                homework_assigned = ?,
                next_lesson_focus = ?,
                updated_at = NOW()
            WHERE id = ?
        ");
        
        $updateStmt->execute([
            $progressPercentage,
            $lessonTitle,
            $skillsCovered,
            $homeworkAssigned,
            $nextLessonFocus,
            $appointmentId
        ]);
        
        $success = "Progress updated successfully!";
        
        // Refresh page to show updated data
        header("Location: progress_update.php?student_id=" . $studentId);
        exit();
        
    } catch(PDOException $e) {
        $error = "Error updating progress: " . $e->getMessage();
    }
}

// Get progress history for selected student
$progressHistory = [];
if(isset($_GET['student_id'])) {
    $studentId = $_GET['student_id'];
    try {
        $stmt = $conn->prepare("
            SELECT pu.*, a.appointment_date, c.name as course_name,
                   CONCAT(u.first_name, ' ', u.last_name) as instructor_name
            FROM progress_updates pu
            JOIN appointments a ON pu.appointment_id = a.id
            JOIN courses c ON a.course_id = c.id
            JOIN users u ON pu.instructor_id = u.id
            WHERE pu.student_id = ?
            ORDER BY pu.created_at DESC
        ");
        $stmt->execute([$studentId]);
        $progressHistory = $stmt->fetchAll();
    } catch(PDOException $e) {
        $historyError = "Error fetching progress history: " . $e->getMessage();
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Student Progress | Asap Driving School</title>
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
        
        /* Forms */
        .form-container {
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
        
        .btn {
            display: inline-block;
            background-color: var(--primary);
            color: var(--secondary);
            padding: 0.8rem 2rem;
            border: none;
            border-radius: 4px;
            text-decoration: none;
            font-weight: bold;
            transition: all 0.3s;
            cursor: pointer;
            font-size: 1rem;
        }
        
        .btn:hover {
            background-color: #218838;
            transform: translateY(-3px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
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
            font-size: 0.9rem;
        }
        
        /* Tables */
        .table-container {
            background: var(--secondary);
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            overflow: hidden;
            margin-bottom: 2rem;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        
        th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: var(--dark);
        }
        
        tr:hover {
            background-color: #f8f9fa;
        }
        
        /* Progress Bar */
        .progress-container {
            margin: 1rem 0;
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
        
        .progress-value {
            text-align: center;
            font-weight: bold;
            font-size: 1.2rem;
            color: var(--primary);
            margin-top: 0.5rem;
        }
        
        /* Student Selector */
        .student-selector {
            display: flex;
            gap: 1rem;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
        }
        
        .student-card {
            background: var(--secondary);
            padding: 1rem;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            margin-bottom: 1rem;
            cursor: pointer;
            transition: all 0.3s;
            border: 2px solid transparent;
        }
        
        .student-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
        }
        
        .student-card.selected {
            border-color: var(--primary);
            background-color: rgba(40, 167, 69, 0.05);
        }
        
        .student-name {
            font-weight: bold;
            margin-bottom: 0.5rem;
        }
        
        .student-course {
            color: #666;
            font-size: 0.9rem;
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
            
            table {
                display: block;
                overflow-x: auto;
            }
            
            .student-selector {
                flex-direction: column;
                align-items: stretch;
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
                <a href="instructor_students.php"><i class="fas fa-users"></i> My Students</a>
                <a href="progress_update.php" class="active"><i class="fas fa-chart-line"></i> Update Progress</a>
                <a href="instructor_schedule.php"><i class="fas fa-calendar-alt"></i> Schedule</a>
                <a href="instructor_messages.php"><i class="fas fa-envelope"></i> Messages <?php if($unreadCount > 0): ?><span class="badge"><?php echo $unreadCount; ?></span><?php endif; ?></a>
                <a href="instructor_profile.php"><i class="fas fa-user"></i> Profile</a>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="page-header">
                <h1>Update Student Progress</h1>
                <div>
                    <span>Welcome, <?php echo htmlspecialchars($instructorData['first_name']); ?></span>
                </div>
            </div>
            
            <?php if(isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if(isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <!-- Student Selection -->
            <section id="student-selection">
                <h2>Select a Student</h2>
                <div class="student-selector">
                    <?php if(count($students) > 0): ?>
                        <?php foreach($students as $student): ?>
                            <a href="progress_update.php?student_id=<?php echo $student['id']; ?>" class="student-card <?php echo (isset($_GET['student_id']) && $_GET['student_id'] == $student['id']) ? 'selected' : ''; ?>">
                                <div class="student-name"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></div>
                                <div class="student-course"><?php echo htmlspecialchars($student['course_name']); ?></div>
                            </a>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p>You don't have any active students at the moment.</p>
                    <?php endif; ?>
                </div>
            </section>
            
            <?php if(isset($_GET['student_id'])): ?>
    <!-- Progress Update Form -->
    <section id="progress-form">
        <h2>Update Progress for <?php echo $selectedStudentName; ?></h2>                   
                    <div class="form-container">
                        <form method="POST" id="progressForm">
                            <input type="hidden" name="student_id" value="<?php echo $_GET['student_id']; ?>">
                            
                            <div class="form-group">
                                <label for="appointment_id">Select Lesson</label>
                                <select name="appointment_id" id="appointment_id" required>
                                    <option value="">Select a lesson</option>
                                    <?php foreach($studentAppointments as $appointment): ?>
                                        <option value="<?php echo $appointment['id']; ?>">
                                            <?php echo date('M j, Y', strtotime($appointment['appointment_date'])); ?> - 
                                            <?php echo htmlspecialchars($appointment['course_name']); ?>
                                            (Current Progress: <?php echo $appointment['progress'] ?? 0; ?>%)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="lesson_title">Lesson Title *</label>
                                <input type="text" name="lesson_title" id="lesson_title" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="skills_covered">Skills Covered *</label>
                                <textarea name="skills_covered" id="skills_covered" required></textarea>
                            </div>
                            
                            <div class="form-group">
                                <label for="progress_percentage">Progress Percentage *</label>
                                <input type="range" name="progress_percentage" id="progress_percentage" min="0" max="100" step="5" value="0">
                                <div class="progress-value" id="progressValue">0%</div>
                            </div>
                            
                            <div class="form-group">
                                <label for="notes">Notes & Observations</label>
                                <textarea name="notes" id="notes"></textarea>
                            </div>
                            
                            <div class="form-group">
                                <label for="homework_assigned">Homework Assigned</label>
                                <textarea name="homework_assigned" id="homework_assigned"></textarea>
                            </div>
                            
                            <div class="form-group">
                                <label for="next_lesson_focus">Next Lesson Focus</label>
                                <textarea name="next_lesson_focus" id="next_lesson_focus"></textarea>
                            </div>
                            
                            <button type="submit" name="update_progress" class="btn">Update Progress</button>
                        </form>
                    </div>
                </section>
                
                <!-- Progress History -->
                <section id="progress-history">
                    <h2>Progress History</h2>
                    
                    <?php if(count($progressHistory) > 0): ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Lesson</th>
                                        <th>Skills Covered</th>
                                        <th>Progress</th>
                                        <th>Instructor</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($progressHistory as $history): ?>
                                        <tr>
                                            <td><?php echo date('M j, Y', strtotime($history['created_at'])); ?></td>
                                            <td><?php echo htmlspecialchars($history['lesson_title']); ?></td>
                                            <td><?php echo nl2br(htmlspecialchars(substr($history['skills_covered'], 0, 100) . '...')); ?></td>
                                            <td>
                                                <div class="progress-container">
                                                    <div class="progress-bar">
                                                        <div class="progress-fill" style="width: <?php echo $history['progress_percentage']; ?>%;"></div>
                                                    </div>
                                                    <div class="progress-value"><?php echo $history['progress_percentage']; ?>%</div>
                                                </div>
                                            </td>
                                            <td><?php echo htmlspecialchars($history['instructor_name']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p>No progress history available for this student.</p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>
    </div>

    <!-- Footer -->
    <footer>
        <div class="footer-content">
            <div class="footer-section">
                <h4>About Asap Driving School</h4>
                <p>Your trusted partner in quality driving education. We are committed to providing the best training for new drivers.</p>
                <p><i class="fas fa-map-marker-alt"></i> Langata, Nairobi County, Kenya</p>
                <p><i class="fas fa-phone-alt"></i> +254 791 532 156</p>
                <p><i class="fas fa-envelope"></i> kvolatile2@gmail.com</p>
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
                <h4>Courses</h4>
                <div class="footer-links">
                    <a href="courses.php">Beginner Driving</a>
                    <a href="courses.php">Defensive Driving</a>
                    <a href="courses.php">Refresher Course</a>
                    <a href="courses.php">Commercial Driving</a>
                    <a href="courses.php">Motorcycle Training</a>
                </div>
            </div>
            
            <div class="footer-section">
                <h4>Follow Us</h4>
                <p>Stay connected with us on social media for updates and tips.</p>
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
            &copy; 2025 Asap Driving School. All rights reserved.
        </div>
    </footer>

    <script>
        // Update progress value display
        const progressSlider = document.getElementById('progress_percentage');
        const progressValue = document.getElementById('progressValue');
        
        if(progressSlider && progressValue) {
            progressSlider.addEventListener('input', function() {
                progressValue.textContent = this.value + '%';
            });
        }
        
        // Auto-fill lesson details when appointment is selected
        const appointmentSelect = document.getElementById('appointment_id');
        const lessonTitleInput = document.getElementById('lesson_title');
        const skillsCoveredInput = document.getElementById('skills_covered');
        const progressPercentageInput = document.getElementById('progress_percentage');
        const progressValueDisplay = document.getElementById('progressValue');
        
        if(appointmentSelect) {
            appointmentSelect.addEventListener('change', function() {
                const appointmentId = this.value;
                
                //  fetch this data via AJAX
                // demonstrate the concept
                if(appointmentId) {
                    // Simulate fetching appointment details
                    setTimeout(() => {
                        //  data from the server
                        lessonTitleInput.value = "Lesson " + (Math.floor(Math.random() * 30) + 1);
                        skillsCoveredInput.value = "Steering control, braking techniques, lane changing";
                        progressPercentageInput.value = "75";
                        progressValueDisplay.textContent = "75%";
                    }, 300);
                }
            });
        }
    </script>
</body>
</html>