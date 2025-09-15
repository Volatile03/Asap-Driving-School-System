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
    $stmt = $conn->prepare("SELECT i.*, u.first_name, u.last_name FROM instructors i JOIN users u ON i.user_id = u.id WHERE i.user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $instructorData = $stmt->fetch();
    
    if(!$instructorData) {
        header("Location: dashboard.php");
        exit();
    }
} catch(PDOException $e) {
    die("Error checking instructor status: " . $e->getMessage());
}

// Get schedule parameters
$month = isset($_GET['month']) ? (int)$_GET['month'] : date('n');
$year = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');
$student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : null;

// Get instructor's schedule
$schedule = [];
try {
    $query = "
        SELECT a.id, u.id as student_id, u.first_name, u.last_name, c.name as course_name, 
               a.appointment_date, a.appointment_time, a.status, a.progress
        FROM appointments a
        JOIN users u ON a.user_id = u.id
        JOIN courses c ON a.course_id = c.id
        WHERE a.instructor_id = ? 
        AND MONTH(a.appointment_date) = ? 
        AND YEAR(a.appointment_date) = ?
    ";
    
    $params = [$_SESSION['instructor_id'], $month, $year];
    
    if($student_id) {
        $query .= " AND a.user_id = ?";
        $params[] = $student_id;
    }
    
    $query .= " ORDER BY a.appointment_date, a.appointment_time";
    
    $stmt = $conn->prepare($query);
    $stmt->execute($params);
    $schedule = $stmt->fetchAll();
} catch(PDOException $e) {
    $error = "Error fetching schedule: " . $e->getMessage();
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

// Get students for filter dropdown
$students = [];
try {
    $stmt = $conn->prepare("
        SELECT DISTINCT u.id, u.first_name, u.last_name 
        FROM users u
        JOIN appointments a ON u.id = a.user_id
        WHERE a.instructor_id = ?
        ORDER BY u.last_name, u.first_name
    ");
    $stmt->execute([$_SESSION['instructor_id']]);
    $students = $stmt->fetchAll();
} catch(PDOException $e) {
    // Silently fail
}

// Generate calendar data
$daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
$firstDayOfMonth = date('N', strtotime("$year-$month-01"));
$weeksInMonth = ceil(($daysInMonth + $firstDayOfMonth - 1) / 7);

// Group lessons by date for calendar view
$lessonsByDate = [];
foreach($schedule as $lesson) {
    $date = $lesson['appointment_date'];
    if(!isset($lessonsByDate[$date])) {
        $lessonsByDate[$date] = [];
    }
    $lessonsByDate[$date][] = $lesson;
}

// Navigation for previous/next month
$prevMonth = $month - 1;
$prevYear = $year;
if($prevMonth < 1) {
    $prevMonth = 12;
    $prevYear--;
}

$nextMonth = $month + 1;
$nextYear = $year;
if($nextMonth > 12) {
    $nextMonth = 1;
    $nextYear++;
}

// Get today's lessons count
$todaysLessonsCount = 0;
try {
    $stmt = $conn->prepare("
        SELECT COUNT(*) as count 
        FROM appointments 
        WHERE instructor_id = ? AND appointment_date = CURDATE()
    ");
    $stmt->execute([$_SESSION['instructor_id']]);
    $result = $stmt->fetch();
    $todaysLessonsCount = $result['count'];
} catch(PDOException $e) {
    // Silently fail
}

// Get upcoming lessons count (next 7 days)
$upcomingLessonsCount = 0;
try {
    $stmt = $conn->prepare("
        SELECT COUNT(*) as count 
        FROM appointments 
        WHERE instructor_id = ? 
        AND appointment_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
    ");
    $stmt->execute([$_SESSION['instructor_id']]);
    $result = $stmt->fetch();
    $upcomingLessonsCount = $result['count'];
} catch(PDOException $e) {
    // Silently fail
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Schedule | Asap Driving School</title>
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
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: var(--secondary);
            padding: 1.5rem;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .stat-card h3 {
            font-size: 0.9rem;
            color: #666;
            margin-bottom: 0.5rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: var(--primary);
        }
        
        /* Calendar Styles */
        .calendar-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .calendar-nav {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .calendar-title {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--dark);
        }
        
        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 0.5rem;
            margin-bottom: 2rem;
        }
        
        .calendar-day-header {
            text-align: center;
            font-weight: bold;
            padding: 0.8rem;
            background-color: var(--primary);
            color: var(--secondary);
            border-radius: 4px;
        }
        
        .calendar-day {
            min-height: 120px;
            border: 1px solid #ddd;
            padding: 0.5rem;
            background-color: var(--secondary);
            border-radius: 4px;
            transition: all 0.3s;
        }
        
        .calendar-day:hover {
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
            transform: translateY(-2px);
        }
        
        .calendar-day.empty {
            background-color: #f9f9f9;
        }
        
        .calendar-date {
            font-weight: bold;
            margin-bottom: 0.5rem;
            color: var(--dark);
            padding: 0.2rem;
            border-radius: 4px;
            text-align: center;
        }
        
        .calendar-date.today {
            background-color: var(--primary);
            color: var(--secondary);
        }
        
        .calendar-lesson {
            font-size: 0.8rem;
            padding: 0.5rem;
            margin-bottom: 0.3rem;
            background-color: rgba(40, 167, 69, 0.1);
            border-left: 3px solid var(--primary);
            border-radius: 4px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .calendar-lesson:hover {
            background-color: rgba(40, 167, 69, 0.2);
        }
        
        .calendar-lesson-time {
            font-weight: bold;
            color: var(--primary);
            font-size: 0.7rem;
        }
        
        .calendar-lesson-student {
            font-size: 0.8rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        /* Schedule List */
        .schedule-list {
            margin-top: 2rem;
        }
        
        .schedule-filter {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .schedule-filter label {
            font-weight: 500;
        }
        
        .schedule-filter select {
            padding: 0.5rem 1rem;
            border-radius: 4px;
            border: 1px solid #ddd;
            background-color: var(--secondary);
        }
        
        .schedule-day {
            margin-bottom: 2rem;
            background-color: var(--secondary);
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .schedule-day-header {
            font-size: 1.2rem;
            font-weight: bold;
            color: var(--secondary);
            background-color: var(--dark);
            padding: 1rem;
            margin-bottom: 0;
        }
        
        .schedule-lesson {
            display: grid;
            grid-template-columns: 100px 1fr 1fr 100px;
            gap: 1rem;
            padding: 1rem;
            border-bottom: 1px solid #eee;
            align-items: center;
        }
        
        .schedule-lesson:last-child {
            border-bottom: none;
        }
        
        .schedule-lesson:hover {
            background-color: #f9f9f9;
        }
        
        .schedule-lesson-time {
            font-weight: bold;
            color: var(--primary);
        }
        
        .schedule-lesson-student {
            font-weight: 500;
        }
        
        .schedule-lesson-course {
            color: #666;
        }
        
        .schedule-lesson-status {
            text-align: right;
        }
        
        /* Status Badges */
        .status {
            display: inline-block;
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .status-confirmed {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status-completed {
            background-color: #d1ecf1;
            color: #0c5460;
        }
        
        .status-cancelled {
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
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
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
            
            .calendar-day {
                min-height: 80px;
            }
            
            .schedule-lesson {
                grid-template-columns: 1fr;
                gap: 0.5rem;
            }
            
            .schedule-lesson-status {
                text-align: left;
            }
            
            .calendar-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .calendar-nav {
                width: 100%;
                justify-content: space-between;
            }
        }
        
        @media (max-width: 480px) {
            .calendar-day-header {
                padding: 0.5rem;
                font-size: 0.8rem;
            }
            
            .calendar-day {
                min-height: 60px;
                padding: 0.3rem;
            }
            
            .calendar-lesson {
                display: none;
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
                    <?php echo strtoupper(substr($instructorData['first_name'], 0, 1)); ?>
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
                <a href="instructor_schedule.php" class="active"><i class="fas fa-calendar-alt"></i> Schedule</a>
                <a href="instructor_messages.php"><i class="fas fa-envelope"></i> Messages <?php if($unreadCount > 0): ?><span class="badge"><?php echo $unreadCount; ?></span><?php endif; ?></a>
                <a href="instructor_profile.php"><i class="fas fa-user"></i> Profile</a>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="page-header">
                <h1>My Schedule</h1>
                <div>
                    <span><?php echo date('F j, Y'); ?></span>
                </div>
            </div>
            
            <?php if(isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <!-- Quick Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Today's Lessons</h3>
                    <div class="stat-number"><?php echo $todaysLessonsCount; ?></div>
                </div>
                <div class="stat-card">
                    <h3>This Month</h3>
                    <div class="stat-number"><?php echo count($schedule); ?></div>
                </div>
                <div class="stat-card">
                    <h3>Upcoming (7 days)</h3>
                    <div class="stat-number"><?php echo $upcomingLessonsCount; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Viewing</h3>
                    <div class="stat-number"><?php echo date('F Y', strtotime("$year-$month-01")); ?></div>
                </div>
            </div>
            
            <!-- Calendar Navigation -->
            <div class="calendar-header">
                <div class="calendar-nav">
                    <a href="instructor_schedule.php?month=<?php echo $prevMonth; ?>&year=<?php echo $prevYear; ?><?php echo $student_id ? '&student_id='.$student_id : ''; ?>" class="btn btn-outline">
                        <i class="fas fa-chevron-left"></i> Previous
                    </a>
                    <span class="calendar-title"><?php echo date('F Y', strtotime("$year-$month-01")); ?></span>
                    <a href="instructor_schedule.php?month=<?php echo $nextMonth; ?>&year=<?php echo $nextYear; ?><?php echo $student_id ? '&student_id='.$student_id : ''; ?>" class="btn btn-outline">
                        Next <i class="fas fa-chevron-right"></i>
                    </a>
                </div>
                
                <div class="schedule-filter">
                    <label for="student_filter">Filter by Student:</label>
                    <select id="student_filter" onchange="filterStudent(this.value)">
                        <option value="">All Students</option>
                        <?php foreach($students as $student): ?>
                            <option value="<?php echo $student['id']; ?>" <?php echo $student_id == $student['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn" onclick="printSchedule()">
                        <i class="fas fa-print"></i> Print Schedule
                    </button>
                </div>
            </div>
            
            <!-- Calendar View -->
            <div class="calendar-grid">
                <div class="calendar-day-header">Mon</div>
                <div class="calendar-day-header">Tue</div>
                <div class="calendar-day-header">Wed</div>
                <div class="calendar-day-header">Thu</div>
                <div class="calendar-day-header">Fri</div>
                <div class="calendar-day-header">Sat</div>
                <div class="calendar-day-header">Sun</div>
                
                <?php
                $dayCount = 1;
                $today = date('Y-m-d');
                
                for($i = 1; $i <= $weeksInMonth; $i++):
                    for($j = 1; $j <= 7; $j++):
                        if(($i === 1 && $j < $firstDayOfMonth) || ($dayCount > $daysInMonth)):
                            echo '<div class="calendar-day empty"></div>';
                        else:
                            $currentDate = date('Y-m-d', strtotime("$year-$month-$dayCount"));
                            $isToday = ($currentDate === $today);
                            ?>
                            <div class="calendar-day">
                                <div class="calendar-date <?php echo $isToday ? 'today' : ''; ?>"><?php echo $dayCount; ?></div>
                                <?php if(isset($lessonsByDate[$currentDate])): ?>
                                    <?php foreach($lessonsByDate[$currentDate] as $lesson): ?>
                                        <div class="calendar-lesson" onclick="openLessonDetails(<?php echo $lesson['id']; ?>)">
                                            <div class="calendar-lesson-time"><?php echo date('g:i A', strtotime($lesson['appointment_time'])); ?></div>
                                            <div class="calendar-lesson-student"><?php echo htmlspecialchars($lesson['first_name'] . ' ' . $lesson['last_name']); ?></div>
                                            <div><?php echo htmlspecialchars($lesson['course_name']); ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                            <?php
                            $dayCount++;
                        endif;
                    endfor;
                endfor;
                ?>
            </div>
            
            <!-- List View -->
            <div class="schedule-list">
                <h2>Detailed Schedule</h2>
                
                <?php if(empty($schedule)): ?>
                    <div class="alert">No lessons scheduled for this period.</div>
                <?php else: ?>
                    <?php
                    $currentDate = null;
                    foreach($schedule as $lesson):
                        $lessonDate = $lesson['appointment_date'];
                        if($lessonDate !== $currentDate):
                            $currentDate = $lessonDate;
                            ?>
                            <div class="schedule-day">
                                <div class="schedule-day-header">
                                    <?php echo date('l, F j, Y', strtotime($lessonDate)); ?>
                                </div>
                        <?php endif; ?>
                        
                        <div class="schedule-lesson">
                            <div class="schedule-lesson-time"><?php echo date('g:i A', strtotime($lesson['appointment_time'])); ?></div>
                            <div class="schedule-lesson-student"><?php echo htmlspecialchars($lesson['first_name'] . ' ' . $lesson['last_name']); ?></div>
                            <div class="schedule-lesson-course"><?php echo htmlspecialchars($lesson['course_name']); ?></div>
                            <div class="schedule-lesson-status">
                                <span class="status status-<?php echo str_replace(' ', '-', strtolower($lesson['status'])); ?>">
                                    <?php echo ucfirst($lesson['status']); ?>
                                </span>
                            </div>
                        </div>
                        
                        <?php if(next($schedule) && $schedule[key($schedule)]['appointment_date'] !== $currentDate): ?>
                            </div> <!-- Close schedule-day -->
                        <?php endif; ?>
                    <?php endforeach; ?>
                    </div> <!-- Close last schedule-day if not already closed -->
                <?php endif; ?>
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
                    <a href="appointment.php"><i class="fas fa-calendar-check"></i> Book Appointment</a>
                    <a href="contact.php"><i class="fas fa-envelope"></i> Contact</a>
                </div>
            </div>
            
            <div class="footer-section">
                <h4>Contact Info</h4>
                <p><i class="fas fa-map-marker-alt"></i> Langata Road, Nairobi, Kenya</p>
                <p><i class="fas fa-phone-alt"></i> +254 791 532 156</p>
                <p><i class="fas fa-envelope"></i> kvolatile2@gmail.com</p>
                <p><i class="fas fa-clock"></i> Mon-Fri: 8:00 AM - 4:00 PM</p>
                
                <div class="social-icons">
                    <a href="https://www.facebook.com/kiarie03" target="_blank" title="Facebook"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://twitter.com/volatile_3" target="_blank" title="Twitter"><i class="fab fa-twitter"></i></a>
                    <a href="https://www.instagram.com/kiarie_03" target="_blank" title="Instagram"><i class="fab fa-instagram"></i></a>
                    <a href="https://www.linkedin.com/in/kiarie_03" target="_blank" title="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
                </div>
            </div>
            
            <div class="footer-section">
                <h4>Newsletter</h4>
                <p>Subscribe to our newsletter for updates and driving tips.</p>
                <form action="#" method="POST">
                    <div class="form-group">
                        <input type="email" name="email" placeholder="Your Email" required>
                    </div>
                    <button type="submit" class="btn">Subscribe</button>
                </form>
            </div>
        </div>
        
        <div class="copyright">
            <p>&copy; <?php echo date('Y'); ?> Asap Driving School. All Rights Reserved.</p>
        </div>
    </footer>

    <!-- Scripts -->
    <script>
        // Filter students
        function filterStudent(studentId) {
            const url = new URL(window.location.href);
            if(studentId) {
                url.searchParams.set('student_id', studentId);
            } else {
                url.searchParams.delete('student_id');
            }
            window.location.href = url.toString();
        }
        
        // Print schedule
        function printSchedule() {
            const printContent = document.querySelector('.schedule-list').innerHTML;
            const originalContent = document.body.innerHTML;
            
            document.body.innerHTML = `
                                <h1 style="text-align:center;margin-bottom:1rem;">Asap Driving School - Instructor Schedule</h1>
                <h2 style="text-align:center;margin-bottom:2rem;"><?php echo htmlspecialchars($instructorData['first_name'] . ' ' . $instructorData['last_name']); ?></h2>
                <h3 style="text-align:center;margin-bottom:2rem;"><?php echo date('F Y', strtotime("$year-$month-01")); ?></h3>
                ${printContent}
            `;
            
            window.print();
            document.body.innerHTML = originalContent;
        }
        
        // Open lesson details 
        function openLessonDetails(lessonId) {
            // lesson details
            alert('Lesson details for ID: ' + lessonId + '\nfull details.');
        }
        
        // Auto-refresh the page every 5 minutes to keep schedule updated
        setTimeout(() => {
            window.location.reload();
        }, 300000); // 300000ms = 5 minutes
    </script>
</body>
</html>