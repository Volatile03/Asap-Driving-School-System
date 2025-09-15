<?php
session_start();
require_once 'db_connection.php';

// Check if admin is logged in
if(!isset($_SESSION['admin_id'])) {
    header("Location: admin.php");
    exit();
}

// Get admin information
$adminId = $_SESSION['admin_id'];
$adminName = $_SESSION['admin_name'];
$isSuperAdmin = isset($_SESSION['is_super_admin']) ? $_SESSION['is_super_admin'] : false;

// Pagination settings
$recordsPerPage = 10;
$currentPage = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($currentPage - 1) * $recordsPerPage;

// Search and filter parameters
$searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';
$courseFilter = isset($_GET['course']) ? (int)$_GET['course'] : 0;

// Build base query
$query = "SELECT u.* FROM users u WHERE u.role = 'student'";
$countQuery = "SELECT COUNT(*) as total FROM users u WHERE u.role = 'student'";
$params = [];
$countParams = [];

// Add search conditions
if (!empty($searchTerm)) {
    $query .= " AND (u.first_name LIKE :search OR u.last_name LIKE :search OR u.email LIKE :search OR u.phone LIKE :search)";
    $countQuery .= " AND (u.first_name LIKE :search OR u.last_name LIKE :search OR u.email LIKE :search OR u.phone LIKE :search)";
    $params[':search'] = "%$searchTerm%";
    $countParams[':search'] = "%$searchTerm%";
}

// Add course filter if selected
if ($courseFilter > 0) {
    $query .= " AND u.id IN (SELECT a.user_id FROM appointments a WHERE a.course_id = :course)";
    $countQuery .= " AND u.id IN (SELECT a.user_id FROM appointments a WHERE a.course_id = :course)";
    $params[':course'] = $courseFilter;
    $countParams[':course'] = $courseFilter;
}

// Add sorting and pagination
$query .= " ORDER BY u.first_name, u.last_name LIMIT :offset, :limit";
$params[':offset'] = (int)$offset;
$params[':limit'] = (int)$recordsPerPage;

