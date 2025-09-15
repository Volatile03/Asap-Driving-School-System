<?php
session_start();
require_once 'db_connection.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$userId = $_SESSION['user_id'];
$userName = $_SESSION['user_name'];
$userRole = $_SESSION['user_role'] ?? 'student';

// Handle AJAX requests for real-time messaging
if (isset($_GET['action'])) {
    header('Content-Type: application/json');
    
    switch ($_GET['action']) {
        case 'get_messages':
            if (!isset($_GET['recipient_id'])) {
                echo json_encode(['error' => 'Recipient ID required']);
                exit();
            }
            
            $recipientId = $_GET['recipient_id'];
            
            try {
                // Mark messages as read when retrieved
                $stmt = $conn->prepare("
                    UPDATE messages 
                    SET is_read = 1 
                    WHERE sender_id = ? AND receiver_id = ? AND is_read = 0
                ");
                $stmt->execute([$recipientId, $userId]);
                
                // Get messages between current user and recipient
                $stmt = $conn->prepare("
                    SELECT m.*, 
                           u.first_name, u.last_name,
                           CASE WHEN m.sender_id = ? THEN 'sent' ELSE 'received' END AS direction
                    FROM messages m
                    JOIN users u ON m.sender_id = u.id
                    WHERE (m.sender_id = ? AND m.receiver_id = ?) 
                       OR (m.sender_id = ? AND m.receiver_id = ?)
                    ORDER BY m.sent_at ASC
                ");
                $stmt->execute([$userId, $userId, $recipientId, $recipientId, $userId]);
                $messages = $stmt->fetchAll();
                
                echo json_encode(['messages' => $messages]);
            } catch(PDOException $e) {
                echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
            }
            exit();
            
        case 'send_message':
            if (!isset($_POST['recipient_id']) || !isset($_POST['message'])) {
                echo json_encode(['error' => 'Recipient and message required']);
                exit();
            }
            
            $recipientId = $_POST['recipient_id'];
            $messageContent = trim($_POST['message']);
            
            if (empty($messageContent)) {
                echo json_encode(['error' => 'Message cannot be empty']);
                exit();
            }
            
            try {
                $stmt = $conn->prepare("
                    INSERT INTO messages (sender_id, receiver_id, message, sent_at) 
                    VALUES (?, ?, ?, NOW())
                ");
                $stmt->execute([$userId, $recipientId, $messageContent]);
                
                echo json_encode(['success' => true, 'message_id' => $conn->lastInsertId()]);
            } catch(PDOException $e) {
                echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
            }
            exit();
            
        case 'get_conversations':
            try {
                // Get all unique conversations for the current user
                $stmt = $conn->prepare("
                    SELECT u.id, u.first_name, u.last_name, u.role,
                           (SELECT COUNT(*) FROM messages 
                            WHERE sender_id = u.id AND receiver_id = ? AND is_read = 0) AS unread_count,
                           (SELECT message FROM messages 
                            WHERE (sender_id = u.id AND receiver_id = ?) 
                               OR (sender_id = ? AND receiver_id = u.id) 
                            ORDER BY sent_at DESC LIMIT 1) AS last_message,
                           (SELECT sent_at FROM messages 
                            WHERE (sender_id = u.id AND receiver_id = ?) 
                               OR (sender_id = ? AND receiver_id = u.id) 
                            ORDER BY sent_at DESC LIMIT 1) AS last_message_time
                    FROM users u
                    WHERE u.id IN (
                        SELECT DISTINCT 
                            CASE 
                                WHEN sender_id = ? THEN receiver_id 
                                ELSE sender_id 
                            END AS conversation_partner
                        FROM messages 
                        WHERE sender_id = ? OR receiver_id = ?
                    )
                    AND u.id != ?
                    ORDER BY last_message_time DESC
                ");
                $stmt->execute([$userId, $userId, $userId, $userId, $userId, $userId, $userId, $userId, $userId]);
                $conversations = $stmt->fetchAll();
                
                echo json_encode(['conversations' => $conversations]);
            } catch(PDOException $e) {
                echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
            }
            exit();
            
        case 'check_new_messages':
            if (!isset($_GET['recipient_id'])) {
                echo json_encode(['error' => 'Recipient ID required']);
                exit();
            }
            
            $recipientId = $_GET['recipient_id'];
            
            try {
                $stmt = $conn->prepare("
                    SELECT COUNT(*) AS new_messages 
                    FROM messages 
                    WHERE sender_id = ? AND receiver_id = ? AND is_read = 0
                ");
                $stmt->execute([$recipientId, $userId]);
                $result = $stmt->fetch();
                
                echo json_encode(['new_messages' => $result['new_messages']]);
            } catch(PDOException $e) {
                echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
            }
            exit();
    }
}

// Get potential message recipients based on user role
if ($userRole === 'student') {
    // Students can message instructors
    $stmt = $conn->prepare("
        SELECT u.id, u.first_name, u.last_name 
        FROM users u 
        JOIN instructors i ON u.id = i.user_id 
        WHERE u.is_active = 1
        ORDER BY u.first_name, u.last_name
    ");
} else if (in_array($userRole, ['instructor', 'admin', 'super_admin'])) {
    // Instructors/admins can message students and other staff
    $stmt = $conn->prepare("
        SELECT u.id, u.first_name, u.last_name 
        FROM users u 
        WHERE u.is_active = 1 AND u.id != ?
        ORDER BY u.first_name, u.last_name
    ");
    $stmt->execute([$userId]);
} else {
    $recipients = [];
}

try {
    $stmt->execute();
    $recipients = $stmt->fetchAll();
} catch(PDOException $e) {
    $recipients = [];
    $error = "Error fetching recipients: " . $e->getMessage();
}

// Get conversations for sidebar
try {
    $stmt = $conn->prepare("
        SELECT u.id, u.first_name, u.last_name, u.role,
               (SELECT COUNT(*) FROM messages 
                WHERE sender_id = u.id AND receiver_id = ? AND is_read = 0) AS unread_count,
               (SELECT message FROM messages 
                WHERE (sender_id = u.id AND receiver_id = ?) 
                   OR (sender_id = ? AND receiver_id = u.id) 
                ORDER BY sent_at DESC LIMIT 1) AS last_message,
               (SELECT sent_at FROM messages 
                WHERE (sender_id = u.id AND receiver_id = ?) 
                   OR (sender_id = ? AND receiver_id = u.id) 
                ORDER BY sent_at DESC LIMIT 1) AS last_message_time
        FROM users u
        WHERE u.id IN (
            SELECT DISTINCT 
                CASE 
                    WHEN sender_id = ? THEN receiver_id 
                    ELSE sender_id 
                END AS conversation_partner
            FROM messages 
            WHERE sender_id = ? OR receiver_id = ?
        )
        AND u.id != ?
        ORDER BY last_message_time DESC
    ");
    $stmt->execute([$userId, $userId, $userId, $userId, $userId, $userId, $userId, $userId, $userId]);
    $conversations = $stmt->fetchAll();
} catch(PDOException $e) {
    $conversations = [];
    $error = "Error fetching conversations: " . $e->getMessage();
}

// Get unread message count for the badge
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
    <title>Messages | Asap Driving School</title>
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
            display: flex;
            flex-direction: column;
            min-height: 100vh;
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
            flex: 1;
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
            display: flex;
            flex-direction: column;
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
        
        /* Messages Layout - FIXED */
        .messages-container {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 1.5rem;
            flex: 1;
            min-height: 0; /* Crucial for flexbox children to respect overflow */
        }
        
        /* Conversations Sidebar */
        .conversations-sidebar {
            background: var(--secondary);
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }
        
        .conversations-header {
            padding: 1rem;
            background-color: var(--dark);
            color: var(--secondary);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .conversations-list {
            flex: 1;
            overflow-y: auto;
        }
        
        .conversation-item {
            padding: 1rem;
            border-bottom: 1px solid #eee;
            cursor: pointer;
            transition: background-color 0.3s;
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .conversation-item:hover {
            background-color: #f9f9f9;
        }
        
        .conversation-item.active {
            background-color: rgba(40, 167, 69, 0.1);
        }
        
        .conversation-avatar {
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
        
        .conversation-content {
            flex: 1;
            min-width: 0;
        }
        
        .conversation-name {
            font-weight: bold;
            margin-bottom: 0.3rem;
            display: flex;
            justify-content: space-between;
        }
        
        .conversation-preview {
            color: #666;
            font-size: 0.9rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .conversation-time {
            font-size: 0.8rem;
            color: #999;
        }
        
        .conversation-badge {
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
        
        /* Messages Content - FIXED */
        .messages-content {
            background: var(--secondary);
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            display: flex;
            flex-direction: column;
            min-height: 0; /* Crucial for flexbox children to respect overflow */
        }
        
        .messages-header {
            padding: 1rem;
            border-bottom: 1px solid #eee;
            display: flex;
            align-items: center;
            gap: 1rem;
            flex-shrink: 0;
        }
        
        .current-conversation-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        
        .messages-list {
            flex: 1;
            overflow-y: auto;
            padding: 1rem;
            display: flex;
            flex-direction: column;
            gap: 1rem;
            min-height: 0; /* Crucial for flexbox children to respect overflow */
        }
        
        .message-item {
            display: flex;
            gap: 0.8rem;
        }
        
        .message-avatar {
            width: 35px;
            height: 35px;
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
            flex-shrink: 0;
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
        
        /* New Conversation Modal */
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
            margin-top: auto;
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
                    <?php echo strtoupper(substr($userName, 0, 1)); ?>
                </div>
                <div class="sidebar-user">
                    <h3><?php echo htmlspecialchars($userName); ?></h3>
                    <p><?php echo ucfirst($userRole); ?></p>
                </div>
            </div>
            
            <div class="sidebar-menu">
    <a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
    <a href="myappointments.php"><i class="fas fa-calendar"></i> My Appointments</a>
    <a href="mypayments.php"><i class="fas fa-credit-card"></i> My Payments</a>
    <a href="progress.php"><i class="fas fa-chart-line"></i> Progress</a>
    <a href="messaging.php" class="active"><i class="fas fa-envelope"></i> Messages <?php if($unreadCount > 0): ?><span class="badge"><?php echo $unreadCount; ?></span><?php endif; ?></a>
    <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
    <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
</div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="page-header">
                <h1>Messages</h1>
                <button class="btn" onclick="openNewConversationModal()">
                    <i class="fas fa-plus"></i> New Conversation
                </button>
            </div>
            
            <div class="messages-container">
                <!-- Conversations Sidebar -->
                <div class="conversations-sidebar">
                    <div class="conversations-header">
                        <h3>Conversations</h3>
                        <span id="conversations-count"><?php echo count($conversations); ?></span>
                    </div>
                    
                    <div class="conversations-list" id="conversations-list">
                        <?php if(empty($conversations)): ?>
                            <div class="no-messages">
                                <i class="fas fa-comment-slash"></i>
                                <p>No conversations yet</p>
                            </div>
                        <?php else: ?>
                            <?php foreach($conversations as $conversation): ?>
                                <div class="conversation-item" data-id="<?php echo $conversation['id']; ?>" 
                                     onclick="loadConversation(<?php echo $conversation['id']; ?>, '<?php echo htmlspecialchars($conversation['first_name'] . ' ' . $conversation['last_name']); ?>')">
                                    <div class="conversation-avatar">
                                        <?php echo strtoupper(substr($conversation['first_name'], 0, 1) . substr($conversation['last_name'], 0, 1)); ?>
                                    </div>
                                    <div class="conversation-content">
                                        <div class="conversation-name">
                                            <?php echo htmlspecialchars($conversation['first_name'] . ' ' . $conversation['last_name']); ?>
                                            <?php if($conversation['unread_count'] > 0): ?>
                                                <span class="conversation-badge"><?php echo $conversation['unread_count']; ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="conversation-preview">
                                            <?php 
                                            if (!empty($conversation['last_message'])) {
                                                echo htmlspecialchars(substr($conversation['last_message'], 0, 30));
                                                if(strlen($conversation['last_message']) > 30) echo '...';
                                            } else {
                                                echo "No messages yet";
                                            }
                                            ?>
                                        </div>
                                        <div class="conversation-time">
                                            <?php 
                                            if (!empty($conversation['last_message_time'])) {
                                                echo date('M j, g:i a', strtotime($conversation['last_message_time']));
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
                    <div id="messages-header" class="messages-header" style="<?php echo empty($conversations) ? 'display:none;' : ''; ?>">
                        <div class="current-conversation-avatar" id="current-avatar"></div>
                        <h3 id="current-conversation-name">Select a conversation</h3>
                    </div>
                    
                    <div id="typing-indicator" class="typing-indicator"></div>
                    
                    <div class="messages-list" id="messages-list">
                        <?php if(empty($conversations)): ?>
                            <div class="no-messages">
                                <i class="fas fa-comments"></i>
                                <h3>No messages yet</h3>
                                <p>Select a conversation or start a new one</p>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div id="new-message-form" class="new-message-form" style="display: none;">
                        <form id="messageForm" onsubmit="return sendMessage();">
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
    
    <!-- New Conversation Modal -->
    <div class="modal" id="newConversationModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>New Conversation</h3>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form id="newConversationForm">
                    <div class="form-group">
                        <label for="recipient">Select Recipient</label>
                        <select id="recipient" name="recipient" required>
                            <option value="">Select a recipient</option>
                            <?php foreach($recipients as $recipient): ?>
                                <option value="<?php echo $recipient['id']; ?>">
                                    <?php echo htmlspecialchars($recipient['first_name'] . ' ' . $recipient['last_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                                        <div class="form-group">
                        <label for="initial-message">Initial Message</label>
                        <textarea id="initial-message" name="initial_message" required placeholder="Type your initial message here..."></textarea>
                    </div>
                    
                    <button type="submit" class="btn">Start Conversation</button>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Footer -->
    <footer>
        <div class="footer-content">
            <div class="footer-section">
                <h4>About Us</h4>
                <p>Asap Driving School is committed to providing quality driving education with experienced instructors and comprehensive training programs.</p>
            </div>
            
            <div class="footer-section">
                <h4>Contact Info</h4>
                <p><i class="fas fa-map-marker-alt"></i> Langata, Nairobi County, Kenya</p>
                <p><i class="fas fa-phone-alt"></i> +254 791 532 156</p>
                <p><i class="fas fa-envelope"></i> info@asapdrivingschool.com</p>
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
                <h4>Follow Us</h4>
                <div class="social-icons">
                    <a href="https://www.facebook.com/kiarie03" target="_blank"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://twitter.com/volatile_3" target="_blank"><i class="fab fa-twitter"></i></a>
                    <a href="https://www.instagram.com/kiarie_03" target="_blank"><i class="fab fa-instagram"></i></a>
                    <a href="https://www.linkedin.com/in/kiarie_03" target="_blank"><i class="fab fa-linkedin-in"></i></a>
                </div>
            </div>
        </div>
        
        <div class="copyright">
            &copy; 2023 Asap Driving School. All rights reserved.
        </div>
    </footer>
    
    <script>
        let currentRecipientId = null;
        let currentRecipientName = null;
        let typingTimer = null;
        let checkMessagesInterval = null;
        
        // Open new conversation modal
        function openNewConversationModal() {
            document.getElementById('newConversationModal').style.display = 'flex';
        }
        
        // Close modal
        function closeModal() {
            document.getElementById('newConversationModal').style.display = 'none';
        }
        
        // Load conversation with a user
        function loadConversation(recipientId, recipientName) {
            currentRecipientId = recipientId;
            currentRecipientName = recipientName;
            
            // Update UI
            document.getElementById('current-conversation-name').textContent = recipientName;
            document.getElementById('current-avatar').textContent = recipientName.split(' ').map(n => n[0]).join('').toUpperCase().substring(0, 2);
            document.getElementById('messages-header').style.display = 'flex';
            document.getElementById('new-message-form').style.display = 'block';
            
            // Highlight active conversation
            document.querySelectorAll('.conversation-item').forEach(item => {
                item.classList.remove('active');
                if (parseInt(item.getAttribute('data-id')) === recipientId) {
                    item.classList.add('active');
                }
            });
            
            // Load messages
            fetchMessages(recipientId);
            
            // Start checking for new messages
            if (checkMessagesInterval) {
                clearInterval(checkMessagesInterval);
            }
            checkMessagesInterval = setInterval(() => {
                checkNewMessages(recipientId);
            }, 5000);
        }
        
        // Fetch messages for a conversation
        function fetchMessages(recipientId) {
            fetch(`?action=get_messages&recipient_id=${recipientId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        console.error(data.error);
                        return;
                    }
                    
                    const messagesList = document.getElementById('messages-list');
                    messagesList.innerHTML = '';
                    
                    if (data.messages.length === 0) {
                        messagesList.innerHTML = `
                            <div class="no-messages">
                                <i class="fas fa-comments"></i>
                                <h3>No messages yet</h3>
                                <p>Start the conversation by sending a message</p>
                            </div>
                        `;
                        return;
                    }
                    
                    data.messages.forEach(message => {
                        const messageElement = createMessageElement(message);
                        messagesList.appendChild(messageElement);
                    });
                    
                    // Scroll to bottom
                    messagesList.scrollTop = messagesList.scrollHeight;
                })
                .catch(error => {
                    console.error('Error fetching messages:', error);
                });
        }
        
        // Create message element
        function createMessageElement(message) {
            const messageItem = document.createElement('div');
            messageItem.className = `message-item message-${message.direction}`;
            
            const avatar = document.createElement('div');
            avatar.className = 'message-avatar';
            avatar.textContent = message.first_name.charAt(0) + message.last_name.charAt(0);
            
            const messageContent = document.createElement('div');
            messageContent.className = 'message-content';
            
            const messageBubble = document.createElement('div');
            messageBubble.className = 'message-bubble';
            
            const messageMeta = document.createElement('div');
            messageMeta.className = 'message-meta';
            messageMeta.innerHTML = `
                <span>${message.first_name} ${message.last_name}</span>
                <span>${formatTime(message.sent_at)}</span>
            `;
            
            const messageText = document.createElement('div');
            messageText.className = 'message-text';
            messageText.textContent = message.message;
            
            const messageStatus = document.createElement('div');
            messageStatus.className = `message-status ${message.is_read ? 'read' : ''}`;
            messageStatus.innerHTML = message.is_read ? 
                '<i class="fas fa-check-double"></i> Read' : 
                '<i class="fas fa-check"></i> Sent';
            
            messageBubble.appendChild(messageMeta);
            messageBubble.appendChild(messageText);
            messageBubble.appendChild(messageStatus);
            messageContent.appendChild(messageBubble);
            
            if (message.direction === 'received') {
                messageItem.appendChild(avatar);
            }
            
            messageItem.appendChild(messageContent);
            
            if (message.direction === 'sent') {
                messageItem.appendChild(avatar);
            }
            
            return messageItem;
        }
        
        // Send a message
        function sendMessage() {
            const messageInput = document.getElementById('message');
            const message = messageInput.value.trim();
            
            if (!message || !currentRecipientId) {
                return false;
            }
            
            const formData = new FormData();
            formData.append('recipient_id', currentRecipientId);
            formData.append('message', message);
            
            fetch('?action=send_message', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.error) {
                    alert('Error sending message: ' + data.error);
                    return;
                }
                
                // Clear input
                messageInput.value = '';
                
                // Reload messages
                fetchMessages(currentRecipientId);
                
                // Update conversations list
                updateConversationsList();
            })
            .catch(error => {
                console.error('Error sending message:', error);
                alert('Error sending message. Please try again.');
            });
            
            return false;
        }
        
        // Check for new messages
        function checkNewMessages(recipientId) {
            if (!recipientId) return;
            
            fetch(`?action=check_new_messages&recipient_id=${recipientId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        console.error(data.error);
                        return;
                    }
                    
                    if (data.new_messages > 0) {
                        fetchMessages(recipientId);
                        updateConversationsList();
                    }
                })
                .catch(error => {
                    console.error('Error checking new messages:', error);
                });
        }
        
        // Update conversations list
        function updateConversationsList() {
            fetch('?action=get_conversations')
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        console.error(data.error);
                        return;
                    }
                    
                    const conversationsList = document.getElementById('conversations-list');
                    const conversationsCount = document.getElementById('conversations-count');
                    
                    conversationsCount.textContent = data.conversations.length;
                    
                    if (data.conversations.length === 0) {
                        conversationsList.innerHTML = `
                            <div class="no-messages">
                                <i class="fas fa-comment-slash"></i>
                                <p>No conversations yet</p>
                            </div>
                        `;
                        return;
                    }
                    
                    conversationsList.innerHTML = '';
                    
                    data.conversations.forEach(conversation => {
                        const conversationItem = document.createElement('div');
                        conversationItem.className = 'conversation-item';
                        if (currentRecipientId === conversation.id) {
                            conversationItem.classList.add('active');
                        }
                        conversationItem.setAttribute('data-id', conversation.id);
                        conversationItem.onclick = () => loadConversation(
                            conversation.id, 
                            `${conversation.first_name} ${conversation.last_name}`
                        );
                        
                        conversationItem.innerHTML = `
                            <div class="conversation-avatar">
                                ${conversation.first_name.charAt(0)}${conversation.last_name.charAt(0)}
                            </div>
                            <div class="conversation-content">
                                <div class="conversation-name">
                                    ${conversation.first_name} ${conversation.last_name}
                                    ${conversation.unread_count > 0 ? 
                                        `<span class="conversation-badge">${conversation.unread_count}</span>` : ''}
                                </div>
                                <div class="conversation-preview">
                                    ${conversation.last_message ? 
                                        (conversation.last_message.length > 30 ? 
                                            conversation.last_message.substring(0, 30) + '...' : 
                                            conversation.last_message) : 
                                        'No messages yet'}
                                </div>
                                <div class="conversation-time">
                                    ${conversation.last_message_time ? 
                                        formatTime(conversation.last_message_time) : ''}
                                </div>
                            </div>
                        `;
                        
                        conversationsList.appendChild(conversationItem);
                    });
                })
                .catch(error => {
                    console.error('Error updating conversations:', error);
                });
        }
        
        // Handle typing indicator
        function handleTyping() {
            // Clear existing timer
            if (typingTimer) {
                clearTimeout(typingTimer);
            }
            
            // Show typing indicator 
            // UI part
            
            // Set a timer to hide the indicator after 1 second of inactivity
            typingTimer = setTimeout(() => {
                document.getElementById('typing-indicator').style.display = 'none';
            }, 1000);
        }
        
        // Format time for display
        function formatTime(dateString) {
            const date = new Date(dateString);
            const now = new Date();
            const diff = now - date;
            const diffMinutes = Math.floor(diff / 60000);
            const diffHours = Math.floor(diff / 3600000);
            const diffDays = Math.floor(diff / 86400000);
            
            if (diffMinutes < 1) {
                return 'Just now';
            } else if (diffMinutes < 60) {
                return `${diffMinutes} min ago`;
            } else if (diffHours < 24) {
                return `${diffHours} hr ago`;
            } else if (diffDays < 7) {
                return `${diffDays} day${diffDays > 1 ? 's' : ''} ago`;
            } else {
                return date.toLocaleDateString();
            }
        }
        
        // Handle new conversation form submission
        document.getElementById('newConversationForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const recipientId = document.getElementById('recipient').value;
            const message = document.getElementById('initial-message').value.trim();
            
            if (!recipientId || !message) {
                alert('Please select a recipient and write a message');
                return;
            }
            
            const formData = new FormData();
            formData.append('recipient_id', recipientId);
            formData.append('message', message);
            
            fetch('?action=send_message', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.error) {
                    alert('Error starting conversation: ' + data.error);
                    return;
                }
                
                // Close modal
                closeModal();
                
                // Reset form
                document.getElementById('newConversationForm').reset();
                
                // Load the new conversation
                const recipientSelect = document.getElementById('recipient');
                const selectedOption = recipientSelect.options[recipientSelect.selectedIndex];
                const recipientName = selectedOption.text;
                
                loadConversation(recipientId, recipientName);
                
                // Update conversations list
                updateConversationsList();
            })
            .catch(error => {
                console.error('Error starting conversation:', error);
                alert('Error starting conversation. Please try again.');
            });
        });
        
        // Close modal if clicked outside
        window.onclick = function(event) {
            const modal = document.getElementById('newConversationModal');
            if (event.target === modal) {
                closeModal();
            }
        };
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // If there are conversations, load the first one
            const firstConversation = document.querySelector('.conversation-item');
            if (firstConversation) {
                const recipientId = firstConversation.getAttribute('data-id');
                const recipientName = firstConversation.querySelector('.conversation-name').textContent.split('\n')[0].trim();
                loadConversation(parseInt(recipientId), recipientName);
            }
        });
    </script>
</body>
</html>