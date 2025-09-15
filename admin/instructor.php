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
$isInstructor = false;
$instructorData = [];
try {
    $stmt = $conn->prepare("SELECT i.*, u.first_name, u.last_name, u.email, u.phone, 
                                  v.make as vehicle_make, v.model as vehicle_model, 
                                  v.license_plate, v.vehicle_type, v.id as vehicle_id
                          FROM instructors i 
                          JOIN users u ON i.user_id = u.id 
                          LEFT JOIN vehicles v ON i.vehicle_id = v.id
                          WHERE i.user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $instructorData = $stmt->fetch();
    
    if($instructorData) {
        $isInstructor = true;
        $_SESSION['instructor_id'] = $instructorData['id'];
        $_SESSION['instructor_name'] = $instructorData['first_name'] . ' ' . $instructorData['last_name'];
    } else {
        header("Location: dashboard.php");
        exit();
    }
} catch(PDOException $e) {
    die("Error checking instructor status: " . $e->getMessage());
}

// Handle lesson update
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_lesson'])) {
    error_log("Lesson update form submitted");
    error_log("POST data: " . print_r($_POST, true));
    
    $appointment_id = $_POST['appointment_id'];
    $lesson_type = $_POST['lesson_type'];
    $lesson_content = $_POST['lesson_content'];
    $progress = $_POST['progress'];
    $vehicle_used = $_POST['vehicle_used'];
    $lesson_title = $_POST['lesson_title'];
    $skills_covered = $_POST['skills_covered'];
    $homework_assigned = $_POST['homework_assigned'];
    $next_lesson_focus = $_POST['next_lesson_focus'];
    $lesson_number = $_POST['lesson_number'];
    
    try {
        // Verify the instructor is assigned to this appointment
        $verifyStmt = $conn->prepare("SELECT a.*, u.id as user_id FROM appointments a WHERE a.id = ? AND a.instructor_id = ?");
        $verifyStmt->execute([$appointment_id, $_SESSION['instructor_id']]);
        $appointment = $verifyStmt->fetch();
        
        if ($appointment) {
            // Start transaction
            $conn->beginTransaction();
            
            // Update appointment
            $stmt = $conn->prepare("
                UPDATE appointments 
                SET lesson_type = ?, lesson_content = ?, progress = ?, vehicle_id = ?,
                    lesson_title = ?, skills_covered = ?, homework_assigned = ?, next_lesson_focus = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([
                $lesson_type, $lesson_content, $progress, $vehicle_used,
                $lesson_title, $skills_covered, $homework_assigned, $next_lesson_focus,
                $appointment_id
            ]);
            
            // Insert or update progress update record
            $checkStmt = $conn->prepare("SELECT id FROM progress_updates WHERE appointment_id = ?");
            $checkStmt->execute([$appointment_id]);
            $existingRecord = $checkStmt->fetch();

            if ($existingRecord) {
                // Update existing record
                $progressStmt = $conn->prepare("
                    UPDATE progress_updates 
                    SET lesson_title = ?, skills_covered = ?, progress_percentage = ?, 
                        notes = ?, homework_assigned = ?, next_lesson_focus = ?, updated_at = NOW()
                    WHERE id = ?
                ");
                $progressStmt->execute([
                    $lesson_title,
                    $skills_covered,
                    $progress,
                    $lesson_content,
                    $homework_assigned,
                    $next_lesson_focus,
                    $existingRecord['id']
                ]);
            } else {
                // Insert new progress update record
                $progressStmt = $conn->prepare("
                    INSERT INTO progress_updates 
                    (appointment_id, instructor_id, student_id, lesson_title, skills_covered, 
                     progress_percentage, notes, homework_assigned, next_lesson_focus)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $progressStmt->execute([
                    $appointment_id,
                    $_SESSION['instructor_id'],
                    $appointment['user_id'],
                    $lesson_title,
                    $skills_covered,
                    $progress,
                    $lesson_content,
                    $homework_assigned,
                    $next_lesson_focus
                ]);
            }
            
            $conn->commit();
            $success = "Lesson updated and progress recorded successfully!";
        } else {
            $error = "You are not assigned to this lesson or it doesn't exist.";
        }
    } catch(PDOException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $error = "Error updating lesson: " . $e->getMessage();
        error_log("Lesson update error: " . $e->getMessage());
    }
    
    // Refresh the page to show updated data
    header("Location: instructor.php");
    exit();
}
// Handle availability update
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_availability'])) {
    $availability_data = $_POST['availability'];
    $instructor_id = $_SESSION['instructor_id'];
    
    try {
        // Delete existing availability for this instructor
        $deleteStmt = $conn->prepare("DELETE FROM instructor_availability WHERE instructor_id = ?");
        $deleteStmt->execute([$instructor_id]);
        
        // Insert new availability
        $insertStmt = $conn->prepare("
            INSERT INTO instructor_availability (instructor_id, day_of_week, start_time, end_time, is_available)
            VALUES (?, ?, ?, ?, ?)
        ");
        
        foreach($availability_data as $day => $slots) {
            foreach($slots as $slot) {
                // Check if the checkbox was checked (value = 1) or not
                $is_available = isset($slot['available']) ? 1 : 0;
                $insertStmt->execute([
                    $instructor_id,
                    $day,
                    $slot['start_time'],
                    $slot['end_time'],
                    $is_available
                ]);
            }
        }
        
        $success = "Availability updated successfully!";
    } catch(PDOException $e) {
        $error = "Error updating availability: " . $e->getMessage();
    }
}
// Get instructor's upcoming lessons
$upcomingLessons = [];
try {
    $stmt = $conn->prepare("
        SELECT a.*, u.first_name, u.last_name, c.name as course_name, v.make as vehicle_make, v.model as vehicle_model
        FROM appointments a
        JOIN users u ON a.user_id = u.id
        JOIN courses c ON a.course_id = c.id
        LEFT JOIN vehicles v ON a.vehicle_id = v.id
        WHERE a.instructor_id = ? 
        AND a.appointment_date >= CURDATE()
        AND a.status IN ('pending', 'confirmed')
        ORDER BY a.appointment_date, a.appointment_time
    ");
    $stmt->execute([$_SESSION['instructor_id']]);
    $upcomingLessons = $stmt->fetchAll();
} catch(PDOException $e) {
    $upcomingError = "Error fetching upcoming lessons: " . $e->getMessage();
}

// Get instructor's completed lessons with progress updates
$completedLessons = [];
try {
    $stmt = $conn->prepare("
        SELECT a.*, u.first_name, u.last_name, c.name as course_name, 
               v.make as vehicle_make, v.model as vehicle_model,
               pu.lesson_title, pu.skills_covered, pu.progress_percentage,
               pu.homework_assigned, pu.next_lesson_focus, pu.notes as progress_notes
        FROM appointments a
        JOIN users u ON a.user_id = u.id
        JOIN courses c ON a.course_id = c.id
        LEFT JOIN vehicles v ON a.vehicle_id = v.id
        LEFT JOIN progress_updates pu ON a.id = pu.appointment_id
        WHERE a.instructor_id = ? 
        AND a.status = 'completed'
        ORDER BY a.appointment_date DESC, a.appointment_time DESC
        LIMIT 10
    ");
    $stmt->execute([$_SESSION['instructor_id']]);
    $completedLessons = $stmt->fetchAll();
} catch(PDOException $e) {
    $completedError = "Error fetching completed lessons: " . $e->getMessage();
}

// Get all lessons for progress tracking
$progressLessons = [];
try {
    $stmt = $conn->prepare("
        SELECT a.*, u.first_name, u.last_name, c.name as course_name, v.make as vehicle_make, v.model as vehicle_model
        FROM appointments a
        JOIN users u ON a.user_id = u.id
        JOIN courses c ON a.course_id = c.id
        LEFT JOIN vehicles v ON a.vehicle_id = v.id
        WHERE a.instructor_id = ? 
        ORDER BY a.appointment_date DESC
    ");
    $stmt->execute([$_SESSION['instructor_id']]);
    $progressLessons = $stmt->fetchAll();
} catch(PDOException $e) {
    $progressError = "Error fetching lessons: " . $e->getMessage();
}

// Get instructor's assigned vehicle
$assignedVehicle = null;
if ($instructorData['vehicle_id']) {
    try {
        $stmt = $conn->prepare("SELECT * FROM vehicles WHERE id = ?");
        $stmt->execute([$instructorData['vehicle_id']]);
        $assignedVehicle = $stmt->fetch();
    } catch(PDOException $e) {
        $vehicleError = "Error fetching vehicle details: " . $e->getMessage();
    }
}

// Get instructor availability
$instructorAvailability = [];
try {
    $stmt = $conn->prepare("
        SELECT day_of_week, start_time, end_time, is_available 
        FROM instructor_availability 
        WHERE instructor_id = ?
        ORDER BY day_of_week, start_time
    ");
    $stmt->execute([$_SESSION['instructor_id']]);
    $availabilityData = $stmt->fetchAll();
    
    // Organize availability by day
    foreach($availabilityData as $slot) {
        $instructorAvailability[$slot['day_of_week']][] = $slot;
    }
} catch(PDOException $e) {
    $availabilityError = "Error fetching availability: " . $e->getMessage();
}

// Get unread message count for the instructor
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
    <title>Instructor Dashboard | Asap Driving School</title>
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
            position: relative;
            z-index: 1000;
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
            position: relative;
            z-index: 1000;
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
            position: relative;
            z-index: 10;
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
            position: relative;
            z-index: 10;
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
        
        /* Dashboard Cards */
        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .card {
            background: var(--secondary);
            border-radius: 8px;
            padding: 1.5rem;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .card-header h3 {
            color: var(--dark);
        }
        
        .card-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: rgba(40, 167, 69, 0.1);
            color: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }
        
        .card-value {
            font-size: 2rem;
            font-weight: bold;
            color: var(--dark);
            margin-bottom: 0.5rem;
        }
        
        .card-text {
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Vehicle Info Card */
        .vehicle-card {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-left: 4px solid var(--primary);
        }
        
        .vehicle-info {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-top: 1rem;
        }
        
        .vehicle-icon {
            width: 50px;
            height: 50px;
            border-radius: 8px;
            background-color: var(--primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        
        .vehicle-details h4 {
            margin-bottom: 0.2rem;
            color: var(--dark);
        }
        
        .vehicle-details p {
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Tables */
        .table-container {
            background: var(--secondary);
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            overflow: hidden;
            margin-bottom: 2rem;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        
        th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: var(--dark);
        }
        
        tr:hover {
            background-color: #f8f9fa;
        }
        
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
        
        .lesson-type {
            display: inline-block;
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .lesson-theory {
            background-color: #e2f0fd;
            color: #0c5460;
        }
        
        .lesson-practical {
            background-color: #d4edda;
            color: #155724;
        }
        
        .vehicle-badge {
            display: inline-block;
            padding: 0.3rem 0.6rem;
            border-radius: 4px;
            font-size: 0.8rem;
            background-color: #e9ecef;
            color: #495057;
            margin-top: 0.3rem;
        }
        
        /* Forms */
        .form-container {
            background: var(--secondary);
            padding: 2rem;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }
        
        .form-title {
            margin-bottom: 1.5rem;
            color: var(--dark);
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #eee;
        }
        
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
            min-height: 100px;
            resize: vertical;
        }
        
        .btn {
            display: inline-block;
            background-color: var(--primary);
            color: var(--secondary);
            padding: 0.8rem 2rem;
            border: none;
            border-radius: 4px;
            text-decoration: none;
            font-weight: bold;
            transition: all 0.3s;
            cursor: pointer;
            font-size: 1rem;
        }
        
        .btn:hover {
            background-color: #218838;
            transform: translateY(-3px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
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
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
        }
        
        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.7);
            z-index: 10000;
            justify-content: center;
            align-items: center;
            overflow: auto;
            padding: 20px;
        }
        
        .modal-content {
            background: white;
            width: 90%;
            max-width: 600px;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0,0,0,0.3);
            max-height: 90vh;
            display: flex;
            flex-direction: column;
        }
        
        .modal-header {
            padding: 1rem 1.5rem;
            background-color: var(--dark);
            color: var(--secondary);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 10;
        }
        
        .modal-header h3 {
            margin: 0;
            font-size: 1.5rem;
            color: white;
        }
        
        .close-modal {
            background: none;
            border: none;
            color: var(--secondary);
            font-size: 1.8rem;
            cursor: pointer;
            padding: 0;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .modal-body {
            padding: 1.5rem;
            overflow-y: auto;
            flex: 1;
        }
        
        .modal-footer {
            padding: 1rem 1.5rem;
            background-color: #f8f9fa;
            display: flex;
            justify-content: flex-end;
            gap: 1rem;
            border-top: 1px solid #eee;
            position: sticky;
            bottom: 0;
        }
        
        /* Progress Bar */
        .progress-container {
            margin: 1rem 0;
        }
        
        .progress-bar {
            height: 10px;
            background-color: #e9ecef;
            border-radius: 5px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background-color: var(--primary);
            transition: width 0.5s ease;
        }
        
        /* Progress Tracking Styles */
        .progress-slider {
            width: 100%;
            margin: 1rem 0;
        }
        
        .progress-value {
            text-align: center;
            font-weight: bold;
            font-size: 1.2rem;
            color: var(--primary);
            margin-top: 0.5rem;
        }
        
        /* Availability Calendar */
        .availability-calendar {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .day-column {
            background: white;
            border-radius: 8px;
            padding: 1rem;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .day-header {
            text-align: center;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #eee;
        }
        
        .time-slot {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.5rem;
            margin-bottom: 0.5rem;
            border-radius: 4px;
            background-color: #f8f9fa;
        }
        
        .time-slot.available {
            background-color: #d4edda;
        }
        
        .time-slot.unavailable {
            background-color: #f8d7da;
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
            z-index: 10;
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
            
            .availability-calendar {
                grid-template-columns: repeat(2, 1fr);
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
            
            .dashboard-cards {
                grid-template-columns: 1fr;
            }
            
            table {
                display: block;
                overflow-x: auto;
            }
            
            .modal-content {
                width: 95%;
                margin: 10px;
            }
            
            .modal-footer {
                flex-direction: column;
            }
            
            .modal-footer .btn {
                width: 100%;
                margin-bottom: 10px;
            }
            
            .vehicle-info {
                flex-direction: column;
                text-align: center;
            }
            
            .availability-calendar {
                grid-template-columns: 1fr;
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
                    <?php 
                        echo strtoupper(substr($instructorData['first_name'], 0, 1));
                    ?>
                </div>
                <div class="sidebar-user">
                    <h3><?php echo htmlspecialchars($instructorData['first_name'] . ' ' . $instructorData['last_name']); ?></h3>
                    <p>Instructor</p>
                </div>
            </div>
            
            <div class="sidebar-menu">
                <a href="instructor.php" class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="instructor_students.php"><i class="fas fa-users"></i> My Students</a>
                <a href="progress_update.php"><i class="fas fa-chart-line"></i> Update Progress</a>
                <a href="instructor_schedule.php"><i class="fas fa-calendar-alt"></i> Schedule</a>
                <a href="instructor_messages.php"><i class="fas fa-envelope"></i> Messages <?php if($unreadCount > 0): ?><span class="badge"><?php echo $unreadCount; ?></span><?php endif; ?></a>
                <a href="instructor_profile.php"><i class="fas fa-user"></i> Profile</a>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="page-header">
                <h1>Instructor Dashboard</h1>
                <div>
                    <span>Welcome, <?php echo htmlspecialchars($instructorData['first_name']); ?></span>
                </div>
            </div>
            
            <?php if(isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if(isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <!-- Dashboard Cards -->
            <div class="dashboard-cards">
                <div class="card">
                    <div class="card-header">
                        <h3>Upcoming Lessons</h3>
                        <div class="card-icon">
                            <i class="fas fa-calendar"></i>
                        </div>
                    </div>
                    <div class="card-value">
                        <?php echo count($upcomingLessons); ?>
                    </div>
                    <div class="card-text">Lessons scheduled</div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h3>Completed Lessons</h3>
                        <div class="card-icon">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                    <div class="card-value">
                        <?php echo count($completedLessons); ?>
                    </div>
                    <div class="card-text">Lessons completed</div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h3>Students</h3>
                        <div class="card-icon">
                            <i class="fas fa-users"></i>
                        </div>
                    </div>
                    <div class="card-value">
                        <?php 
                            $uniqueStudents = [];
                            foreach (array_merge($upcomingLessons, $completedLessons) as $lesson) {
                                $uniqueStudents[$lesson['user_id']] = true;
                            }
                            echo count($uniqueStudents);
                        ?>
                    </div>
                    <div class="card-text">Active students</div>
                </div>
                
                <!-- Vehicle Assignment Card -->
                <div class="card vehicle-card">
                    <div class="card-header">
                        <h3>Assigned Vehicle</h3>
                        <div class="card-icon">
                            <i class="fas fa-car"></i>
                        </div>
                    </div>
                    <?php if($assignedVehicle): ?>
                        <div class="vehicle-info">
                            <div class="vehicle-icon">
                                <i class="fas fa-car"></i>
                            </div>
                            <div class="vehicle-details">
                                <h4><?php echo htmlspecialchars($assignedVehicle['make'] . ' ' . $assignedVehicle['model']); ?></h4>
                                <p>License: <?php echo htmlspecialchars($assignedVehicle['license_plate']); ?></p>
                                <p>Transmission: <?php echo ucfirst($assignedVehicle['vehicle_type']); ?></p>
                                <p>Status: <span class="status status-<?php echo $assignedVehicle['status']; ?>"><?php echo ucfirst($assignedVehicle['status']); ?></span></p>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="card-text">No vehicle assigned yet</div>
                    <?php endif; ?>
                </div>
            </div>

                        <!-- Availability Section -->
<section id="availability">
    <h2>My Weekly Availability</h2>
    <div class="form-container">
        <form method="POST" action="">
            <input type="hidden" name="update_availability" value="1">
            
            <div class="availability-calendar">
                <?php
                $days = [
                    'Monday', 'Tuesday', 'Wednesday', 'Thursday', 
                    'Friday', 'Saturday', 'Sunday'
                ];
                $time_slots = [
                    ['08:00:00', '10:00:00'],
                    ['10:00:00', '12:00:00'],
                    ['12:00:00', '14:00:00'],
                    ['14:00:00', '16:00:00'],
                    ['16:00:00', '18:00:00']
                ];
                
                foreach($days as $day): 
                ?>
                    <div class="day-column">
                        <div class="day-header">
                            <h4><?php echo $day; ?></h4>
                        </div>
                        
                        <?php foreach($time_slots as $slot_index => $slot): 
                            $is_available = false;
                            if(isset($instructorAvailability[$day])) {
                                foreach($instructorAvailability[$day] as $avail_slot) {
                                    if($avail_slot['start_time'] == $slot[0] && 
                                       $avail_slot['end_time'] == $slot[1] &&
                                       $avail_slot['is_available'] == 1) {
                                        $is_available = true;
                                        break;
                                    }
                                }
                            }
                        ?>
                            <div class="time-slot <?php echo $is_available ? 'available' : 'unavailable'; ?>">
                                <span><?php echo substr($slot[0], 0, 5) . ' - ' . substr($slot[1], 0, 5); ?></span>
                                <label class="switch">
                                    <input type="checkbox" 
                                           name="availability[<?php echo $day; ?>][<?php echo $slot_index; ?>][available]" 
                                           value="1" <?php echo $is_available ? 'checked' : ''; ?>>
                                    <input type="hidden" 
                                           name="availability[<?php echo $day; ?>][<?php echo $slot_index; ?>][start_time]" 
                                           value="<?php echo $slot[0]; ?>">
                                    <input type="hidden" 
                                           name="availability[<?php echo $day; ?>][<?php echo $slot_index; ?>][end_time]" 
                                           value="<?php echo $slot[1]; ?>">
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <button type="submit" class="btn">Update Availability</button>
        </form>
    </div>
</section>

            <!-- Upcoming Lessons Section -->
            <section id="upcoming-lessons">
                <h2>Upcoming Lessons</h2>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Date & Time</th>
                                <th>Student</th>
                                <th>Course</th>
                                <th>Lesson Type</th>
                                <th>Vehicle</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(count($upcomingLessons) > 0): ?>
                                <?php foreach($upcomingLessons as $lesson): ?>
                                    <tr>
                                        <td>
                                            <?php echo date('M j, Y', strtotime($lesson['appointment_date'])); ?><br>
                                            <?php echo date('g:i A', strtotime($lesson['appointment_time'])); ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($lesson['first_name'] . ' ' . $lesson['last_name']); ?></td>
                                        <td><?php echo htmlspecialchars($lesson['course_name']); ?></td>
                                        <td>
                                            <span class="lesson-type lesson-<?php echo strtolower($lesson['lesson_type'] ?? 'practical'); ?>">
                                                <?php echo ucfirst($lesson['lesson_type'] ?? 'Practical'); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if($lesson['vehicle_make']): ?>
                                                <?php echo htmlspecialchars($lesson['vehicle_make'] . ' ' . $lesson['vehicle_model']); ?>
                                            <?php else: ?>
                                                Not assigned
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="status status-<?php echo $lesson['status']; ?>">
                                                <?php echo ucfirst($lesson['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-outline update-lesson-btn" 
                                                    data-id="<?php echo $lesson['id']; ?>"
                                                    data-type="<?php echo $lesson['lesson_type'] ?? 'practical'; ?>"
                                                    data-content="<?php echo htmlspecialchars($lesson['lesson_content'] ?? ''); ?>"
                                                    data-progress="<?php echo $lesson['progress'] ?? 0; ?>"
                                                    data-vehicle="<?php echo isset($lesson['vehicle_used']) ? htmlspecialchars($lesson['vehicle_used']) : ''; ?>"
                                                    data-title="<?php echo htmlspecialchars($lesson['lesson_title'] ?? ''); ?>"
                                                    data-skills="<?php echo htmlspecialchars($lesson['skills_covered'] ?? ''); ?>"
                                                    data-homework="<?php echo htmlspecialchars($lesson['homework_assigned'] ?? ''); ?>"
                                                    data-next="<?php echo htmlspecialchars($lesson['next_lesson_focus'] ?? ''); ?>">
                                                Update Lesson
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" style="text-align: center;">No upcoming lessons scheduled</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Completed Lessons Section -->
<section id="completed-lessons">
    <h2>Recent Completed Lessons</h2>
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Date & Time</th>
                    <th>Student</th>
                    <th>Course</th>
                    <th>Lesson Title</th>
                    <th>Progress</th>
                    <th>Skills Covered</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if(count($completedLessons) > 0): ?>
                    <?php foreach($completedLessons as $lesson): ?>
                        <tr>
                            <td>
                                <?php echo date('M j, Y', strtotime($lesson['appointment_date'])); ?><br>
                                <?php echo date('g:i A', strtotime($lesson['appointment_time'])); ?>
                            </td>
                            <td><?php echo htmlspecialchars($lesson['first_name'] . ' ' . $lesson['last_name']); ?></td>
                            <td><?php echo htmlspecialchars($lesson['course_name']); ?></td>
                            <td><?php echo htmlspecialchars($lesson['lesson_title'] ?? 'No title'); ?></td>
                            <td>
                                <div class="progress-container">
                                    <div class="progress-bar">
                                        <div class="progress-fill" style="width: <?php echo $lesson['progress_percentage'] ?? $lesson['progress'] ?? 0; ?>%;"></div>
                                    </div>
                                    <div class="progress-value"><?php echo $lesson['progress_percentage'] ?? $lesson['progress'] ?? 0; ?>%</div>
                                </div>
                            </td>
                            <td><?php echo nl2br(htmlspecialchars(substr($lesson['skills_covered'] ?? '', 0, 50) . '...')); ?></td>
                            <td>
                                <button class="btn btn-sm btn-outline view-lesson-btn" 
                                        data-id="<?php echo $lesson['id']; ?>"
                                        data-type="<?php echo $lesson['lesson_type'] ?? 'practical'; ?>"
                                        data-content="<?php echo htmlspecialchars($lesson['progress_notes'] ?? $lesson['lesson_content'] ?? ''); ?>"
                                        data-progress="<?php echo $lesson['progress_percentage'] ?? $lesson['progress'] ?? 0; ?>"
                                        data-vehicle="<?php echo isset($lesson['vehicle_make']) ? htmlspecialchars($lesson['vehicle_make'] . ' ' . $lesson['vehicle_model']) : ''; ?>"
                                        data-title="<?php echo htmlspecialchars($lesson['lesson_title'] ?? ''); ?>"
                                        data-skills="<?php echo htmlspecialchars($lesson['skills_covered'] ?? ''); ?>"
                                        data-homework="<?php echo htmlspecialchars($lesson['homework_assigned'] ?? ''); ?>"
                                        data-next="<?php echo htmlspecialchars($lesson['next_lesson_focus'] ?? ''); ?>"
                                        data-notes="<?php echo htmlspecialchars($lesson['progress_notes'] ?? ''); ?>">
                                    View Details
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" style="text-align: center;">No completed lessons yet</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
        </div>
    </div>

    <!-- Update Lesson Modal -->
    <div class="modal" id="updateLessonModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Update Lesson Details</h3>
                <button class="close-modal">&times;</button>
            </div>
            <div class="modal-body">
                <form id="updateLessonForm" method="POST">
                    <input type="hidden" name="appointment_id" id="appointment_id">
                    <input type="hidden" name="update_lesson" value="1">
                    
                    <div class="form-group">
    <label for="lesson_title">Lesson Title *</label>
    <input type="text" id="lesson_title" name="lesson_title" required>
</div>

<div class="form-group">
    <label for="lesson_number">Lesson Number (1-30) *</label>
    <input type="number" id="lesson_number" name="lesson_number" min="1" max="30" required>
</div>
                    
                    <div class="form-group">
                        <label for="lesson_type">Lesson Type</label>
                        <select id="lesson_type" name="lesson_type" required>
                            <option value="theory">Theory</option>
                            <option value="practical">Practical</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="lesson_content">Lesson Content & Notes</label>
                        <textarea id="lesson_content" name="lesson_content" required></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="skills_covered">Skills Covered</label>
                        <textarea id="skills_covered" name="skills_covered" required></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="progress">Student Progress (%)</label>
                        <input type="range" id="progress" name="progress" min="0" max="100" step="5" value="0">
                        <div class="progress-value" id="progressValue">0%</div>
                    </div>
                    
                    <div class="form-group">
                        <label for="vehicle_used">Vehicle Used</label>
                        <input type="text" id="vehicle_used" name="vehicle_used" value="<?php echo $assignedVehicle ? htmlspecialchars($assignedVehicle['make'] . ' ' . $assignedVehicle['model']) : ''; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="homework_assigned">Homework Assigned</label>
                        <textarea id="homework_assigned" name="homework_assigned"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="next_lesson_focus">Next Lesson Focus</label>
                        <textarea id="next_lesson_focus" name="next_lesson_focus"></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline close-modal">Cancel</button>
                <button type="submit" form="updateLessonForm" class="btn">Save Changes</button>
            </div>
        </div>
    </div>

    <!-- View Lesson Modal -->
<div class="modal" id="viewLessonModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Lesson Details</h3>
            <button class="close-modal">&times;</button>
        </div>
        <div class="modal-body">
            <div class="lesson-details">
                <h4 id="view_lesson_title"></h4>
                
                <div class="form-group">
                    <label>Lesson Type:</label>
                    <p id="view_lesson_type"></p>
                </div>
                
                <div class="form-group">
                    <label>Lesson Content & Notes:</label>
                    <p id="view_lesson_content"></p>
                </div>
                
                <div class="form-group">
                    <label>Skills Covered:</label>
                    <p id="view_skills_covered"></p>
                </div>
                
                <div class="form-group">
                    <label>Student Progress:</label>
                    <div class="progress-container">
                        <div class="progress-bar">
                            <div class="progress-fill" id="view_progress_bar"></div>
                        </div>
                        <div class="progress-value" id="view_progress_value"></div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Vehicle Used:</label>
                    <p id="view_vehicle_used"></p>
                </div>
                
                <div class="form-group">
                    <label>Homework Assigned:</label>
                    <p id="view_homework_assigned"></p>
                </div>
                
                <div class="form-group">
                    <label>Next Lesson Focus:</label>
                    <p id="view_next_lesson_focus"></p>
                </div>
                
                <div class="form-group">
                    <label>Instructor Notes:</label>
                    <p id="view_progress_notes"></p>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn close-modal">Close</button>
        </div>
    </div>
</div>

    <!-- Footer -->
    <footer>
        <div class="footer-content">
            <div class="footer-section">
                <h4>About Asap Driving School</h4>
                <p>Your trusted partner in quality driving education. We are committed to providing the best training for new drivers.</p>
                <p><i class="fas fa-map-marker-alt"></i> Langata, Nairobi County, Kenya</p>
                <p><i class="fas fa-phone-alt"></i> +254 791 532 156</p>
                <p><i class="fas fa-envelope"></i> kvolatile2@gmail.com</p>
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
                <h4>Courses</h4>
                <div class="footer-links">
                    <a href="courses.php">Beginner Driving</a>
                    <a href="courses.php">Defensive Driving</a>
                    <a href="courses.php">Refresher Course</a>
                    <a href="courses.php">Commercial Driving</a>
                    <a href="courses.php">Motorcycle Training</a>
                </div>
            </div>
            
            <div class="footer-section">
                <h4>Follow Us</h4>
                <p>Stay connected with us on social media for updates and tips.</p>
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
            &copy; 2025 Asap Driving School. All rights reserved.
        </div>
    </footer>

    <script>
        // Modal functionality
        const updateLessonModal = document.getElementById('updateLessonModal');
        const viewLessonModal = document.getElementById('viewLessonModal');
        const updateLessonForm = document.getElementById('updateLessonForm');
        const progressSlider = document.getElementById('progress');
        const progressValue = document.getElementById('progressValue');
        
        // Update progress value display
        progressSlider.addEventListener('input', function() {
            progressValue.textContent = this.value + '%';
        });
        
        // Open update lesson modal
document.querySelectorAll('.update-lesson-btn').forEach(button => {
    button.addEventListener('click', function() {
        const id = this.getAttribute('data-id');
        const type = this.getAttribute('data-type');
        const content = this.getAttribute('data-content');
        const progress = this.getAttribute('data-progress');
        const vehicle = this.getAttribute('data-vehicle');
        const title = this.getAttribute('data-title');
        const skills = this.getAttribute('data-skills');
        const homework = this.getAttribute('data-homework');
        const next = this.getAttribute('data-next');
        
        // Decode URI components safely
        const decodeSafe = (str) => {
            try {
                return decodeURIComponent(str.replace(/\+/g, ' '));
            } catch (e) {
                return str;
            }
        };
        
        document.getElementById('appointment_id').value = id;
        document.getElementById('lesson_type').value = type;
        document.getElementById('lesson_content').value = decodeSafe(content);
        document.getElementById('progress').value = progress;
        document.getElementById('progressValue').textContent = progress + '%';
        document.getElementById('vehicle_used').value = decodeSafe(vehicle);
        document.getElementById('lesson_title').value = decodeSafe(title);
        document.getElementById('skills_covered').value = decodeSafe(skills);
        document.getElementById('homework_assigned').value = decodeSafe(homework);
        document.getElementById('next_lesson_focus').value = decodeSafe(next);
        document.getElementById('lesson_number').value = 1; // Default to lesson 1
        
        updateLessonModal.style.display = 'flex';
    });
});
        
        // Open view lesson modal
document.querySelectorAll('.view-lesson-btn').forEach(button => {
    button.addEventListener('click', function() {
        const type = this.getAttribute('data-type');
        const content = this.getAttribute('data-content');
        const progress = this.getAttribute('data-progress');
        const vehicle = this.getAttribute('data-vehicle');
        const title = this.getAttribute('data-title');
        const skills = this.getAttribute('data-skills');
        const homework = this.getAttribute('data-homework');
        const next = this.getAttribute('data-next');
        const notes = this.getAttribute('data-notes');
        
        document.getElementById('view_lesson_title').textContent = title || 'No title provided';
        document.getElementById('view_lesson_type').textContent = type.charAt(0).toUpperCase() + type.slice(1);
        document.getElementById('view_lesson_content').textContent = content || 'No content provided';
        document.getElementById('view_skills_covered').textContent = skills || 'No skills recorded';
        document.getElementById('view_progress_bar').style.width = progress + '%';
        document.getElementById('view_progress_value').textContent = progress + '%';
        document.getElementById('view_vehicle_used').textContent = vehicle || 'No vehicle recorded';
        document.getElementById('view_homework_assigned').textContent = homework || 'No homework assigned';
        document.getElementById('view_next_lesson_focus').textContent = next || 'No focus area specified';
        document.getElementById('view_progress_notes').textContent = notes || 'No additional notes';
        
        viewLessonModal.style.display = 'flex';
    });
});
        
        // Close modals
        document.querySelectorAll('.close-modal').forEach(button => {
            button.addEventListener('click', function() {
                updateLessonModal.style.display = 'none';
                viewLessonModal.style.display = 'none';
            });
        });
        
        // Close modal when clicking outside
        window.addEventListener('click', function(event) {
            if (event.target === updateLessonModal) {
                updateLessonModal.style.display = 'none';
            }
            if (event.target === viewLessonModal) {
                viewLessonModal.style.display = 'none';
            }
        });
    </script>
</body>
</html>