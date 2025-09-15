<?php
session_start();
require_once 'db_connection.php';

if (!isset($_SESSION['user_id'])) {
    header('HTTP/1.1 401 Unauthorized');
    echo json_encode(['hasNewMessages' => false]);
    exit();
}

if (!isset($_GET['instructor_id'])) {
    header('HTTP/1.1 400 Bad Request');
    echo json_encode(['hasNewMessages' => false]);
    exit();
}

$userId = $_SESSION['user_id'];
$instructorId = $_GET['instructor_id'];

try {
    // Get instructor's user_id
    $stmt = $conn->prepare("SELECT user_id FROM instructors WHERE id = ?");
    $stmt->execute([$instructorId]);
    $instructor = $stmt->fetch();
    
    if (!$instructor) {
        header('HTTP/1.1 404 Not Found');
        echo json_encode(['hasNewMessages' => false]);
        exit();
    }
    
    $stmt = $conn->prepare("
        SELECT COUNT(*) as count 
        FROM messages 
        WHERE sender_id = ? AND receiver_id = ? AND is_read = 0
    ");
    $stmt->execute([$instructor['user_id'], $userId]);
    $result = $stmt->fetch();
    
    echo json_encode(['hasNewMessages' => $result['count'] > 0]);
    
} catch(PDOException $e) {
    header('HTTP/1.1 500 Internal Server Error');
    echo json_encode(['hasNewMessages' => false, 'error' => $e->getMessage()]);
}
?>