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

// Handle payment confirmation
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['confirm_payment'])) {
    $paymentId = $_POST['payment_id'];
    
    try {
        $stmt = $conn->prepare("UPDATE payments SET status = 'confirmed', verified_by = ?, verified_at = NOW() WHERE id = ?");
        $stmt->execute([$adminId, $paymentId]);
        
        // Update appointment payment status
        $stmt = $conn->prepare("
            UPDATE appointments a
            JOIN payments p ON a.id = p.appointment_id
            SET a.payment_status = 'paid'
            WHERE p.id = ?
        ");
        $stmt->execute([$paymentId]);
        
        $success = "Payment confirmed successfully!";
    } catch(PDOException $e) {
        $error = "Error confirming payment: " . $e->getMessage();
    }
}

// Handle payment rejection
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['reject_payment'])) {
    $paymentId = $_POST['payment_id'];
    $rejectionReason = $_POST['rejection_reason'];
    
    try {
        $stmt = $conn->prepare("UPDATE payments SET status = 'failed', rejection_reason = ?, verified_by = ?, verified_at = NOW() WHERE id = ?");
        $stmt->execute([$rejectionReason, $adminId, $paymentId]);
        
        $success = "Payment rejected successfully!";
    } catch(PDOException $e) {
        $error = "Error rejecting payment: " . $e->getMessage();
    }
}

// Handle payment search/filter
$search = isset($_GET['search']) ? $_GET['search'] : '';
$statusFilter = isset($_GET['status']) ? $_GET['status'] : 'all';
$methodFilter = isset($_GET['method']) ? $_GET['method'] : 'all';
$dateFrom = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$dateTo = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$courseFilter = isset($_GET['course']) ? $_GET['course'] : 'all';

// Build query for payments
$query = "
    SELECT p.*, 
           CONCAT(u.first_name, ' ', u.last_name) as student_name, 
           u.phone as student_phone,
           u.email as student_email,
           a.course_id, 
           c.name as course_name,
           c.price as course_price,
           a.appointment_date,
           a.appointment_time,
           ua.first_name as admin_first_name,
           ua.last_name as admin_last_name
    FROM payments p
    JOIN users u ON p.user_id = u.id
    JOIN appointments a ON p.appointment_id = a.id
    JOIN courses c ON a.course_id = c.id
    LEFT JOIN admins ad ON p.verified_by = ad.id
    LEFT JOIN users ua ON ad.user_id = ua.id
";

$params = [];
$conditions = [];

