<?php
session_start();
require_once 'db_connection.php';

// Verify instructor is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'instructor') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

if (!isset($_GET['id'])) {
    echo json_encode(['success' => false, 'message' => 'Student ID not provided']);
    exit();
}

$studentId = $_GET['id'];
$instructorId = $_SESSION['instructor_id'];

try {
    // Verify this student is assigned to the instructor
    $verifyStmt = $conn->prepare("
        SELECT COUNT(*) as count 
        FROM appointments 
        WHERE user_id = ? AND instructor_id = ?
    ");
    $verifyStmt->execute([$studentId, $instructorId]);
    $verification = $verifyStmt->fetch();
    
    if ($verification['count'] == 0) {
        echo json_encode(['success' => false, 'message' => 'Student not assigned to you']);
        exit();
    }
    
    // Get student basic information
    $studentStmt = $conn->prepare("
        SELECT id, first_name, last_name, email, phone, dob, is_active, created_at
        FROM users 
        WHERE id = ?
    ");
    $studentStmt->execute([$studentId]);
    $student = $studentStmt->fetch();
    
    // Get student statistics
    $statsStmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_lessons,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_lessons,
            AVG(progress) as progress_percentage,
            MAX(appointment_date) as last_lesson_date
        FROM appointments 
        WHERE user_id = ? AND instructor_id = ?
    ");
    $statsStmt->execute([$studentId, $instructorId]);
    $stats = $statsStmt->fetch();
    
    // Get current course
    $courseStmt = $conn->prepare("
        SELECT c.name, c.duration_months, a.appointment_date as start_date, a.status
        FROM appointments a
        JOIN courses c ON a.course_id = c.id
        WHERE a.user_id = ? AND a.instructor_id = ? 
        AND a.status IN ('pending', 'confirmed')
        ORDER BY a.appointment_date DESC
        LIMIT 1
    ");
    $courseStmt->execute([$studentId, $instructorId]);
    $current_course = $courseStmt->fetch();
    
    // Get vehicle preference (from most used vehicle in lessons)
    $vehicleStmt = $conn->prepare("
        SELECT v.vehicle_type, COUNT(*) as count
        FROM appointments a
        LEFT JOIN vehicles v ON a.vehicle_id = v.id
        WHERE a.user_id = ? AND a.instructor_id = ? AND v.vehicle_type IS NOT NULL
        GROUP BY v.vehicle_type
        ORDER BY count DESC
        LIMIT 1
    ");
    $vehicleStmt->execute([$studentId, $instructorId]);
    $vehicle_preference = $vehicleStmt->fetch();
    
    // Get recent lessons
    $lessonsStmt = $conn->prepare("
        SELECT appointment_date, lesson_type, progress, status
        FROM appointments
        WHERE user_id = ? AND instructor_id = ?
        ORDER BY appointment_date DESC
        LIMIT 5
    ");
    $lessonsStmt->execute([$studentId, $instructorId]);
    $recent_lessons = $lessonsStmt->fetchAll();
    
    echo json_encode([
        'success' => true,
        'student' => $student,
        'stats' => $stats,
        'current_course' => $current_course,
        'vehicle_preference' => $vehicle_preference ? $vehicle_preference['vehicle_type'] : null,
        'recent_lessons' => $recent_lessons
    ]);
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>