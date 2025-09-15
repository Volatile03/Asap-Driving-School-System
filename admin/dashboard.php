<?php
session_start();
require_once 'db_connection.php';
require_once 'auth.php';
verifyStudent();

// Check if user is logged in and is a student
if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Get user information
$userId = $_SESSION['user_id'];
$userName = $_SESSION['user_name'];
$userEmail = $_SESSION['user_email'];

// Load available courses for the modal
$courses = [];
try {
    $courseStmt = $conn->prepare("SELECT id, name, price FROM courses WHERE is_active = 1 ORDER BY name");
    $courseStmt->execute();
    $courses = $courseStmt->fetchAll();
} catch(PDOException $e) {
    error_log("Course loading error: " . $e->getMessage());
    $courseError = "Error loading courses. Please try again later.";
}

// Handle appointment booking
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['book_appointment'])) {
    // Validate and sanitize input
    $course = filter_var($_POST['course'], FILTER_VALIDATE_INT);
    $date = filter_var($_POST['date'], FILTER_SANITIZE_STRING);
    $time = filter_var($_POST['time'], FILTER_SANITIZE_STRING);
    $message = filter_var($_POST['message'], FILTER_SANITIZE_STRING);
    $status = 'pending'; // Default status
    
    if (!$course || !$date || !$time) {
        $error = "Please fill all required fields with valid data";
    } else {
        try {
            // Check if user already has active appointments (enhanced check)
            $checkStmt = $conn->prepare("
                SELECT COUNT(*) as count, c.name as course_name
                FROM appointments a 
                JOIN courses c ON a.course_id = c.id
                WHERE a.user_id = ? 
                AND a.is_active_course = 1
                AND a.status IN ('pending', 'confirmed', 'in-progress')
            ");
            $checkStmt->execute([$userId]);
            $activeAppointment = $checkStmt->fetch();

            if ($activeAppointment['count'] > 0) {
                $error = "You are currently enrolled in '{$activeAppointment['course_name']}'. 
                         You can only register for one course at a time. Please complete or cancel 
                         your current course before booking a new one.";
            } else {
                // Check if already registered for this specific course (even if cancelled)
                $checkCourseStmt = $conn->prepare("
                    SELECT COUNT(*) as count 
                    FROM appointments 
                    WHERE user_id = ? 
                    AND course_id = ?
                    AND status != 'cancelled'
                    AND status != 'completed'
                ");
                $checkCourseStmt->execute([$userId, $course]);
                $courseCount = $checkCourseStmt->fetch()['count'];
                
                if ($courseCount > 0) {
                    $error = "You are already registered for this course. Please check your appointments.";
                } else {
                    // Insert appointment into database
                    $stmt = $conn->prepare("INSERT INTO appointments (user_id, course_id, appointment_date, appointment_time, message, status) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$userId, $course, $date, $time, $message, $status]);
                    
                    $success = "Appointment booked successfully! Our secretary will confirm within 24 hours.";
                    
                    // Log successful booking
                    error_log("Appointment booked successfully for user $userId: Course $course on $date at $time");
                }
            }
        } catch(PDOException $e) {
            $error = "Error booking appointment: " . $e->getMessage();
            error_log("Appointment booking error for user $userId: " . $e->getMessage());
        }
    }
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
        } else {
            $error = "Appointment not found or you don't have permission to cancel it.";
        }
    } catch(PDOException $e) {
        $error = "Error cancelling appointment: " . $e->getMessage();
    }
}

// Handle payment submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_payment'])) {
    $appointmentId = $_POST['appointment_id'];
    $phone = $_POST['phone'];
    $amount = $_POST['confirm_amount'];
    $paymentMethod = $_POST['payment_method'];
    
    // Handle transaction code - generate one if not provided for cash payments
    if (empty($_POST['transaction_code']) && $paymentMethod === 'cash') {
        $transactionCode = 'CASH-' . date('YmdHis') . '-' . $userId;
    } else if (empty($_POST['transaction_code'])) {
        $paymentError = "Transaction code is required for " . strtoupper($paymentMethod) . " payments";
        // Skip further processing if error exists
    } else {
        $transactionCode = $_POST['transaction_code'];
    }
    
    // If there's already a payment error, skip the rest
    if (isset($paymentError)) {
        // Log the error and continue to display it
        error_log("Payment error: " . $paymentError);
    } else {
        try {
            // Get appointment details
            $stmt = $conn->prepare("
                SELECT a.*, c.price, c.name as course_name
                FROM appointments a
                JOIN courses c ON a.course_id = c.id
                WHERE a.id = ? AND a.user_id = ?
            ");
            $stmt->execute([$appointmentId, $userId]);
            $appointment = $stmt->fetch();
            
            if (!$appointment) {
                $paymentError = "Appointment not found or you don't have permission to pay for it.";
            } else if ($amount != $appointment['price']) {
                $paymentError = "Amount paid must match the course price of KSh " . number_format($appointment['price'], 2);
            } else {
                // Check if payment already exists for this appointment
                $checkStmt = $conn->prepare("
                    SELECT id FROM payments 
                    WHERE appointment_id = ? AND user_id = ? 
                    AND status IN ('pending', 'confirmed')
                ");
                $checkStmt->execute([$appointmentId, $userId]);
                
                if ($checkStmt->fetch()) {
                    $paymentError = "You have already submitted payment for this appointment. Please wait for confirmation.";
                } else {
                    // Create a payment record with pending status
                    $stmt = $conn->prepare("
                        INSERT INTO payments (user_id, appointment_id, amount, method, transaction_code, status, phone_number)
                        VALUES (?, ?, ?, ?, ?, 'pending', ?)
                    ");
                    
                    $stmt->execute([
                        $userId,
                        $appointmentId,
                        $amount,
                        $paymentMethod,
                        $transactionCode,
                        $phone
                    ]);
                    
                    // Rest of your payment success code...
                    $paymentId = $conn->lastInsertId();
                    
                    // Update appointment payment status
                    $updateStmt = $conn->prepare("
                        UPDATE appointments SET payment_status = 'pending' WHERE id = ?
                    ");
                    $updateStmt->execute([$appointmentId]);
                    
                    error_log("Payment created successfully - ID: $paymentId, User: $userId, Appointment: $appointmentId, Amount: $amount, Method: $paymentMethod");
                    
                    $paymentSuccess = "Payment details submitted successfully! Our admin will verify your payment within 24 hours.";
                    
                    if ($paymentMethod === 'mpesa') {
                        $paymentSuccess .= " Please ensure you've sent KSh " . number_format($amount, 2) . 
                                         " to +254791532156 (Kelvin Kiarie) for your " . 
                                         htmlspecialchars($appointment['course_name']) . " course.";
                    }
                }
            }
        } catch(PDOException $e) {
            $paymentError = "Error processing payment: " . $e->getMessage();
            error_log("Payment processing error: " . $e->getMessage());
        }
    }
}

// Get user appointments with instructor info and payment status
try {
    $stmt = $conn->prepare("
        SELECT a.*, c.name AS course_name, c.price AS course_price,
               CONCAT(ui.first_name, ' ', ui.last_name) AS instructor_name,
               i.id AS instructor_id,
               v.make AS vehicle_make, v.model AS vehicle_model, v.license_plate,
               a.lesson_type, a.lesson_title, a.lesson_content, a.skills_covered,
               a.homework_assigned, a.next_lesson_focus, a.progress,
               p.status AS payment_status, p.id AS payment_id
        FROM appointments a 
        JOIN courses c ON a.course_id = c.id
        LEFT JOIN instructors i ON a.instructor_id = i.id
        LEFT JOIN users ui ON i.user_id = ui.id
        LEFT JOIN vehicles v ON a.vehicle_id = v.id
        LEFT JOIN payments p ON a.id = p.appointment_id AND p.user_id = a.user_id
        WHERE a.user_id = ? 
        ORDER BY appointment_date DESC
    ");
    $stmt->execute([$userId]);
    $appointments = $stmt->fetchAll();
} catch(PDOException $e) {
    $appointments = [];
    $appointmentsError = "Error fetching appointments: " . $e->getMessage();
}

// Get user payments (only confirmed payments for the overview)
try {
    $stmt = $conn->prepare("
        SELECT p.*, c.name AS course_name 
        FROM payments p 
        JOIN appointments a ON p.appointment_id = a.id 
        JOIN courses c ON a.course_id = c.id 
        WHERE p.user_id = ? 
        AND p.status = 'confirmed'
        ORDER BY p.payment_date DESC
    ");
    $stmt->execute([$userId]);
    $payments = $stmt->fetchAll();
} catch(PDOException $e) {
    $payments = [];
    $paymentsError = "Error fetching payments: " . $e->getMessage();
}

// Get user progress from progress_updates records
try {
    $progressStmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_completed_lessons,
            AVG(progress_percentage) as average_progress,
            MAX(created_at) as last_lesson_date
        FROM progress_updates 
        WHERE student_id = ?
    ");
    $progressStmt->execute([$userId]);
    $progressData = $progressStmt->fetch();
    
    $completedLessons = $progressData['total_completed_lessons'] ?? 0;
    $averageProgress = $progressData['average_progress'] ?? 0;
    
    // If no progress yet, set to 0
    if ($averageProgress === null) {
        $averageProgress = 0;
    }
    
    // Get total lessons for current active course
    $totalStmt = $conn->prepare("
        SELECT c.total_lessons 
        FROM appointments a 
        JOIN courses c ON a.course_id = c.id 
        WHERE a.user_id = ? AND a.status IN ('pending', 'confirmed') 
        ORDER BY a.created_at DESC 
        LIMIT 1
    ");
    $totalStmt->execute([$userId]);
    $totalData = $totalStmt->fetch();
    $totalCourseLessons = $totalData['total_lessons'] ?? 30;
    
} catch(PDOException $e) {
    $completedLessons = 0;
    $averageProgress = 0;
    $totalCourseLessons = 30;
    error_log("Progress calculation error: " . $e->getMessage());
}

// Calculate total amount paid (only confirmed payments)
$totalPaid = 0;
foreach ($payments as $payment) {
    if ($payment['status'] == 'confirmed') {
        $totalPaid += $payment['amount'];
    }
}

// Get instructor progress updates from progress_updates table
$progressUpdates = [];
try {
    $stmt = $conn->prepare("
    SELECT pu.*, a.appointment_date,
           CONCAT(u.first_name, ' ', u.last_name) AS instructor_name
    FROM progress_updates pu
    JOIN appointments a ON pu.appointment_id = a.id
    JOIN instructors i ON pu.instructor_id = i.id
    JOIN users u ON i.user_id = u.id
    WHERE pu.student_id = ? 
    ORDER BY pu.created_at DESC
    LIMIT 5
");
    $stmt->execute([$userId]);
    $progressUpdates = $stmt->fetchAll();
} catch(PDOException $e) {
    $progressUpdatesError = "Error fetching progress updates: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | Asap Driving School</title>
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
        
        .sidebar-user {
            flex: 1;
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
        
        /* Progress Bar */
        .progress-container {
            margin-bottom: 2rem;
        }
        
        .progress-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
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
            width: <?php echo (int)$averageProgress; ?>%;
            transition: width 0.5s ease;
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
        
        .status-cancelled {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .status-paid {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status-unpaid {
            background-color: #f8d7da;
            color: #721c24;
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
            margin: 0.25rem;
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
        
        /* Progress Updates */
        .updates-container {
            background: var(--secondary);
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            padding: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .update-item {
            padding: 1rem;
            border-bottom: 1px solid #eee;
            display: flex;
            gap: 1rem;
        }
        
        .update-item:last-child {
            border-bottom: none;
        }
        
        .update-icon {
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
        
        .update-content {
            flex: 1;
        }
        
        .update-title {
            font-weight: bold;
            margin-bottom: 0.3rem;
        }
        
        .update-meta {
            display: flex;
            justify-content: space-between;
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }
        
        .update-details {
            color: #666;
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
            max-width: 500px;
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
            justify-content: center;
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
            
            .btn {
                display: block;
                width: 100%;
                margin: 0.5rem 0;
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
                <span><i class="fas fa-clock"></i> Mon-Frid: 8:00 AM - 4:00 PM</span>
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
            <a href="dashboard.php" class="active">Dashboard</a>
        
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
                <a href="#overview" class="active"><i class="fas fa-tachometer-alt"></i> Overview</a>
                <a href="myappointments.php"><i class="fas fa-calendar"></i> My Appointments</a>
                <a href="mypayments.php"><i class="fas fa-credit-card"></i> My Payments</a>
                <a href="progress.php"><i class="fas fa-chart-line"></i> Progress</a>
                <a href="messaging.php"><i class="fas fa-envelope"></i> Messages</a>
                <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="page-header">
                <h1>Student Dashboard</h1>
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

            <!-- Overview Section -->
            <section id="overview">
                <h2>Overview</h2>
                <div class="dashboard-cards">
                    <div class="card">
                        <div class="card-header">
                            <h3>Active Courses</h3>
                            <div class="card-icon">
                                <i class="fas fa-book"></i>
                            </div>
                        </div>
                        <div class="card-value">
                            <?php 
                                $activeCount = 0;
                                foreach($appointments as $appt) {
                                    if(in_array($appt['status'], ['pending', 'confirmed', 'in-progress'])) {
                                        $activeCount++;
                                    }
                                }
                                echo $activeCount;
                            ?>
                        </div>
                        <p class="card-text">Currently enrolled courses</p>
                                        </div>
                    
                    <div class="card">
    <div class="card-header">
        <h3>Completed Lessons</h3>
        <div class="card-icon">
            <i class="fas fa-check-circle"></i>
        </div>
    </div>
    <div class="card-value">
        <?php echo $completedLessons; ?>/<?php echo $totalCourseLessons; ?>
    </div>
    <p class="card-text">Lessons completed out of <?php echo $totalCourseLessons; ?> total</p>
</div>
                    
                    <div class="card">
                        <div class="card-header">
                            <h3>Total Paid</h3>
                            <div class="card-icon">
                                <i class="fas fa-money-bill-wave"></i>
                            </div>
                        </div>
                        <div class="card-value">KSh <?php echo number_format($totalPaid, 2); ?></div>
                        <p class="card-text">Amount paid for courses</p>
                    </div>
                    
                    <div class="card">
                        <div class="card-header">
                            <h3>Progress</h3>
                            <div class="card-icon">
                                <i class="fas fa-chart-line"></i>
                            </div>
                        </div>
                        <div class="card-value"><?php echo (int)$averageProgress; ?>%</div>
                        <p class="card-text">Average course progress</p>
                    </div>
                </div>
                
                <!-- Progress Bar -->
                <div class="progress-container">
                    <div class="progress-header">
                        <span>Overall Progress</span>
                        <span><?php echo (int)$averageProgress; ?>%</span>
                    </div>
                    <div class="progress-bar">
                        <div class="progress-fill"></div>
                    </div>
                </div>
                
                
                
                <!-- Recent Appointments -->
                <div class="table-container">
                    <h3 class="form-title">Recent Appointments</h3>
                    <?php if(!empty($appointments)): ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>Course</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Status</th>
                                    <th>Payment</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $recentAppointments = array_slice($appointments, 0, 5);
                                foreach($recentAppointments as $appt): 
                                ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($appt['course_name']); ?></td>
                                        <td><?php echo date('M j, Y', strtotime($appt['appointment_date'])); ?></td>
                                        <td><?php echo date('g:i A', strtotime($appt['appointment_time'])); ?></td>
                                        <td>
                                            <span class="status status-<?php echo $appt['status']; ?>">
                                                <?php echo ucfirst($appt['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if($appt['payment_status'] == 'confirmed'): ?>
                                                <span class="status status-paid">Paid</span>
                                            <?php else: ?>
                                                <span class="status status-unpaid">Unpaid</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if($appt['status'] == 'pending' || $appt['status'] == 'confirmed'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="appointment_id" value="<?php echo $appt['id']; ?>">
                                                    <button type="submit" name="cancel_appointment" class="btn btn-sm btn-outline" 
                                                            onclick="return confirm('Are you sure you want to cancel this appointment?')">
                                                        Cancel
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            
                                            <?php if($appt['payment_status'] != 'confirmed' && in_array($appt['status'], ['confirmed', 'in-progress'])): ?>
                                                <button class="btn btn-sm" onclick="openPaymentModal(<?php echo $appt['id']; ?>, <?php echo $appt['course_price']; ?>, '<?php echo htmlspecialchars($appt['course_name']); ?>')">
                                                    Pay Now
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p style="padding: 1.5rem; text-align: center; color: #666;">
                            No appointments found. <a href="javascript:void(0);" onclick="openModal('bookModal')">Book your first appointment</a>.
                        </p>
                    <?php endif; ?>
                </div>
                
                <!-- Recent Progress Updates -->
                <?php if(!empty($progressUpdates)): ?>
                <div class="updates-container">
                    <h3 class="form-title">Recent Progress Updates</h3>
                    <?php foreach($progressUpdates as $update): ?>
                        <div class="update-item">
                            <div class="update-icon">
                                <i class="fas fa-chart-line"></i>
                            </div>
                            <div class="update-content">
                                <div class="update-title"><?php echo htmlspecialchars($update['lesson_title']); ?></div>
                                <div class="update-meta">
                                    <span>By: <?php echo htmlspecialchars($update['instructor_name']); ?></span>
                                    <span><?php echo date('M j, Y', strtotime($update['appointment_date'])); ?></span>
                                </div>
                                <div class="update-details">
                                    <p><strong>Skills Covered:</strong> <?php echo htmlspecialchars($update['skills_covered']); ?></p>
                                    <p><strong>Progress:</strong> <?php echo $update['progress_percentage']; ?>% complete</p>                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </section>
        </div>
    </div>
    
    <!-- Book Appointment Modal -->
    <div id="bookModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Book New Appointment</h3>
                <button class="close-modal" onclick="closeModal('bookModal')">&times;</button>
            </div>
            <div class="modal-body">
                <?php if(isset($courseError)): ?>
                    <div class="alert alert-error"><?php echo $courseError; ?></div>
                <?php endif; ?>
                
                <form method="POST" id="appointmentForm">
                    <div class="form-group">
                        <label for="course">Course *</label>
                        <select name="course" id="course" required>
                            <option value="">Select a course</option>
                            <?php foreach($courses as $course): ?>
                                <option value="<?php echo $course['id']; ?>" data-price="<?php echo $course['price']; ?>">
                                    <?php echo htmlspecialchars($course['name']); ?> - KSh <?php echo number_format($course['price'], 2); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="date">Date *</label>
                        <input type="date" name="date" id="date" min="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="time">Time *</label>
                        <select name="time" id="time" required>
                            <option value="">Select a time</option>
                            <option value="08:00:00">8:00 AM</option>
                            <option value="09:00:00">9:00 AM</option>
                            <option value="10:00:00">10:00 AM</option>
                            <option value="11:00:00">11:00 AM</option>
                            <option value="12:00:00">12:00 PM</option>
                            <option value="13:00:00">1:00 PM</option>
                            <option value="14:00:00">2:00 PM</option>
                            <option value="15:00:00">3:00 PM</option>
                            <option value="16:00:00">4:00 PM</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="message">Additional Message (Optional)</label>
                        <textarea name="message" id="message" placeholder="Any special requests or information..."></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('bookModal')">Cancel</button>
                <button type="submit" form="appointmentForm" name="book_appointment" class="btn">Book Appointment</button>
            </div>
        </div>
    </div>
    
    <!-- Payment Modal -->
    <div id="paymentModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Submit Payment</h3>
                <button class="close-modal" onclick="closeModal('paymentModal')">&times;</button>
            </div>
            <div class="modal-body">
                <?php if(isset($paymentSuccess)): ?>
                    <div class="alert alert-success"><?php echo $paymentSuccess; ?></div>
                <?php endif; ?>
                
                <?php if(isset($paymentError)): ?>
                    <div class="alert alert-error"><?php echo $paymentError; ?></div>
                <?php endif; ?>
                
                <form method="POST" id="paymentForm">
                    <input type="hidden" name="appointment_id" id="payment_appointment_id">
                    
                    <div class="form-group">
                        <label>Course</label>
                        <p id="payment_course_name" style="padding: 0.5rem; background: #f8f9fa; border-radius: 4px;"></p>
                    </div>
                    
                    <div class="form-group">
                        <label>Amount</label>
                        <p id="payment_amount" style="padding: 0.5rem; background: #f8f9fa; border-radius: 4px;"></p>
                        <input type="hidden" name="confirm_amount" id="confirm_amount">
                    </div>
                    
                    <div class="form-group">
                        <label for="phone">Phone Number *</label>
                        <input type="tel" name="phone" id="phone" placeholder="e.g., 254712345678" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="payment_method">Payment Method *</label>
                        <select name="payment_method" id="payment_method" required onchange="toggleTransactionCode()">
                            <option value="">Select payment method</option>
                            <option value="mpesa">M-Pesa</option>
                            <option value="cash">Cash</option>
                            <option value="bank">Bank Transfer</option>
                        </select>
                    </div>
                    
                    <div class="form-group" id="transaction_code_group" style="display: none;">
                        <label for="transaction_code">Transaction Code (For M-Pesa/Bank)</label>
                        <input type="text" name="transaction_code" id="transaction_code" placeholder="Enter transaction reference">
                    </div>
                </form>
                
                <div id="mpesa_instructions" style="display: none; margin-top: 1.5rem; padding: 1rem; background: #f8f9fa; border-radius: 4px;">
                    <h4>M-Pesa Payment Instructions:</h4>
                    <ol style="margin-left: 1.5rem;">
                        <li>Go to M-Pesa on your phone</li>
                        <li>Select Lipa Na M-Pesa</li>
                        <li>Select Pay Bill</li>
                        <li>Enter Business No: <strong>247247</strong></li>
                        <li>Enter Account No: <strong>ASAPDRIVING</strong></li>
                        <li>Enter the amount shown above</li>
                        <li>Enter your M-Pesa PIN and confirm</li>
                        <li>Enter the transaction code received in the field above</li>
                    </ol>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('paymentModal')">Cancel</button>
                <button type="submit" form="paymentForm" name="submit_payment" class="btn">Submit Payment</button>
            </div>
        </div>
    </div>
    
    <!-- Footer -->
    <footer>
        <div class="footer-content">
            <div class="footer-section">
                <h4>About Asap Driving School</h4>
                <p>Your premier destination for quality driving education in Kenya. We're committed to creating safe, confident drivers.</p>
                <p><i class="fas fa-award"></i> Certified by NTSA</p>
                <p><i class="fas fa-users"></i> 1000+ Students Trained</p>
            </div>
            
            <div class="footer-section">
                <h4>Contact Info</h4>
                <p><i class="fas fa-map-marker-alt"></i> Langata, Nairobi County, Kenya</p>
                <p><i class="fas fa-phone-alt"></i> +254 791 532 156</p>
                <p><i class="fas fa-envelope"></i> kvolatile2@gmail.com</p>
                <p><i class="fas fa-clock"></i> Mon-Fri: 8:00 AM - 4:00 PM</p>
            </div>
            
            <div class="footer-section">
                <h4>Quick Links</h4>
                <div class="footer-links">
                    <a href="index.php">Home</a>
                    <a href="about.php">About Us</a>
                    <a href="courses.php">Courses</a>
                    <a href="appointment.php">Book Appointment</a>
                    <a href="contact.php">Contact Us</a>
                    <a href="dashboard.php">Student Dashboard</a>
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
        // Modal functions
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'flex';
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }
        
        // Payment modal functions
        function openPaymentModal(appointmentId, amount, courseName) {
            document.getElementById('payment_appointment_id').value = appointmentId;
            document.getElementById('payment_course_name').textContent = courseName;
            document.getElementById('payment_amount').textContent = 'KSh ' + amount.toLocaleString('en-US', {minimumFractionDigits: 2});
            document.getElementById('confirm_amount').value = amount;
            
            // Reset form
            document.getElementById('paymentForm').reset();
            document.getElementById('transaction_code_group').style.display = 'none';
            document.getElementById('mpesa_instructions').style.display = 'none';
            
            openModal('paymentModal');
        }
        
        function toggleTransactionCode() {
            const method = document.getElementById('payment_method').value;
            const codeGroup = document.getElementById('transaction_code_group');
            const mpesaInstructions = document.getElementById('mpesa_instructions');
            
            if (method === 'mpesa' || method === 'bank') {
                codeGroup.style.display = 'block';
            } else {
                codeGroup.style.display = 'none';
            }
            
            if (method === 'mpesa') {
                mpesaInstructions.style.display = 'block';
            } else {
                mpesaInstructions.style.display = 'none';
            }
        }
        
        // Set minimum date for appointment booking to today
        window.onload = function() {
            const today = new Date().toISOString().split('T')[0];
            document.getElementById("date").setAttribute('min', today);
        };
    </script>
</body>
</html>