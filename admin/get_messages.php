<?php
session_start();
require_once 'db_connection.php';

if (!isset($_SESSION['user_id'])) {
    header('HTTP/1.1 401 Unauthorized');
    exit();
}

if (!isset($_GET['instructor_id'])) {
    header('HTTP/1.1 400 Bad Request');
    echo json_encode(['error' => 'Instructor ID is required']);
    exit();
}

$userId = $_SESSION['user_id'];
$instructorId = $_GET['instructor_id'];

try {
    // Get instructor details
    $stmt = $conn->prepare("
        SELECT u.id, u.first_name, u.last_name 
        FROM instructors i
        JOIN users u ON i.user_id = u.id
        WHERE i.id = ?
    ");
    $stmt->execute([$instructorId]);
    $instructor = $stmt->fetch();
    
    if (!$instructor) {
        header('HTTP/1.1 404 Not Found');
        echo json_encode(['error' => 'Instructor not found']);
        exit();
    }
    
    // Get messages and mark unread messages as read
    $stmt = $conn->prepare("
        SELECT m.*, 
               u.first_name AS sender_first_name, 
               u.last_name AS sender_last_name,
               CASE WHEN m.sender_id = ? THEN 'sent' ELSE 'received' END AS message_direction
        FROM messages m
        JOIN users u ON m.sender_id = u.id
        WHERE (m.sender_id = ? AND m.receiver_id = ?)
           OR (m.sender_id = ? AND m.receiver_id = ?)
        ORDER BY m.sent_at ASC
    ");
    $stmt->execute([$userId, $userId, $instructor['id'], $instructor['id'], $userId]);
    $messages = $stmt->fetchAll();
    
    // Mark received messages as read
    $stmt = $conn->prepare("
        UPDATE messages 
        SET is_read = 1 
        WHERE sender_id = ? AND receiver_id = ? AND is_read = 0
    ");
    $stmt->execute([$instructor['id'], $userId]);
    
    // Prepare HTML response
    $html = '<div class="messages-header">';
    $html .= '<h3>Conversation with ' . htmlspecialchars($instructor['first_name'] . ' ' . $instructor['last_name']) . '</h3>';
    $html .= '</div>';
    $html .= '<div class="messages-list">';
    
    if (empty($messages)) {
        $html .= '<div class="no-messages">';
        $html .= '<i class="fas fa-comment-slash"></i>';
        $html .= '<p>No messages yet</p>';
        $html .= '</div>';
    } else {
        foreach ($messages as $message) {
            $messageClass = $message['message_direction'] === 'sent' ? 'message-sent' : 'message-received';
            $html .= '<div class="message-item ' . $messageClass . '">';
            $html .= '<div class="message-meta">';
            $html .= '<span>' . htmlspecialchars($message['sender_first_name'] . ' ' . $message['sender_last_name']) . '</span>';
            $html .= '<span>' . date('M j, g:i a', strtotime($message['sent_at'])) . '</span>';
            $html .= '</div>';
            $html .= '<div class="message-content">' . nl2br(htmlspecialchars($message['message'])) . '</div>';
            $html .= '</div>';
        }
    }
    
    $html .= '</div>';
    
    echo $html;
    
} catch(PDOException $e) {
    header('HTTP/1.1 500 Internal Server Error');
    echo '<div class="alert alert-error">Error loading messages: ' . htmlspecialchars($e->getMessage()) . '</div>';
}
?>