if(!empty($search)) {
    $conditions[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR p.transaction_code LIKE ? OR u.phone LIKE ? OR u.email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if($statusFilter != 'all') {
    $conditions[] = "p.status = ?";
    $params[] = $statusFilter;
}

if($methodFilter != 'all') {
    $conditions[] = "p.method = ?";
    $params[] = $methodFilter;
}

if($courseFilter != 'all') {
    $conditions[] = "a.course_id = ?";
    $params[] = $courseFilter;
}

if(!empty($dateFrom)) {
    $conditions[] = "p.payment_date >= ?";
    $params[] = $dateFrom;
}

if(!empty($dateTo)) {
    $conditions[] = "p.payment_date <= ?";
    $params[] = $dateTo . ' 23:59:59';
}

if(!empty($conditions)) {
    $query .= " WHERE " . implode(" AND ", $conditions);
}

$query .= " ORDER BY p.payment_date DESC";

// Get payment records
try {
    $stmt = $conn->prepare($query);
    $stmt->execute($params);
    $payments = $stmt->fetchAll();
} catch(PDOException $e) {
    $payments = [];
    $error = "Error fetching payments: " . $e->getMessage();
    error_log("Admin payments error: " . $e->getMessage());
}

// Get all courses for filter dropdown
try {
    $courseStmt = $conn->prepare("SELECT id, name FROM courses WHERE is_active = 1 ORDER BY name");
    $courseStmt->execute();
    $courses = $courseStmt->fetchAll();
} catch(PDOException $e) {
    $courses = [];
    $error = "Error fetching courses: " . $e->getMessage();
}

// Get payment statistics
try {
    // Total payments
    $stmt = $conn->prepare("SELECT COUNT(*) as count, SUM(amount) as total FROM payments");
    $stmt->execute();
    $paymentStats = $stmt->fetch();
    
    // Confirmed payments
    $stmt = $conn->prepare("SELECT COUNT(*) as count, SUM(amount) as total FROM payments WHERE status = 'confirmed'");
    $stmt->execute();
    $confirmedStats = $stmt->fetch();
    
    // Pending payments
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM payments WHERE status = 'pending'");
    $stmt->execute();
    $pendingStats = $stmt->fetch();
    
    // Failed payments
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM payments WHERE status = 'failed'");
    $stmt->execute();
    $failedStats = $stmt->fetch();
} catch(PDOException $e) {
    $error = "Error fetching payment statistics: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payments Management | Asap Driving School</title>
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
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: var(--secondary);
            padding: 1.5rem;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .stat-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .stat-card h3 {
            color: #666;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .stat-icon {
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
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: var(--dark);
        }
        
        .stat-text {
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
        
        .status-failed {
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
        
        .form-row {
            display: flex;
            gap: 1rem;
        }
        
        .form-row .form-group {
            flex: 1;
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
            transition: all 0.3s;
            cursor: pointer;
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
            max-width: 600px;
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
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            table {
                display: block;
                overflow-x: auto;
            }
            
            .form-row {
                flex-direction: column;
                gap: 0;
            }
        }
        
        /* Payment Details Styles */
        .payment-details {
            background-color: #f8f9fa;
            padding: 1rem;
            border-radius: 4px;
            margin-top: 1rem;
        }
        
        .detail-row {
            display: flex;
            margin-bottom: 0.5rem;
        }
        
        .detail-label {
            font-weight: bold;
            min-width: 150px;
        }
        
        .detail-value {
            flex: 1;
        }
        
        .payment-actions {
            display: flex;
            gap: 0.5rem;
            margin-top: 1rem;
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
                <a href="admin_payments.php" class="active"><i class="fas fa-credit-card"></i> Payments</a>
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
                <h1>Payments Management</h1>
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

            <!-- Payment Statistics -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-card-header">
                        <h3>Total Payments</h3>
                        <div class="stat-icon">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?php echo $paymentStats['count']; ?></div>
                    <div class="stat-text">KSh <?php echo number_format($paymentStats['total'], 2); ?></div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-card-header">
                        <h3>Confirmed Payments</h3>
                        <div class="stat-icon">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?php echo $confirmedStats['count']; ?></div>
                    <div class="stat-text">KSh <?php echo number_format($confirmedStats['total'], 2); ?></div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-card-header">
                        <h3>Pending Payments</h3>
                        <div class="stat-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?php echo $pendingStats['count']; ?></div>
                    <div class="stat-text">Waiting for confirmation</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-card-header">
                        <h3>Failed Payments</h3>
                        <div class="stat-icon">
                            <i class="fas fa-times-circle"></i>
                        </div>
                    </div>
                    <div class="stat-number"><?php echo $failedStats['count']; ?></div>
                    <div class="stat-text">Require attention</div>
                </div>
            </div>

            <!-- Search and Filter Form -->
            <div class="form-container">
                <h3 class="form-title">Search & Filter Payments</h3>
                <form method="GET" action="admin_payments.php">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="search">Search</label>
                            <input type="text" id="search" name="search" placeholder="Student name, phone, email or transaction code" value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        <div class="form-group">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="all" <?php echo $statusFilter == 'all' ? 'selected' : ''; ?>>All Statuses</option>
                                <option value="pending" <?php echo $statusFilter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="confirmed" <?php echo $statusFilter == 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                                <option value="failed" <?php echo $statusFilter == 'failed' ? 'selected' : ''; ?>>Failed</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="course">Course</label>
                            <select id="course" name="course">
                                <option value="all" <?php echo $courseFilter == 'all' ? 'selected' : ''; ?>>All Courses</option>
                                <?php foreach($courses as $course): ?>
                                    <option value="<?php echo $course['id']; ?>" <?php echo $courseFilter == $course['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($course['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="method">Payment Method</label>
                            <select id="method" name="method">
                                <option value="all" <?php echo $methodFilter == 'all' ? 'selected' : ''; ?>>All Methods</option>
                                <option value="mpesa" <?php echo $methodFilter == 'mpesa' ? 'selected' : ''; ?>>M-Pesa</option>
                                <option value="card" <?php echo $methodFilter == 'card' ? 'selected' : ''; ?>>Card</option>
                                <option value="bank" <?php echo $methodFilter == 'bank' ? 'selected' : ''; ?>>Bank Transfer</option>
                                <option value="cash" <?php echo $methodFilter == 'cash' ? 'selected' : ''; ?>>Cash</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="date_from">Date From</label>
                            <input type="date" id="date_from" name="date_from" value="<?php echo htmlspecialchars($dateFrom); ?>">
                        </div>
                        <div class="form-group">
                            <label for="date_to">Date To</label>
                            <input type="date" id="date_to" name="date_to" value="<?php echo htmlspecialchars($dateTo); ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <button type="submit" class="btn">Apply Filters</button>
                        <a href="admin_payments.php" class="btn btn-outline">Reset Filters</a>
                    </div>
                </form>
            </div>

            <!-- Payments Table -->
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Course</th>
                            <th>Amount</th>
                            <th>Date</th>
                            <th>Method</th>
                            <th>Transaction Code</th>
                            <th>Status</th>
                            <th>Verified By</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($payments)): ?>
                            <tr>
                                <td colspan="9" style="text-align: center;">No payments found</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach($payments as $payment): ?>
                                <tr>
                                    <td>
                                        <div><strong><?php echo htmlspecialchars($payment['student_name']); ?></strong></div>
                                        <div style="font-size: 0.8rem; color: #666;"><?php echo htmlspecialchars($payment['student_phone']); ?></div>
                                        <div style="font-size: 0.8rem; color: #666;"><?php echo htmlspecialchars($payment['student_email']); ?></div>
                                    </td>
                                    <td><?php echo htmlspecialchars($payment['course_name']); ?></td>
                                    <td>KSh <?php echo number_format($payment['amount'], 2); ?></td>
                                    <td>
                                        <div><?php echo date('M j, Y', strtotime($payment['payment_date'])); ?></div>
                                        <div style="font-size: 0.8rem; color: #666;"><?php echo date('h:i A', strtotime($payment['payment_date'])); ?></div>
                                    </td>
                                    <td><?php echo ucfirst($payment['method']); ?></td>
                                    <td><?php echo htmlspecialchars($payment['transaction_code']); ?></td>
                                    <td>
                                        <span class="status status-<?php echo strtolower($payment['status']); ?>">
                                            <?php echo ucfirst($payment['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if($payment['status'] == 'confirmed' && !empty($payment['admin_first_name'])): ?>
                                            <?php echo htmlspecialchars($payment['admin_first_name'] . ' ' . $payment['admin_last_name']); ?>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if($payment['status'] == 'pending'): ?>
                                            <button class="btn btn-sm" onclick="openConfirmModal(<?php echo $payment['id']; ?>, '<?php echo htmlspecialchars($payment['student_name']); ?>', '<?php echo number_format($payment['amount'], 2); ?>')">
                                                Confirm
                                            </button>
                                            <button class="btn btn-sm btn-outline" onclick="openRejectModal(<?php echo $payment['id']; ?>, '<?php echo htmlspecialchars($payment['student_name']); ?>')">
                                                Reject
                                            </button>
                                        <?php else: ?>
                                            <a href="admin_payment_details.php?id=<?php echo $payment['id']; ?>" class="btn btn-sm btn-outline">Details</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Confirm Payment Modal -->
    <div id="confirmModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Confirm Payment</h3>
                <button class="close-modal" onclick="closeModal('confirmModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" id="confirmForm">
                    <input type="hidden" name="payment_id" id="modalPaymentId">
                    <div class="form-group">
                        <label>Student</label>
                        <p id="modalPaymentStudent"></p>
                    </div>
                    <div class="form-group">
                        <label>Amount</label>
                        <p id="modalPaymentAmount"></p>
                    </div>
                    <button type="submit" name="confirm_payment" class="btn">Confirm Payment</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Reject Payment Modal -->
    <div id="rejectModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Reject Payment</h3>
                <button class="close-modal" onclick="closeModal('rejectModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" id="rejectForm">
                    <input type="hidden" name="payment_id" id="rejectPaymentId">
                                        <div class="form-group">
                        <label>Student</label>
                        <p id="rejectPaymentStudent"></p>
                    </div>
                    <div class="form-group">
                        <label for="rejection_reason">Reason for Rejection</label>
                        <textarea id="rejection_reason" name="rejection_reason" rows="4" required placeholder="Please provide a reason for rejecting this payment"></textarea>
                    </div>
                    <button type="submit" name="reject_payment" class="btn btn-outline" style="background-color: #dc3545; color: white;">Reject Payment</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer>
        <div class="footer-content">
            <div class="footer-section">
                <h4>About Asap Driving School</h4>
                <p>Your trusted partner in quality driving education. We are committed to providing the best training for safe and confident drivers.</p>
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
                <h4>Our Courses</h4>
                <div class="footer-links">
                    <a href="courses.php">Beginner Driving Course</a>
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
            <p>&copy; <?php echo date('Y'); ?> Asap Driving School. All rights reserved.</p>
        </div>
    </footer>

    <script>
        // Modal functions
        function openConfirmModal(paymentId, studentName, amount) {
            document.getElementById('modalPaymentId').value = paymentId;
            document.getElementById('modalPaymentStudent').textContent = studentName;
            document.getElementById('modalPaymentAmount').textContent = 'KSh ' + amount;
            document.getElementById('confirmModal').style.display = 'flex';
        }
        
        function openRejectModal(paymentId, studentName) {
            document.getElementById('rejectPaymentId').value = paymentId;
            document.getElementById('rejectPaymentStudent').textContent = studentName;
            document.getElementById('rejectModal').style.display = 'flex';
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
        
        // Form validation
        document.getElementById('rejectForm').addEventListener('submit', function(e) {
            const reason = document.getElementById('rejection_reason').value.trim();
            if (!reason) {
                e.preventDefault();
                alert('Please provide a reason for rejecting this payment.');
                document.getElementById('rejection_reason').focus();
            }
        });
    </script>
</body>
</html>