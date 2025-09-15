<?php
session_start();
require_once 'db_connection.php';

if (!isset($_SESSION['user_id'])) {
    header('HTTP/1.1 401 Unauthorized');
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

if (!isset($_POST['instructor_id']) || !isset($_POST['message'])) {
    header('HTTP/1.1 400 Bad Request');
    echo json_encode(['success' => false, 'error' => 'Instructor and message are required']);
    exit();
}

$userId = $_SESSION['user_id'];
$instructorId = $_POST['instructor_id'];
$messageContent = trim($_POST['message']);

if (empty($messageContent)) {
    header('HTTP/1.1 400 Bad Request');
    echo json_encode(['success' => false, 'error' => 'Message cannot be empty']);
    exit();
}

try {
    // Get instructor's user_id
    $stmt = $conn->prepare("SELECT user_id FROM instructors WHERE id = ?");
    $stmt->execute([$instructorId]);
    $instructor = $stmt->fetch();
    
    if (!$instructor) {
        header('HTTP/1.1 404 Not Found');
        echo json_encode(['success' => false, 'error' => 'Instructor not found']);
        exit();
    }
    
    // Insert message into database
    $stmt = $conn->prepare("
        INSERT INTO messages (sender_id, receiver_id, message, is_instructor_message, sent_at) 
        VALUES (?, ?, ?, 0, NOW())
    ");
    $stmt->execute([$userId, $instructor['user_id'], $messageContent]);
    
    echo json_encode(['success' => true, 'message_id' => $conn->lastInsertId()]);
    
} catch(PDOException $e) {
    header('HTTP/1.1 500 Internal Server Error');
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}
?>