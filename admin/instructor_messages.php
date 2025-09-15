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

// Handle sending message
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_message'])) {
    $student_id = $_POST['student_id'];
    $message = trim($_POST['message']);
    
    if(!empty($message)) {
        try {
            $stmt = $conn->prepare("
                INSERT INTO messages (sender_id, receiver_id, message, is_instructor_message, sent_at)
                VALUES (?, ?, ?, 1, NOW())
            ");
            $stmt->execute([$_SESSION['user_id'], $student_id, $message]);
            
            // Mark as read immediately since instructor is sending
            $message_id = $conn->lastInsertId();
            $stmt = $conn->prepare("UPDATE messages SET is_read = 1 WHERE id = ?");
            $stmt->execute([$message_id]);
            
            $success = "Message sent successfully!";
            
            // Return JSON response for AJAX requests
            if(isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'message_id' => $message_id]);
                exit();
            }
        } catch(PDOException $e) {
            $error = "Error sending message: " . $e->getMessage();
            
            if(isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => $error]);
                exit();
            }
        }
    }
}

// Handle marking messages as read
if(isset($_GET['mark_read'])) {
    try {
        $stmt = $conn->prepare("UPDATE messages SET is_read = 1 WHERE receiver_id = ? AND is_read = 0");
        $stmt->execute([$_SESSION['user_id']]);
        $success = "Messages marked as read";
    } catch(PDOException $e) {
        $error = "Error updating messages: " . $e->getMessage();
    }
}

// Handle AJAX request for getting messages
if(isset($_GET['get_messages']) && isset($_GET['student_id'])) {
    $student_id = $_GET['student_id'];
    
    try {
        $stmt = $conn->prepare("
            SELECT m.*, u.first_name, u.last_name,
                   CASE WHEN m.sender_id = ? THEN 1 ELSE 0 END as is_sent
            FROM messages m
            JOIN users u ON u.id = m.sender_id
            WHERE (m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?)
            ORDER BY m.sent_at ASC
        ");
        $stmt->execute([
            $_SESSION['user_id'],
            $_SESSION['user_id'],
            $student_id,
            $student_id,
            $_SESSION['user_id']
        ]);
        $messages = $stmt->fetchAll();
        
        // Mark messages as read
        $stmt = $conn->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0");
        $stmt->execute([$student_id, $_SESSION['user_id']]);
        
        header('Content-Type: application/json');
        echo json_encode(['messages' => $messages]);
        exit();
    } catch(PDOException $e) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Error fetching messages: ' . $e->getMessage()]);
        exit();
    }
}

// Handle AJAX request for checking new messages
if(isset($_GET['check_new_messages'])) {
    try {
        // Check for unread messages
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM messages WHERE receiver_id = ? AND is_read = 0");
        $stmt->execute([$_SESSION['user_id']]);
        $result = $stmt->fetch();
        $unreadCount = $result['count'];
        
        header('Content-Type: application/json');
        echo json_encode(['hasNewMessages' => $unreadCount > 0]);
        exit();
    } catch(PDOException $e) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Error checking messages: ' . $e->getMessage()]);
        exit();
    }
}

// Get unread message count
$unreadCount = 0;
try {
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM messages WHERE receiver_id = ? AND is_read = 0");
    $stmt->execute([$_SESSION['user_id']]);
    $result = $stmt->fetch();
    $unreadCount = $result['count'];
} catch(PDOException $e) {
    // Silently fail
}