// Get students
try {
    $stmt = $conn->prepare($query);
    foreach ($params as $key => $value) {
        if (strpos($key, ':') === 0) {
            $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
    $stmt->execute();
    $students = $stmt->fetchAll();

    // Get total count for pagination
    $stmt = $conn->prepare($countQuery);
    foreach ($countParams as $key => $value) {
        if (strpos($key, ':') === 0) {
            $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
    $stmt->execute();
    $totalRecords = $stmt->fetch()['total'];
    $totalPages = ceil($totalRecords / $recordsPerPage);
} catch(PDOException $e) {
    $error = "Error fetching students: " . $e->getMessage();
    $students = [];
    $totalPages = 1;
}

// Get all courses for filter dropdown
try {
    $stmt = $conn->prepare("SELECT * FROM courses ORDER BY name");
    $stmt->execute();
    $courses = $stmt->fetchAll();
} catch(PDOException $e) {
    $courses = [];
}

// Handle student status toggle
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['toggle_status'])) {
    $studentId = (int)$_POST['student_id'];
    $newStatus = $_POST['new_status'] == '1' ? 1 : 0;
    
    try {
        $stmt = $conn->prepare("UPDATE users SET is_active = ? WHERE id = ? AND role = 'student'");
        $stmt->execute([$newStatus, $studentId]);
        
        if ($stmt->rowCount() > 0) {
            $success = "Student status updated successfully!";
            // Refresh the page to show updated status
            header("Location: admin_students.php?page=$currentPage" . ($searchTerm ? "&search=$searchTerm" : "") . ($courseFilter ? "&course=$courseFilter" : ""));
            exit();
        } else {
            $error = "Failed to update student status or student not found";
        }
    } catch(PDOException $e) {
        $error = "Error updating student status: " . $e->getMessage();
    }
}

// Get student details for modal
$studentDetails = null;
if (isset($_GET['view'])) {
    $studentId = (int)$_GET['view'];
    
    try {
        // Get basic student info
        $stmt = $conn->prepare("SELECT * FROM users WHERE id = ? AND role = 'student'");
        $stmt->execute([$studentId]);
        $studentDetails = $stmt->fetch();
        
        if ($studentDetails) {
            // Get student appointments
            $stmt = $conn->prepare("
                SELECT a.*, c.name AS course_name, 
                       CONCAT(i.first_name, ' ', i.last_name) AS instructor_name
                FROM appointments a
                JOIN courses c ON a.course_id = c.id
                LEFT JOIN instructors ins ON a.instructor_id = ins.id
                LEFT JOIN users i ON ins.user_id = i.id
                WHERE a.user_id = ?
                ORDER BY a.appointment_date DESC, a.appointment_time DESC
            ");
            $stmt->execute([$studentId]);
            $studentDetails['appointments'] = $stmt->fetchAll();
            
            // Get student payments
            $stmt = $conn->prepare("
                SELECT p.*, c.name AS course_name
                FROM payments p
                JOIN appointments a ON p.appointment_id = a.id
                JOIN courses c ON a.course_id = c.id
                WHERE p.user_id = ?
                ORDER BY p.payment_date DESC
            ");
            $stmt->execute([$studentId]);
            $studentDetails['payments'] = $stmt->fetchAll();
            
            // Calculate progress
            $completedLessons = 0;
            foreach ($studentDetails['appointments'] as $appt) {
                if ($appt['status'] == 'completed') {
                    $completedLessons++;
                }
            }
            $studentDetails['progress'] = min(100, ($completedLessons / 10) * 100);
        }
    } catch(PDOException $e) {
        $error = "Error fetching student details: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Students | Asap Driving School</title>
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
            display: grid;
            grid-template-columns: 250px 1fr;
            min-height: calc(100vh - 200px);
        }
        
        .sidebar {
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
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 0.8rem;
        }
        
        .sidebar-menu a:hover, .sidebar-menu a.active {
            background-color: var(--primary);
        }
        
        .sidebar-menu i {
            width: 20px;
            text-align: center;
        }
        
        .main-content {
            padding: 2rem;
            background-color: var(--light);
        }
        
        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }
        
        .dashboard-header h1 {
            color: var(--dark);
        }
        
        /* Search and Filter */
        .search-filter {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
            flex-wrap: wrap;
        }
        
        .search-box {
            flex: 1;
            min-width: 300px;
            position: relative;
        }
        
        .search-box input {
            width: 100%;
            padding: 0.8rem 2.5rem 0.8rem 1rem;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 1rem;
        }
        
        .search-box i {
            position: absolute;
            right: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: #666;
        }
        
        .filter-select {
            min-width: 200px;
        }
        
        .filter-select select {
            width: 100%;
            padding: 0.8rem;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 1rem;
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
        
        .status-active {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status-inactive {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .action-btns {
            display: flex;
            gap: 0.5rem;
        }
        
        .btn {
            display: inline-block;
            background-color: var(--primary);
            color: var(--secondary);
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 4px;
            text-decoration: none;
            font-weight: bold;
            transition: all 0.3s;
            cursor: pointer;
            font-size: 0.9rem;
        }
        
        .btn:hover {
            background-color: #218838;
        }
        
        .btn-sm {
            padding: 0.3rem 0.8rem;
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
        
        .btn-danger {
            background-color: #dc3545;
        }
        
        .btn-danger:hover {
            background-color: #c82333;
        }
        
        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            gap: 0.5rem;
            margin-top: 2rem;
        }
        
        .pagination a, .pagination span {
            display: inline-block;
            padding: 0.5rem 1rem;
            border: 1px solid #ddd;
            border-radius: 4px;
            text-decoration: none;
            color: var(--dark);
        }
        
        .pagination a:hover {
            background-color: #f8f9fa;
        }
        
        .pagination .active {
            background-color: var(--primary);
            color: var(--secondary);
            border-color: var(--primary);
        }
        
        .pagination .disabled {
            color: #aaa;
            pointer-events: none;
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
            max-width: 800px;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            max-height: 90vh;
            overflow-y: auto;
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
        
        .student-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .detail-group {
            margin-bottom: 1rem;
        }
        
        .detail-group label {
            display: block;
            font-weight: 500;
            color: var(--dark);
            margin-bottom: 0.3rem;
        }
        
        .detail-group p {
            padding: 0.5rem;
            background-color: #f8f9fa;
            border-radius: 4px;
        }
        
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
            width: 0%;
            transition: width 0.5s ease;
        }
        
        /* Tabs */
        .tabs {
            display: flex;
            border-bottom: 1px solid #ddd;
            margin-bottom: 1.5rem;
        }
        
        .tab {
            padding: 0.8rem 1.5rem;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            transition: all 0.3s;
        }
        
        .tab:hover {
            background-color: #f8f9fa;
        }
        
        .tab.active {
            border-bottom-color: var(--primary);
            font-weight: 600;
            color: var(--primary);
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
        }
        
        /* Status indicators */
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
        
        .status-paid {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status-unpaid {
            background-color: #f8d7da;
            color: #721c24;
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
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .dashboard {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                display: none;
            }
            
            .student-details {
                grid-template-columns: 1fr;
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
            
            .nav-links {
                gap: 1rem;
                flex-wrap: wrap;
                justify-content: center;
            }
            
            table {
                display: block;
                overflow-x: auto;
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

    <!-- Dashboard Content -->
    <div class="dashboard">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <div class="sidebar-avatar">
                    <?php echo strtoupper(substr($adminName, 0, 1)); ?>
                </div>
                <div class="sidebar-user">
                    <h3><?php echo htmlspecialchars($adminName); ?></h3>
                    <p><?php echo $isSuperAdmin ? 'Super Admin' : 'Admin'; ?></p>
                </div>
            </div>
            
            <div class="sidebar-menu">
    <a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
    <a href="admin_students.php"><i class="fas fa-users"></i> Students</a>
    <a href="admin_instructors.php"><i class="fas fa-chalkboard-teacher"></i> Instructors</a>
    <a href="admin_courses.php"><i class="fas fa-book"></i> Courses</a>
    <a href="admin_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a>
    <a href="admin_payments.php"><i class="fas fa-credit-card"></i> Payments</a>
    <a href="admin_reports.php"><i class="fas fa-chart-bar"></i> Reports</a>
    <?php if($isSuperAdmin): ?>
        <a href="admin_vehicles.php"><i class="fas fa-car"></i> Vehicles</a>
        <a href="admin_settings.php"><i class="fas fa-cog"></i> Settings</a>
        <a href="admin_users.php"><i class="fas fa-user-shield"></i> Admin Users</a>
        <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
    <?php endif; ?>
</div>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <div class="dashboard-header">
                <h1>Manage Students</h1>
                <div>
                    <span>Welcome, <?php echo htmlspecialchars($adminName); ?></span>
                </div>
            </div>

            <?php if(isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if(isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>

            <!-- Search and Filter -->
            <div class="search-filter">
                <form method="GET" class="search-box">
                    <input type="text" name="search" placeholder="Search students..." value="<?php echo htmlspecialchars($searchTerm); ?>">
                    <i class="fas fa-search"></i>
                </form>
                
                <div class="filter-select">
                    <form method="GET">
                        <select name="course" onchange="this.form.submit()">
                            <option value="0">All Courses</option>
                            <?php foreach($courses as $course): ?>
                                <option value="<?php echo $course['id']; ?>" <?php echo $courseFilter == $course['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($course['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if($searchTerm): ?>
                            <input type="hidden" name="search" value="<?php echo htmlspecialchars($searchTerm); ?>">
                        <?php endif; ?>
                    </form>
                </div>
            </div>

            <!-- Students Table -->
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($students)): ?>
                            <tr>
                                <td colspan="5" style="text-align: center;">No students found</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach($students as $student): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($student['first_name'] . ' ' . htmlspecialchars($student['last_name'])); ?></td>
                                    <td><?php echo htmlspecialchars($student['email']); ?></td>
                                    <td><?php echo htmlspecialchars($student['phone']); ?></td>
                                    <td>
                                        <span class="status status-<?php echo $student['is_active'] ? 'active' : 'inactive'; ?>">
                                            <?php echo $student['is_active'] ? 'Active' : 'Inactive'; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-btns">
                                            <a href="admin_students.php?view=<?php echo $student['id']; ?>" class="btn btn-sm">View</a>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="student_id" value="<?php echo $student['id']; ?>">
                                                <input type="hidden" name="new_status" value="<?php echo $student['is_active'] ? '0' : '1'; ?>">
                                                <button type="submit" name="toggle_status" class="btn btn-sm <?php echo $student['is_active'] ? 'btn-danger' : ''; ?>">
                                                    <?php echo $student['is_active'] ? 'Deactivate' : 'Activate'; ?>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div class="pagination">
                <?php if($currentPage > 1): ?>
                    <a href="admin_students.php?page=1<?php echo $searchTerm ? "&search=$searchTerm" : ""; ?><?php echo $courseFilter ? "&course=$courseFilter" : ""; ?>">&laquo;</a>
                    <a href="admin_students.php?page=<?php echo $currentPage - 1; ?><?php echo $searchTerm ? "&search=$searchTerm" : ""; ?><?php echo $courseFilter ? "&course=$courseFilter" : ""; ?>">&lsaquo;</a>
                <?php else: ?>
                    <span class="disabled">&laquo;</span>
                    <span class="disabled">&lsaquo;</span>
                <?php endif; ?>
                
                <?php 
                $startPage = max(1, $currentPage - 2);
                $endPage = min($totalPages, $currentPage + 2);
                
                if($startPage > 1): ?>
                    <span>...</span>
                <?php endif;
                
                for($i = $startPage; $i <= $endPage; $i++): ?>
                    <a href="admin_students.php?page=<?php echo $i; ?><?php echo $searchTerm ? "&search=$searchTerm" : ""; ?><?php echo $courseFilter ? "&course=$courseFilter" : ""; ?>" <?php echo $i == $currentPage ? 'class="active"' : ''; ?>>
                        <?php echo $i; ?>
                    </a>
                <?php endfor;
                
                if($endPage < $totalPages): ?>
                    <span>...</span>
                <?php endif; ?>
                
                <?php if($currentPage < $totalPages): ?>
                    <a href="admin_students.php?page=<?php echo $currentPage + 1; ?><?php echo $searchTerm ? "&search=$searchTerm" : ""; ?><?php echo $courseFilter ? "&course=$courseFilter" : ""; ?>">&rsaquo;</a>
                    <a href="admin_students.php?page=<?php echo $totalPages; ?><?php echo $searchTerm ? "&search=$searchTerm" : ""; ?><?php echo $courseFilter ? "&course=$courseFilter" : ""; ?>">&raquo;</a>
                <?php else: ?>
                    <span class="disabled">&rsaquo;</span>
                    <span class="disabled">&raquo;</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Student Details Modal -->
    <?php if($studentDetails): ?>
    <div id="studentModal" class="modal" style="display: flex;">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Student Details: <?php echo htmlspecialchars($studentDetails['first_name'] . ' ' . htmlspecialchars($studentDetails['last_name'])); ?></h3>
                <button class="close-modal" onclick="closeModal('studentModal')">&times;</button>
            </div>
            <div class="modal-body">
                <div class="student-details">
                    <div>
                        <div class="detail-group">
                            <label>Full Name</label>
                            <p><?php echo htmlspecialchars($studentDetails['first_name'] . ' ' . htmlspecialchars($studentDetails['last_name'])); ?></p>
                        </div>
                        <div class="detail-group">
                            <label>Email</label>
                            <p><?php echo htmlspecialchars($studentDetails['email']); ?></p>
                        </div>
                        <div class="detail-group">
                            <label>Phone</label>
                            <p><?php echo htmlspecialchars($studentDetails['phone']); ?></p>
                        </div>
                        <div class="detail-group">
                            <label>Date of Birth</label>
                            <p><?php echo date('M j, Y', strtotime($studentDetails['dob'])); ?></p>
                        </div>
                    </div>
                    <div>
                        <div class="detail-group">
                            <label>Account Status</label>
                            <p>
                                <span class="status status-<?php echo $studentDetails['is_active'] ? 'active' : 'inactive'; ?>">
                                    <?php echo $studentDetails['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                            </p>
                        </div>
                        <div class="detail-group">
                            <label>Registration Date</label>
                            <p><?php echo date('M j, Y', strtotime($studentDetails['created_at'])); ?></p>
                        </div>
                        <div class="detail-group">
                            <label>Last Updated</label>
                            <p><?php echo date('M j, Y', strtotime($studentDetails['updated_at'])); ?></p>
                        </div>
                        <div class="detail-group">
                            <form method="POST">
                                <input type="hidden" name="student_id" value="<?php echo $studentDetails['id']; ?>">
                                <input type="hidden" name="new_status" value="<?php echo $studentDetails['is_active'] ? '0' : '1'; ?>">
                                <button type="submit" name="toggle_status" class="btn <?php echo $studentDetails['is_active'] ? 'btn-danger' : ''; ?>">
                                    <?php echo $studentDetails['is_active'] ? 'Deactivate Account' : 'Activate Account'; ?>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Progress Section -->
                <div class="progress-container">
                    <h4>Learning Progress</h4>
                    <div class="progress-header">
                        <span>Course Completion</span>
                        <span><?php echo $studentDetails['progress']; ?>%</span>
                    </div>
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: <?php echo $studentDetails['progress']; ?>%"></div>
                    </div>
                </div>
                
                <!-- Tabs -->
                <div class="tabs">
                    <div class="tab active" onclick="openTab(event, 'appointments')">Appointments</div>
                    <div class="tab" onclick="openTab(event, 'payments')">Payments</div>
                </div>
                
                <!-- Appointments Tab -->
                <div id="appointments" class="tab-content active">
                    <?php if(empty($studentDetails['appointments'])): ?>
                        <p>No appointments found for this student.</p>
                    <?php else: ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Course</th>
                                    <th>Instructor</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($studentDetails['appointments'] as $appointment): ?>
                                    <tr>
                                        <td><?php echo date('M j, Y', strtotime($appointment['appointment_date'])); ?></td>
                                        <td><?php echo date('h:i A', strtotime($appointment['appointment_time'])); ?></td>
                                        <td><?php echo htmlspecialchars($appointment['course_name']); ?></td>
                                        <td><?php echo $appointment['instructor_name'] ? htmlspecialchars($appointment['instructor_name']) : 'Not Assigned'; ?></td>
                                        <td>
                                            <span class="status status-<?php echo strtolower($appointment['status']); ?>">
                                                <?php echo htmlspecialchars($appointment['status']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
                
                <!-- Payments Tab -->
                <div id="payments" class="tab-content">
                    <?php if(empty($studentDetails['payments'])): ?>
                        <p>No payment records found for this student.</p>
                    <?php else: ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Amount</th>
                                    <th>Course</th>
                                    <th>Payment Method</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
    <?php foreach($studentDetails['payments'] as $payment): ?>
        <tr>
            <td><?php echo date('M j, Y', strtotime($payment['payment_date'])); ?></td>
            <td>KSh <?php echo number_format($payment['amount'], 2); ?></td>
            <td><?php echo htmlspecialchars($payment['course_name']); ?></td>
            <td><?php echo !empty($payment['payment_method']) ? htmlspecialchars($payment['payment_method']) : 'N/A'; ?></td>
            <td>
                <span class="status status-<?php echo strtolower($payment['status']); ?>">
                    <?php echo htmlspecialchars($payment['status']); ?>
                </span>
            </td>
        </tr>
    <?php endforeach; ?>
</tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Footer -->
    <footer>
        <div class="footer-content">
            <div class="footer-section">
                <h4>About Us</h4>
                <p>Asap Driving School is committed to providing quality driving education to help create safe and responsible drivers.</p>
                <p><i class="fas fa-award"></i> Certified by NTSA</p>
                <p><i class="fas fa-calendar-alt"></i> Operating since 2010</p>
            </div>
            <div class="footer-section">
                <h4>Quick Links</h4>
                <div class="footer-links">
                    <a href="index.php"><i class="fas fa-home"></i> Home</a>
                    <a href="about.php"><i class="fas fa-info-circle"></i> About</a>
                    <a href="courses.php"><i class="fas fa-book"></i> Courses</a>
                    <a href="appointment.php"><i class="fas fa-calendar-check"></i> Book Appointment</a>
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
                    <a href="https://www.facebook.com/kiarie03" target="_blank"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://twitter.com/volatile_3" target="_blank"><i class="fab fa-twitter"></i></a>
                    <a href="https://www.instagram.com/kiarie_03" target="_blank"><i class="fab fa-instagram"></i></a>
                    <a href="https://www.linkedin.com/in/kiarie_03" target="_blank"><i class="fab fa-linkedin-in"></i></a>
                </div>
            </div>
        </div>
        <div class="copyright">
            <p>&copy; <?php echo date('Y'); ?> Asap Driving School. All Rights Reserved.</p>
        </div>
    </footer>

    <script>
        // Function to close modal
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
            // Remove the view parameter from URL
            const url = new URL(window.location.href);
            url.searchParams.delete('view');
            window.history.replaceState({}, '', url);
        }

        // Function to handle tab switching
        function openTab(evt, tabName) {
            const tabContents = document.getElementsByClassName("tab-content");
            for (let i = 0; i < tabContents.length; i++) {
                tabContents[i].classList.remove("active");
            }

            const tabs = document.getElementsByClassName("tab");
            for (let i = 0; i < tabs.length; i++) {
                tabs[i].classList.remove("active");
            }

            document.getElementById(tabName).classList.add("active");
            evt.currentTarget.classList.add("active");
        }

        // Auto-show modal if view parameter is present
        window.onload = function() {
            const urlParams = new URLSearchParams(window.location.search);
            if(urlParams.has('view')) {
                document.getElementById('studentModal').style.display = 'flex';
            }
            
            // Animate progress bar
            const progressFill = document.querySelector('.progress-fill');
            if(progressFill) {
                setTimeout(() => {
                    progressFill.style.width = progressFill.style.width;
                }, 100);
            }
        };
    </script>
</body>
</html>