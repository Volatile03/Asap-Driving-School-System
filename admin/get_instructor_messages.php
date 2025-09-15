<?php
session_start();
require_once 'db_connection.php';

if (!isset($_SESSION['user_id'])) {
    header('HTTP/1.1 401 Unauthorized');
    exit();
}

if (!isset($_GET['student_id'])) {
    header('HTTP/1.1 400 Bad Request');
    echo json_encode(['error' => 'Student ID is required']);
    exit();
}

$instructorId = $_SESSION['user_id'];
$studentId = $_GET['student_id'];

try {
    // Get student details first
    $stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();
    
    if (!$student) {
        header('HTTP/1.1 404 Not Found');
        echo json_encode(['error' => 'Student not found']);
        exit();
    }
    
    // Get messages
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
    $stmt->execute([$instructorId, $instructorId, $studentId, $studentId, $instructorId]);
    $messages = $stmt->fetchAll();
    
    // Prepare HTML response
    $html = '<div class="messages-header">';
    $html .= '<h3>Conversation with ' . htmlspecialchars($student['first_name'] . ' ' . htmlspecialchars($student['last_name'])) . '</h3>';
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
            $html .= '<span>' . htmlspecialchars($message['sender_first_name'] . ' ' . htmlspecialchars($message['sender_last_name'])) . '</span>';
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