// Get all messages grouped by student
$messageThreads = [];
try {
    $stmt = $conn->prepare("
        SELECT DISTINCT u.id as student_id, u.first_name as student_first_name, u.last_name as student_last_name,
               (SELECT COUNT(*) FROM messages WHERE sender_id = u.id AND receiver_id = ? AND is_read = 0) as unread_count,
               (SELECT m.message FROM messages m WHERE (m.sender_id = u.id AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = u.id) ORDER BY m.sent_at DESC LIMIT 1) as last_message,
               (SELECT m.sent_at FROM messages m WHERE (m.sender_id = u.id AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = u.id) ORDER BY m.sent_at DESC LIMIT 1) as last_message_time
        FROM users u
        JOIN messages m ON (u.id = m.sender_id OR u.id = m.receiver_id)
        WHERE (m.sender_id = ? OR m.receiver_id = ?) AND u.id != ?
        GROUP BY u.id
        ORDER BY last_message_time DESC
    ");
    $stmt->execute([
        $_SESSION['user_id'],
        $_SESSION['user_id'],
        $_SESSION['user_id'],
        $_SESSION['user_id'],
        $_SESSION['user_id'],
        $_SESSION['user_id'],
        $_SESSION['user_id'],
        $_SESSION['user_id']
    ]);
    
    $messageThreads = $stmt->fetchAll();
} catch(PDOException $e) {
    $error = "Error fetching message threads: " . $e->getMessage();
}

// Get students for new message dropdown
$students = [];
try {
    $stmt = $conn->prepare("
        SELECT DISTINCT u.id, u.first_name, u.last_name 
        FROM users u
        JOIN appointments a ON u.id = a.user_id
        WHERE a.instructor_id = ?
        ORDER BY u.last_name, u.first_name
    ");
    $stmt->execute([$instructorData['id']]);
    $students = $stmt->fetchAll();
} catch(PDOException $e) {
    // Silently fail
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages | Asap Driving School</title>
    <meta name="description" content="Instructor messages panel for Asap Driving School - communicate with your students">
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
        
        /* Messages Container */
        .messages-container {
    display: grid;
    grid-template-columns: 300px 1fr;
    gap: 1.5rem;
    height: calc(100vh - 300px); /* Increased from 250px to 300px */
    min-height: 500px; /* Add minimum height */
    position: relative;
    z-index: 1;
}
        
        /* Threads List */
        .threads-container {
            background: var(--secondary);
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }
        
        .threads-header {
            padding: 1rem;
            background-color: var(--dark);
            color: var(--secondary);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .threads-list {
    flex: 1;
    overflow-y: auto;
    max-height: calc(100vh - 400px); }
        
        .thread-item {
            padding: 1rem;
            border-bottom: 1px solid #eee;
            cursor: pointer;
            transition: background-color 0.3s;
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .thread-item:hover {
            background-color: #f9f9f9;
        }
        
        .thread-item.active {
            background-color: rgba(40, 167, 69, 0.1);
        }
        
        .thread-item.unread {
            background-color: rgba(40, 167, 69, 0.05);
            border-left: 3px solid var(--primary);
        }
        
        .thread-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: #e2f0fd;
            color: #218838;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            flex-shrink: 0;
        }
        
        .thread-content {
            flex: 1;
            min-width: 0;
        }
        
        .thread-name {
            font-weight: bold;
            margin-bottom: 0.3rem;
            display: flex;
            justify-content: space-between;
        }
        
        .thread-preview {
            color: #666;
            font-size: 0.9rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .thread-time {
            font-size: 0.8rem;
            color: #999;
        }
        
        .thread-badge {
            background-color: var(--primary);
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
        }
        
        /* Messages Content */
        .messages-content {
            background: var(--secondary);
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            display: flex;
            flex-direction: column;
        }
        
        .messages-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem;
            border-bottom: 1px solid #eee;
        }
        
        .messages-list-container {
            flex: 1;
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }
        
        .messages-list {
    flex: 1;
    overflow-y: auto;
    max-height: calc(100vh - 450px); /* Add max-height */
    padding: 1rem;
}
        
        .message-item {
            margin-bottom: 1rem;
            display: flex;
            gap: 0.8rem;
        }
        
        .message-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            flex-shrink: 0;
        }
        
        .message-received .message-avatar {
            background-color: #f1f1f1;
            color: #666;
        }
        
        .message-sent .message-avatar {
            background-color: #e2f0fd;
            color: #218838;
        }
        
        .message-content {
            max-width: 70%;
        }
        
        .message-received {
            justify-content: flex-start;
        }
        
        .message-sent {
            justify-content: flex-end;
        }
        
        .message-received .message-content {
            background-color: #f1f1f1;
            border-radius: 0 1rem 1rem 1rem;
        }
        
        .message-sent .message-content {
            background-color: #e2f0fd;
            border-radius: 1rem 0 1rem 1rem;
        }
        
        .message-bubble {
            padding: 0.8rem 1rem;
        }
        
        .message-meta {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.3rem;
            font-size: 0.9rem;
            color: #666;
        }
        
        .message-text {
            line-height: 1.5;
        }
        
        .message-status {
            font-size: 0.8rem;
            color: #666;
            margin-top: 0.3rem;
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }
        
        .message-status.read {
            color: var(--primary);
        }
        
        .message-status i {
            font-size: 0.7rem;
        }
        
        .new-message-form {
            padding: 1rem;
            border-top: 1px solid #eee;
        }
        
        .no-messages {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            height: 100%;
            text-align: center;
            color: #666;
            padding: 2rem;
        }
        
        .no-messages i {
            font-size: 3rem;
            color: #ddd;
            margin-bottom: 1rem;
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
            max-width: 600px;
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
        
        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.8rem;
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
    position: relative;
    z-index: 1; /* Changed from 0 to 1 */
    margin-top: auto; /* Add this to push footer down */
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
        
        /* Real-time messaging styles */
        .typing-indicator {
            color: #666;
            font-style: italic;
            font-size: 0.9rem;
            margin: 0 1rem 0.5rem;
            display: none;
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .messages-container {
                grid-template-columns: 1fr;
                height: auto;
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
            
            .message-content {
                max-width: 85%;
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
                <a href="instructor_schedule.php"><i class="fas fa-calendar-alt"></i> Schedule</a>
                <a href="instructor_messages.php" class="active"><i class="fas fa-envelope"></i> Messages <?php if($unreadCount > 0): ?><span class="badge"><?php echo $unreadCount; ?></span><?php endif; ?></a>
                <a href="instructor_profile.php"><i class="fas fa-user"></i> Profile</a>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="page-header">
                <h1>Messages</h1>
                <div>
                    <?php if($unreadCount > 0): ?>
                        <a href="instructor_messages.php?mark_read=1" class="btn btn-sm">Mark All as Read</a>
                    <?php endif; ?>
                    <button class="btn btn-sm" onclick="openNewMessageModal()">
                        <i class="fas fa-plus"></i> New Message
                    </button>
                </div>
            </div>
            
            <?php if(isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if(isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="messages-container">
                <!-- Message Threads List -->
                <div class="threads-container">
                    <div class="threads-header">
                        <h3>Conversations</h3>
                        <span><?php echo count($messageThreads); ?> threads</span>
                    </div>
                    
                    <div class="threads-list">
                        <?php if(empty($messageThreads)): ?>
                            <div class="no-messages">
                                <i class="fas fa-comment-slash"></i>
                                <p>No message threads yet</p>
                            </div>
                        <?php else: ?>
                            <?php foreach($messageThreads as $thread): ?>
                                <div class="thread-item <?php echo $thread['unread_count'] > 0 ? 'unread' : ''; ?>" 
                                     onclick="loadMessages(<?php echo $thread['student_id']; ?>, '<?php echo htmlspecialchars($thread['student_first_name'] . ' ' . htmlspecialchars($thread['student_last_name'])); ?>')">
                                    <div class="thread-avatar">
                                        <?php echo strtoupper(substr($thread['student_first_name'], 0, 1)); ?>
                                    </div>
                                    <div class="thread-content">
                                        <div class="thread-name">
                                            <?php echo htmlspecialchars($thread['student_first_name'] . ' ' . htmlspecialchars($thread['student_last_name'])); ?>
                                            <?php if($thread['unread_count'] > 0): ?>
                                                <span class="thread-badge"><?php echo $thread['unread_count']; ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="thread-preview">
                                            <?php 
                                            if (!empty($thread['last_message'])) {
                                                echo htmlspecialchars(substr($thread['last_message'], 0, 50));
                                                if(strlen($thread['last_message']) > 50) echo '...';
                                            } else {
                                                echo "No messages yet";
                                            }
                                            ?>
                                        </div>
                                        <div class="thread-time">
                                            <?php 
                                            if (!empty($thread['last_message_time'])) {
                                                echo date('M j, g:i a', strtotime($thread['last_message_time']));
                                            }
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Messages Content -->
                <div class="messages-content">
                    <div id="messages-header" class="messages-header" style="<?php echo empty($messageThreads) ? 'display:none;' : ''; ?>">
                        <h3 id="current-thread-name">Select a conversation</h3>
                    </div>
                    
                    <div id="typing-indicator" class="typing-indicator"></div>
                    
                    <div class="messages-list-container">
                        <div id="messages-list" class="messages-list">
                            <?php if(empty($messageThreads)): ?>
                                <div class="no-messages">
                                    <i class="fas fa-comments"></i>
                                    <h3>No messages yet</h3>
                                    <p>Select a student to start a conversation or create a new message</p>
                                    <button class="btn" onclick="openNewMessageModal()">
                                        <i class="fas fa-plus"></i> New Message
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div id="new-message-form" class="new-message-form" style="display: none;">
                        <form id="messageForm" method="POST" onsubmit="return sendMessage();">
                            <input type="hidden" name="send_message" value="1">
                            <input type="hidden" id="student_id" name="student_id" value="">
                            
                            <div class="form-group">
                                <textarea id="message" name="message" required placeholder="Type your message here..." oninput="handleTyping()"></textarea>
                            </div>
                            
                            <button type="submit" class="btn">Send Message</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- New Message Modal -->
    <div class="modal" id="newMessageModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>New Message</h3>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form id="newMessageForm" method="POST">
                    <input type="hidden" name="send_message" value="1">
                    
                    <div class="form-group">
                        <label for="new_student_id">Select Student</label>
                        <select id="new_student_id" name="student_id" required>
                            <option value="">Select a student</option>
                            <?php foreach($students as $student): ?>
                                <option value="<?php echo $student['id']; ?>">
                                    <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="new_message">Message</label>
                        <textarea id="new_message" name="message" required placeholder="Type your message here..."></textarea>
                    </div>
                    
                    <button type="submit" class="btn">Send Message</button>
                </form>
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

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        // Global variables
        let currentStudentId = null;
        let isTyping = false;
        let typingTimer;
        
        // Open new message modal
        function openNewMessageModal() {
            document.getElementById('newMessageModal').style.display = 'flex';
        }
        
        // Close modal
        function closeModal() {
            document.getElementById('newMessageModal').style.display = 'none';
        }
        
        // Load messages for a student
        function loadMessages(studentId, studentName) {
            currentStudentId = studentId;
            
            // Update UI
            document.getElementById('current-thread-name').textContent = studentName;
            document.getElementById('student_id').value = studentId;
            document.getElementById('new-message-form').style.display = 'block';
            
            // Mark thread as active
            document.querySelectorAll('.thread-item').forEach(item => {
                item.classList.remove('active');
            });
            event.currentTarget.classList.add('active');
            
            // Show loading state
            const messagesList = document.getElementById('messages-list');
            messagesList.innerHTML = '<div style="text-align: center; padding: 2rem;">Loading messages...</div>';
            
            // Fetch messages via AJAX
            $.ajax({
                url: 'instructor_messages.php?get_messages=1&student_id=' + studentId,
                type: 'GET',
                success: function(response) {
                    if(response.error) {
                        messagesList.innerHTML = '<div class="alert alert-error">' + response.error + '</div>';
                        return;
                    }
                    
                    if(response.messages.length === 0) {
                        messagesList.innerHTML = `
                            <div class="no-messages">
                                <i class="fas fa-comment-alt"></i>
                                <p>No messages yet with ${studentName}</p>
                                <p>Start the conversation!</p>
                            </div>
                        `;
                        return;
                    }
                    
                    // Display messages
                    messagesList.innerHTML = '';
                    response.messages.forEach(message => {
                        const isSent = message.is_sent == 1;
                        const messageClass = isSent ? 'message-sent' : 'message-received';
                        const initials = message.first_name.charAt(0).toUpperCase() + message.last_name.charAt(0).toUpperCase();
                        const readStatus = message.is_read ? 'read' : '';
                        
                        const messageElement = `
                            <div class="message-item ${messageClass}">
                                <div class="message-avatar">${initials}</div>
                                <div class="message-content">
                                    <div class="message-bubble">
                                        <div class="message-meta">
                                            <span>${message.first_name} ${message.last_name}</span>
                                            <span>${formatDateTime(message.sent_at)}</span>
                                        </div>
                                        <div class="message-text">${escapeHtml(message.message)}</div>
                                        ${isSent ? `<div class="message-status ${readStatus}">
                                            <i class="fas fa-check${message.is_read ? '-double' : ''}"></i>
                                            ${message.is_read ? 'Read' : 'Sent'}
                                        </div>` : ''}
                                    </div>
                                </div>
                            </div>
                        `;
                        
                        messagesList.insertAdjacentHTML('beforeend', messageElement);
                    });
                    
                    // Scroll to bottom
                    scrollToBottom();
                    
                    // Start checking for new messages
                    startMessagePolling();
                },
                error: function(xhr, status, error) {
                    messagesList.innerHTML = '<div class="alert alert-error">Error loading messages: ' + error + '</div>';
                }
            });
        }
        
        // Send message
        function sendMessage() {
            const messageInput = document.getElementById('message');
            const message = messageInput.value.trim();
            
            if(!message || !currentStudentId) return false;
            
            $.ajax({
                url: 'instructor_messages.php',
                type: 'POST',
                data: {
                    send_message: 1,
                    student_id: currentStudentId,
                    message: message
                },
                success: function(response) {
                    if(response.success) {
                        // Clear input
                        messageInput.value = '';
                        
                        // Reload messages
                        const studentName = document.getElementById('current-thread-name').textContent;
                        loadMessages(currentStudentId, studentName);
                    } else {
                        alert(response.error || 'Error sending message');
                    }
                },
                error: function(xhr, status, error) {
                    alert('Error sending message: ' + error);
                }
            });
            
            return false;
        }
        
        // Format date time
        function formatDateTime(dateTimeString) {
            const date = new Date(dateTimeString);
            return date.toLocaleString('en-US', {
                month: 'short',
                day: 'numeric',
                hour: 'numeric',
                minute: '2-digit',
                hour12: true
            });
        }
        
        // Escape HTML to prevent XSS
        function escapeHtml(unsafe) {
            return unsafe
                .replace(/&/g, "&amp;")
                .replace(/</g, "&lt;")
                .replace(/>/g, "&gt;")
                .replace(/"/g, "&quot;")
                .replace(/'/g, "&#039;");
        }
        
        // Scroll to bottom of messages
        function scrollToBottom() {
            const messagesList = document.getElementById('messages-list');
            messagesList.scrollTop = messagesList.scrollHeight;
        }
        
        // Handle typing indicator
        function handleTyping() {
            if(!isTyping) {
                isTyping = true;
                notifyTyping(true);
            }
            
            clearTimeout(typingTimer);
            typingTimer = setTimeout(() => {
                isTyping = false;
                notifyTyping(false);
            }, 1000);
        }
        
        // Notify server about typing status
        function notifyTyping(typing) {
            //  send this to the server via AJAX
            //  show/hide the indicator locally
            const typingIndicator = document.getElementById('typing-indicator');
            const studentName = document.getElementById('current-thread-name').textContent;
            
            if(typing) {
                typingIndicator.textContent = `${studentName} is typing...`;
                typingIndicator.style.display = 'block';
            } else {
                typingIndicator.style.display = 'none';
            }
        }
        
        // Start polling for new messages
        function startMessagePolling() {
            if(window.messagePollInterval) {
                clearInterval(window.messagePollInterval);
            }
            
            window.messagePollInterval = setInterval(() => {
                checkNewMessages();
            }, 5000); // Check every 5 seconds
        }
        
        // Check for new messages
        function checkNewMessages() {
            if(!currentStudentId) return;
            
            $.ajax({
                url: 'instructor_messages.php?check_new_messages=1',
                type: 'GET',
                success: function(response) {
                    if(response.hasNewMessages) {
                        const studentName = document.getElementById('current-thread-name').textContent;
                        loadMessages(currentStudentId, studentName);
                    }
                }
            });
        }
        
        // Initialize
        $(document).ready(function() {
            // Close modal when clicking outside
            window.addEventListener('click', function(event) {
                if(event.target == document.getElementById('newMessageModal')) {
                    closeModal();
                }
            });
            
            // Handle new message form submission
            $('#newMessageForm').submit(function(e) {
                e.preventDefault();
                
                $.ajax({
                    url: 'instructor_messages.php',
                    type: 'POST',
                    data: $(this).serialize(),
                    success: function(response) {
                        if(response.success) {
                            closeModal();
                            // Reload page to show new thread
                            location.reload();
                        } else {
                            alert(response.error || 'Error sending message');
                        }
                    },
                    error: function(xhr, status, error) {
                        alert('Error sending message: ' + error);
                    }
                });
            });
            
            // If there's a hash in URL (for deep linking to a student)
            if(window.location.hash) {
                const studentId = window.location.hash.substring(1);
                const threadItem = document.querySelector(`.thread-item[onclick*="${studentId}"]`);
                if(threadItem) {
                    const studentName = threadItem.querySelector('.thread-name').textContent.trim();
                    loadMessages(studentId, studentName);
                }
            }
        });
    </script>
</body>
</html>