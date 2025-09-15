<?php
session_start();
require_once 'db_connection.php';
require_once 'auth.php';
verifyInstructor();

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_progress'])) {
    $appointment_id = $_POST['appointment_id'];
    $lesson_type = $_POST['lesson_type'];
    $lesson_title = $_POST['lesson_title'];
    $lesson_content = $_POST['lesson_content'];
    $skills_covered = $_POST['skills_covered'];
    $homework_assigned = $_POST['homework_assigned'];
    $next_lesson_focus = $_POST['next_lesson_focus'];
    $progress = $_POST['progress'];
    
    try {
        // Verify the instructor is assigned to this appointment
        $verifyStmt = $conn->prepare("SELECT id FROM appointments WHERE id = ? AND instructor_id = ?");
        $verifyStmt->execute([$appointment_id, $_SESSION['instructor_id']]);
        
        if ($verifyStmt->fetch()) {
            $stmt = $conn->prepare("
    UPDATE appointments 
    SET lesson_type = ?, lesson_title = ?, lesson_content = ?, 
        skills_covered = ?, homework_assigned = ?, next_lesson_focus = ?,
        progress = ?, status = 'completed', updated_at = NOW()
    WHERE id = ?
");
            $stmt->execute([
                $lesson_type, $lesson_title, $lesson_content, 
                $skills_covered, $homework_assigned, $next_lesson_focus,
                $progress, $appointment_id
            ]);
            
            $_SESSION['success'] = "Progress updated successfully!";
        } else {
            $_SESSION['error'] = "You are not assigned to this lesson or it doesn't exist.";
        }
    } catch(PDOException $e) {
        $_SESSION['error'] = "Error updating progress: " . $e->getMessage();
    }
    
    // Redirect back to instructor dashboard
    header("Location: instructor.php");
    exit();
} else {
    header("Location: instructor.php");
    exit();
}
?>