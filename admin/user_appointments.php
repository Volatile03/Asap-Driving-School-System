<?php
session_start();
require_once 'db_connection.php';
require_once 'auth.php';
verifyStudent();

// Check if user is logged in
if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$userId = $_SESSION['user_id'];
$userName = $_SESSION['user_name'];
$userEmail = $_SESSION['user_email'];

// Get user appointments with detailed information
try {
    $stmt = $conn->prepare("
        SELECT a.*, c.name AS course_name, c.price,
               CONCAT(ui.first_name, ' ', ui.last_name) AS instructor_name,
               i.id AS instructor_id, i.license_number,
               v.make AS vehicle_make, v.model AS vehicle_model, v.license_plate, v.vehicle_type,
               a.lesson_type, a.lesson_title, a.lesson_content, a.skills_covered,
               a.homework_assigned, a.next_lesson_focus, a.progress, a.instructor_notes
        FROM appointments a 
        JOIN courses c ON a.course_id = c.id
        LEFT JOIN instructors i ON a.instructor_id = i.id
        LEFT JOIN users ui ON i.user_id = ui.id
        LEFT JOIN vehicles v ON a.vehicle_id = v.id
        WHERE a.user_id = ? 
        ORDER BY appointment_date DESC, appointment_time DESC
    ");
    $stmt->execute([$userId]);
    $appointments = $stmt->fetchAll();
} catch(PDOException $e) {
    $appointments = [];
    $appointmentsError = "Error fetching appointments: " . $e->getMessage();
}

// Get instructor availability for the current week
$instructorAvailability = [];
try {
    $stmt = $conn->prepare("
        SELECT ia.*, CONCAT(u.first_name, ' ', u.last_name) AS instructor_name
        FROM instructor_availability ia
        JOIN instructors i ON ia.instructor_id = i.id
        JOIN users u ON i.user_id = u.id
        WHERE ia.is_available = 1
        ORDER BY ia.day_of_week, ia.start_time
    ");
    $stmt->execute();
    $availabilityData = $stmt->fetchAll();
    
    // Organize availability by day
    foreach($availabilityData as $avail) {
        $instructorAvailability[$avail['day_of_week']][] = $avail;
    }
} catch(PDOException $e) {
    $availabilityError = "Error fetching instructor availability: " . $e->getMessage();
}

// Get unread message count for the user
$unreadCount = 0;
try {
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM messages WHERE receiver_id = ? AND is_read = 0");
    $stmt->execute([$userId]);
    $result = $stmt->fetch();
    $unreadCount = $result['count'];
} catch(PDOException $e) {
    // Silently fail, don't disrupt the page for this
}

// Handle appointment cancellation
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['cancel_appointment'])) {
    $appointmentId = $_POST['appointment_id'];
    
    try {
        // Verify the appointment belongs to the user
        $verifyStmt = $conn->prepare("SELECT id FROM appointments WHERE id = ? AND user_id = ?");
        $verifyStmt->execute([$appointmentId, $userId]);
        
        if ($verifyStmt->fetch()) {
            $stmt = $conn->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = ?");
            $stmt->execute([$appointmentId]);
            $success = "Appointment cancelled successfully!";
            
            // Refresh the page to show updated data
            header("Location: appointments.php");
            exit();
        } else {
            $error = "Appointment not found or you don't have permission to cancel it.";
        }
    } catch(PDOException $e) {
        $error = "Error cancelling appointment: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Appointments | Asap Driving School</title>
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
        
        /* Tabs */
        .tabs {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 2rem;
            border-bottom: 1px solid #ddd;
        }
        
        .tab {
            padding: 0.8rem 1.5rem;
            background-color: #f8f9fa;
            border: 1px solid #ddd;
            border-bottom: none;
            border-radius: 4px 4px 0 0;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .tab.active {
            background-color: var(--secondary);
            border-bottom: 1px solid var(--secondary);
            margin-bottom: -1px;
            font-weight: 600;
            color: var(--primary);
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
        }
        
        /* Appointment Cards */
        .appointments-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .appointment-card {
            background: var(--secondary);
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            overflow: hidden;
            transition: transform 0.3s;
        }
        
        .appointment-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .appointment-header {
            background-color: var(--primary);
            color: var(--secondary);
            padding: 1rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .appointment-title {
            font-size: 1.2rem;
            font-weight: bold;
        }
        
        .appointment-status {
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
        
        .appointment-body {
            padding: 1.5rem;
        }
        
        .appointment-details {
            display: grid;
            gap: 0.8rem;
            margin-bottom: 1.5rem;
        }
        
        .detail-item {
            display: flex;
            gap: 0.8rem;
        }
        
        .detail-icon {
            color: var(--primary);
            width: 20px;
        }
        
        .lesson-info {
            background-color: #f8f9fa;
            padding: 1rem;
            border-radius: 4px;
            margin-bottom: 1rem;
        }
        
        .lesson-info h4 {
            margin-bottom: 0.5rem;
            color: var(--dark);
        }
        
        .lesson-details {
            font-size: 0.9rem;
            color: #666;
        }
        
        .appointment-actions {
            display: flex;
            gap: 0.5rem;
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
        
        /* Availability Table */
        .availability-table {
            width: 100%;
            border-collapse: collapse;
            background: var(--secondary);
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .availability-table th,
        .availability-table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        
        .availability-table th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: var(--dark);
        }
        
        .availability-table tr:hover {
            background-color: #f8f9fa;
        }
        
        .time-slot {
            display: inline-block;
            padding: 0.3rem 0.8rem;
            background-color: #e9ecef;
            border-radius: 4px;
            font-size: 0.9rem;
            margin-right: 0.5rem;
            margin-bottom: 0.5rem;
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
        
        .alert-info {
            background-color: #d1ecf1;
            color: #0c5460;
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
            
            .appointments-grid {
                grid-template-columns: 1fr;
            }
            
            .appointment-actions {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
            }
            
            .availability-table {
                display: block;
                overflow-x: auto;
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
            <a href="appointments.php" class="active">My Appointments</a>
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
                <a href="appointments.php" class="active"><i class="fas fa-calendar"></i> Appointments</a>
                <a href="payments.php"><i class="fas fa-credit-card"></i> Payments</a>
                <a href="progress.php"><i class="fas fa-chart-line"></i> Progress</a>
                <a href="messages.php"><i class="fas fa-envelope"></i> Messages <?php if($unreadCount > 0): ?><span class="badge"><?php echo $unreadCount; ?></span><?php endif; ?></a>
                <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="page-header">
                <h1>My Appointments</h1>
                <div>
                    <span>Welcome, <?php echo htmlspecialchars($userName); ?></span>
                </div>
            </div>
            
            <?php if(isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if(isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <?php if(isset($appointmentsError)): ?>
                <div class="alert alert-error"><?php echo $appointmentsError; ?></div>
            <?php endif; ?>
            
            <!-- Tabs -->
            <div class="tabs">
                <div class="tab active" onclick="switchTab('appointments-tab')">My Appointments</div>
                <div class="tab" onclick="switchTab('availability-tab')">Instructor Availability</div>
            </div>
            
            <!-- Appointments Tab -->
            <div id="appointments-tab" class="tab-content active">
                <?php if(empty($appointments)): ?>
                    <div class="alert alert-info">
                        You don't have any appointments yet. <a href="appointment.php">Book your first appointment</a> to get started.
                    </div>
                <?php else: ?>
                    <div class="appointments-grid">
                        <?php foreach($appointments as $appt): ?>
                            <div class="appointment-card">
                                <div class="appointment-header">
                                    <div class="appointment-title"><?php echo htmlspecialchars($appt['course_name']); ?></div>
                                    <span class="appointment-status status-<?php echo $appt['status']; ?>">
                                        <?php echo ucfirst($appt['status']); ?>
                                    </span>
                                </div>
                                
                                <div class="appointment-body">
                                    <div class="appointment-details">
                                        <div class="detail-item">
                                            <span class="detail-icon"><i class="fas fa-calendar"></i></span>
                                            <span><?php echo date('l, F j, Y', strtotime($appt['appointment_date'])); ?></span>
                                        </div>
                                        
                                        <div class="detail-item">
                                            <span class="detail-icon"><i class="fas fa-clock"></i></span>
                                            <span><?php echo date('g:i A', strtotime($appt['appointment_time'])); ?></span>
                                        </div>
                                        
                                        <?php if(!empty($appt['instructor_name'])): ?>
                                        <div class="detail-item">
                                            <span class="detail-icon"><i class="fas fa-user"></i></span>
                                            <span>Instructor: <?php echo htmlspecialchars($appt['instructor_name']); ?></span>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if(!empty($appt['vehicle_make'])): ?>
                                        <div class="detail-item">
                                            <span class="detail-icon"><i class="fas fa-car"></i></span>
                                            <span>Vehicle: <?php echo htmlspecialchars($appt['vehicle_make'] . ' ' . $appt['vehicle_model'] . ' (' . $appt['license_plate'] . ')'); ?></span>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if(!empty($appt['lesson_type'])): ?>
                                        <div class="detail-item">
                                            <span class="detail-icon"><i class="fas fa-book"></i></span>
                                            <span>Lesson Type: <?php echo ucfirst($appt['lesson_type']); ?></span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if($appt['progress'] > 0): ?>
                                    <div class="progress-container">
                                        <div class="progress-bar">
                                            <div class="progress-fill" style="width: <?php echo $appt['progress']; ?>%"></div>
                                        </div>
                                        <small>Progress: <?php echo $appt['progress']; ?>%</small>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if(!empty($appt['lesson_title']) || !empty($appt['skills_covered'])): ?>
                                    <div class="lesson-info">
                                        <?php if(!empty($appt['lesson_title'])): ?>
                                        <h4><?php echo htmlspecialchars($appt['lesson_title']); ?></h4>
                                        <?php endif; ?>
                                        
                                        <div class="lesson-details">
                                            <?php if(!empty($appt['skills_covered'])): ?>
                                            <p><strong>Skills Covered:</strong> <?php echo htmlspecialchars($appt['skills_covered']); ?></p>
                                            <?php endif; ?>
                                            
                                            <?php if(!empty($appt['homework_assigned'])): ?>
                                            <p><strong>Homework:</strong> <?php echo htmlspecialchars($appt['homework_assigned']); ?></p>
                                            <?php endif; ?>
                                            
                                            <?php if(!empty($appt['next_lesson_focus'])): ?>
                                            <p><strong>Next Lesson:</strong> <?php echo htmlspecialchars($appt['next_lesson_focus']); ?></p>
                                            <?php endif; ?>
                                            
                                            <?php if(!empty($appt['instructor_notes'])): ?>
                                            <p><strong>Instructor Notes:</strong> <?php echo htmlspecialchars($appt['instructor_notes']); ?></p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <div class="appointment-actions">
                                        <?php if(in_array($appt['status'], ['pending', 'confirmed'])): ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="appointment_id" value="<?php echo $appt['id']; ?>">
                                                <button type="submit" name="cancel_appointment" class="btn btn-outline btn-sm" 
                                                        onclick="return confirm('Are you sure you want to cancel this appointment?')">
                                                    <i class="fas fa-times"></i> Cancel
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        
                                        <?php if($appt['status'] == 'confirmed' && $appt['payment_status'] == 'unpaid'): ?>
                                            <a href="appointment.php?pay=<?php echo $appt['id']; ?>" class="btn btn-sm">
                                                <i class="fas fa-credit-card"></i> Pay Now
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Availability Tab -->
            <div id="availability-tab" class="tab-content">
                <h2>Instructor Availability This Week</h2>
                <p>Check when instructors are available for lessons. This helps you plan your appointments.</p>
                
                <?php if(isset($availabilityError)): ?>
                    <div class="alert alert-error"><?php echo $availabilityError; ?></div>
                <?php elseif(empty($instructorAvailability)): ?>
                    <div class="alert alert-info">
                        No instructor availability information available at the moment.
                    </div>
                <?php else: ?>
                    <table class="availability-table">
                        <thead>
                            <tr>
                                <th>Day</th>
                                <th>Available Instructors & Times</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                            foreach($daysOfWeek as $day): 
                            ?>
                                <tr>
                                    <td><strong><?php echo $day; ?></strong></td>
                                    <td>
                                        <?php if(isset($instructorAvailability[$day])): ?>
                                            <?php foreach($instructorAvailability[$day] as $avail): ?>
                                                <div class="time-slot">
                                                    <strong><?php echo htmlspecialchars($avail['instructor_name']); ?></strong>: 
                                                    <?php echo date('g:i A', strtotime($avail['start_time'])); ?> - 
                                                    <?php echo date('g:i A', strtotime($avail['end_time'])); ?>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <span class="text-muted">No instructors available</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer>
        <div class="footer-content">
            <div class="footer-section">
                <h4>Get In Touch</h4>
                <p><i class="fas fa-map-marker-alt"></i> Langata, Nairobi County, Kenya</p>
                <p><i class="fas fa-phone-alt"></i> +254 791 532 156</p>
                <p><i class="fas fa-envelope"></i> kvolatile1@gmail.com</p>
                <p><i class="fas fa-clock"></i> Mon-Fri: 8:00 AM - 4:00 PM</p>
            </div>
            <div class="footer-section">
                <h4>Quick Links</h4>
                <div class="footer-links">
                    <a href="index.php">Home</a>
                    <a href="about.php">About Us</a>
                    <a href="courses.php">Courses</a>
                    <a href="appointment.php">Book Appointment</a>
                    <a href="contact.php">Contact</a>
                </div>
            </div>
            <div class="footer-section">
                <h4>School Info</h4>
                <p>Certified Instructors</p>
                <p>Well-maintained Vehicles</p>
                <p>Dedicated Secretary</p>
                <p>Licensed by NTSA</p>
            </div>
            <div class="footer-section">
                <h4>Connect With Us</h4>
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
            <p>&copy; 2025 Asap Driving School. All Rights Reserved.</p>
        </div>
    </footer>

    <!-- Scripts -->
    <script>
        // Tab switching functionality
        function switchTab(tabId) {
            // Hide all tab contents
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Show selected tab content
            document.getElementById(tabId).classList.add('active');
            
            // Update active tab
            document.querySelectorAll('.tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Find and activate the clicked tab
            event.target.classList.add('active');
        }
        
        // Set progress bar animation
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.progress-fill').forEach(progressBar => {
                const width = progressBar.style.width;
                progressBar.style.width = '0';
                setTimeout(() => {
                    progressBar.style.width = width;
                }, 100);
            });
        });
        
        // Prevent form resubmission on page refresh
        if (window.history.replaceState) {
            window.history.replaceState(null, null, window.location.href);
        }
    </script>
</body>
</html>