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

// Date range for reports (default to current month)
$startDate = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$endDate = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-t');

try {
    // Course enrollment statistics
    $stmt = $conn->prepare("
    SELECT c.id, c.name, COUNT(DISTINCT a.id) as enrollments, 
           SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) as completed,
           SUM(CASE WHEN a.status = 'confirmed' THEN 1 ELSE 0 END) as upcoming,
           SUM(CASE WHEN a.status = 'pending' THEN 1 ELSE 0 END) as pending,
           SUM(CASE WHEN p.status = 'confirmed' THEN p.amount ELSE 0 END) as revenue,
           COALESCE(AVG(pu.progress_percentage), AVG(a.progress)) as avg_progress
    FROM courses c
    LEFT JOIN appointments a ON c.id = a.course_id
    LEFT JOIN payments p ON a.id = p.appointment_id
    LEFT JOIN progress_updates pu ON a.id = pu.appointment_id
    WHERE a.appointment_date BETWEEN ? AND ?
    GROUP BY c.id, c.name
    ORDER BY enrollments DESC
");
    $stmt->execute([$startDate, $endDate]);
    $courseStats = $stmt->fetchAll();

    // Revenue by month (for chart) 
    $stmt = $conn->prepare("
        SELECT DATE_FORMAT(p.payment_date, '%Y-%m') as month, 
               SUM(p.amount) as revenue
        FROM payments p
        WHERE p.status = 'confirmed' AND p.payment_date BETWEEN ? AND ?
        GROUP BY DATE_FORMAT(p.payment_date, '%Y-%m')
        ORDER BY month
    ");
    $currentYearStart = date('Y-01-01');
    $currentYearEnd = date('Y-12-31');
    $stmt->execute([$currentYearStart, $currentYearEnd]);
    $monthlyRevenue = $stmt->fetchAll();

    // Instructor performance 
    $stmt = $conn->prepare("
    SELECT i.id, CONCAT(u.first_name, ' ', u.last_name) as name, 
           COUNT(DISTINCT a.id) as lessons, 
           SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) as completed,
           COALESCE(AVG(pu.progress_percentage), AVG(a.progress)) as avg_progress,
           COUNT(DISTINCT a.user_id) as students,
           COUNT(DISTINCT pu.id) as progress_updates
    FROM instructors i
    JOIN users u ON i.user_id = u.id
    LEFT JOIN appointments a ON i.id = a.instructor_id
    LEFT JOIN progress_updates pu ON a.id = pu.appointment_id AND pu.instructor_id = i.id
    WHERE a.appointment_date BETWEEN ? AND ?
    GROUP BY i.id, u.first_name, u.last_name
    ORDER BY lessons DESC
");
    $stmt->execute([$startDate, $endDate]);
    $instructorStats = $stmt->fetchAll();

    // Student progress 
$stmt = $conn->prepare("
SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) as name, 
       COUNT(DISTINCT a.id) as lessons, 
       SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) as completed,
       COALESCE(AVG(pu.progress_percentage), AVG(a.progress)) as avg_progress,
       SUM(CASE WHEN p.status = 'confirmed' THEN p.amount ELSE 0 END) as paid
FROM users u
LEFT JOIN appointments a ON u.id = a.user_id
LEFT JOIN payments p ON a.id = p.appointment_id
LEFT JOIN progress_updates pu ON a.id = pu.appointment_id
WHERE u.role = 'student' AND a.appointment_date BETWEEN ? AND ?
GROUP BY u.id, u.first_name, u.last_name
ORDER BY completed DESC
LIMIT 20
");
    $stmt->execute([$startDate, $endDate]);
    $studentStats = $stmt->fetchAll();

    // Payment methods 
    $stmt = $conn->prepare("
        SELECT method, COUNT(*) as count, SUM(amount) as total
        FROM payments
        WHERE status = 'confirmed' AND payment_date BETWEEN ? AND ?
        GROUP BY method
    ");
    $stmt->execute([$startDate, $endDate]);
    $paymentMethods = $stmt->fetchAll();

    // Get payment statistics for the dashboard cards
    $stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_count,
            SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed_count,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_count,
            SUM(CASE WHEN status = 'confirmed' THEN amount ELSE 0 END) as total_revenue
        FROM payments 
        WHERE payment_date BETWEEN ? AND ?
    ");
    $stmt->execute([$startDate, $endDate]);
    $paymentStats = $stmt->fetch();

} catch(PDOException $e) {
    $error = "Error generating reports: " . $e->getMessage();
    error_log("Reports error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports | Asap Driving School</title>
    <link rel="icon" href="/Asap/assets/img/icons/logo.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/chart.js@3.7.1/dist/chart.min.css">
    <style>
        /* Main theme variables */
        :root {
            --primary: #28a745;
            --secondary: #ffffff;
            --dark: #343a40;
            --light: #f8f9fa;
            --success: #28a745;
            --info: #17a2b8;
            --warning: #ffc107;
            --danger: #dc3545;
        }
        
        /* Base styles  */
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
        
        /* Header styles  */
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
        
        /* Navigation  */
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
        
        /* Dashboard Layout  */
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
            font-size: 1.8rem;
        }
        
        /* Report */
        .card {
            background: var(--secondary);
            border-radius: 8px;
            padding: 1.5rem;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #eee;
        }
        
        .card-header h2 {
            color: var(--dark);
            font-size: 1.3rem;
        }
        
        .date-filter {
            display: flex;
            gap: 1rem;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .date-filter label {
            font-weight: 500;
            color: var(--dark);
        }
        
        .date-filter input {
            padding: 0.5rem;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: var(--secondary);
            padding: 1.5rem;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .stat-card h3 {
            font-size: 0.9rem;
            color: #666;
            margin-bottom: 0.5rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: var(--primary);
        }
        
        .stat-text {
            color: #666;
            font-size: 0.9rem;
        }
        
        .chart-container {
            height: 400px;
            margin-bottom: 2rem;
        }
        
        /* Tables  */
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
        
        /* Status badges  */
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
        
        /* Buttons  */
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
        
        /* Progress bars  */
        .progress-container {
            width: 100%;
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
        }
        
        /* Alerts  */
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
        
        /* Footer  */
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
        
        /* Responsive adjustments  */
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
            
            .social-links {
                justify-content: center;
                margin-top: 1rem;
            }
            
            .nav-links {
                gap: 1rem;
                flex-wrap: wrap;
                justify-content: center;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .date-filter {
                flex-direction: column;
                align-items: flex-start;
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
                <a href="admin_reports.php" class="active"><i class="fas fa-chart-bar"></i> Reports</a>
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
                <h1>Reports & Analytics</h1>
                <div>
                    <span>Welcome, <?php echo htmlspecialchars($adminName); ?></span>
                </div>
            </div>

            <?php if(isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>

            <!-- Date Filter Card -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-calendar-alt"></i> Date Range Filter</h2>
                </div>
                <form method="GET" action="admin_reports.php">
                    <div class="date-filter">
                        <div>
                            <label for="start_date">Start Date:</label>
                            <input type="date" id="start_date" name="start_date" value="<?php echo $startDate; ?>" max="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div>
                            <label for="end_date">End Date:</label>
                            <input type="date" id="end_date" name="end_date" value="<?php echo $endDate; ?>" max="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <button type="submit" class="btn"><i class="fas fa-filter"></i> Apply Filter</button>
                        <a href="admin_reports.php" class="btn btn-outline"><i class="fas fa-sync-alt"></i> Reset</a>
                    </div>
                </form>
            </div>

            <!-- Summary Stats Card -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-chart-pie"></i> Key Metrics</h2>
                    <span>Showing data from <?php echo date('M j, Y', strtotime($startDate)); ?> to <?php echo date('M j, Y', strtotime($endDate)); ?></span>
                </div>
                
                <div class="stats-grid">
                    <div class="stat-card">
                        <h3>Total Revenue</h3>
                        <?php 
                            $totalRevenue = $paymentStats['total_revenue'] ?? 0;
                        ?>
                        <div class="stat-number">KSh <?php echo number_format($totalRevenue, 2); ?></div>
                        <div class="stat-text">From all confirmed payments</div>
                    </div>
                    
                    <div class="stat-card">
                        <h3>Total Payments</h3>
                        <div class="stat-number"><?php echo $paymentStats['total_count'] ?? 0; ?></div>
                        <div class="stat-text">Payment transactions</div>
                    </div>
                    
                    <div class="stat-card">
                        <h3>Confirmed Payments</h3>
                        <div class="stat-number"><?php echo $paymentStats['confirmed_count'] ?? 0; ?></div>
                        <div class="stat-text">Successfully processed</div>
                    </div>
                    
                    <div class="stat-card">
                        <h3>Pending Payments</h3>
                        <div class="stat-number"><?php echo $paymentStats['pending_count'] ?? 0; ?></div>
                        <div class="stat-text">Awaiting confirmation</div>
                    </div>
                </div>
            </div>

            <!-- Revenue Chart Card -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-chart-line"></i> Monthly Revenue</h2>
                    <span>Annual overview for <?php echo date('Y'); ?></span>
                </div>
                <div class="chart-container">
                    <canvas id="revenueChart"></canvas>
                </div>
            </div>

            <!-- Course Performance Card -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-book"></i> Course Performance</h2>
                    <a href="admin_courses.php" class="btn btn-sm"><i class="fas fa-list"></i> View All Courses</a>
                </div>
                
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Course</th>
                                <th>Enrollments</th>
                                <th>Completed</th>
                                <th>Upcoming</th>
                                <th>Pending</th>
                                <th>Revenue</th>
                                <th>Completion Rate</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($courseStats)): ?>
                                <tr>
                                    <td colspan="7" style="text-align: center;">No course data available</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach($courseStats as $course): ?>
                                    <tr>
                                        <td>
                                            <a href="admin_courses.php?course_id=<?php echo $course['id']; ?>" style="color: var(--primary);">
                                                <i class="fas fa-book-open"></i> <?php echo htmlspecialchars($course['name']); ?>
                                            </a>
                                        </td>
                                        <td><?php echo $course['enrollments']; ?></td>
                                        <td><?php echo $course['completed']; ?></td>
                                        <td><?php echo $course['upcoming']; ?></td>
                                        <td><?php echo $course['pending']; ?></td>
                                        <td>KSh <?php echo number_format($course['revenue'] ?? 0, 2); ?></td>
                                        <td>
                                            <?php 
                                                $completionRate = $course['enrollments'] > 0 
                                                    ? ($course['completed'] / $course['enrollments']) * 100 
                                                    : 0;
                                            ?>
                                            <div style="display: flex; align-items: center; gap: 0.5rem;">
                                                <span><?php echo round($completionRate, 1); ?>%</span>
                                                <div class="progress-bar">
                                                    <div class="progress-fill" style="width: <?php echo $completionRate; ?>%"></div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Instructor Performance Card -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-chalkboard-teacher"></i> Instructor Performance</h2>
                    <a href="admin_instructors.php" class="btn btn-sm"><i class="fas fa-list"></i> View All Instructors</a>
                </div>
                
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Instructor</th>
                                <th>Lessons</th>
                                <th>Completed</th>
                                <th>Students</th>
                                <th>Avg Progress</th>
                                <th>Completion Rate</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($instructorStats)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center;">No instructor data available</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach($instructorStats as $instructor): ?>
                                    <tr>
                                        <td>
                                            <a href="admin_instructors.php?instructor_id=<?php echo $instructor['id']; ?>" style="color: var(--primary);">
                                                <i class="fas fa-user-tie"></i> <?php echo htmlspecialchars($instructor['name']); ?>
                                            </a>
                                        </td>
                                        <td><?php echo $instructor['lessons']; ?></td>
                                        <td><?php echo $instructor['completed']; ?></td>
                                        <td><?php echo $instructor['students']; ?></td>
                                        <td><?php echo round($instructor['avg_progress'] ?? 0, 1); ?>%</td>
                                        <td>
                                            <?php 
                                                $completionRate = $instructor['lessons'] > 0 
                                                    ? ($instructor['completed'] / $instructor['lessons']) * 100 
                                                    : 0;
                                            ?>
                                            <div style="display: flex; align-items: center; gap: 0.5rem;">
                                                <span><?php echo round($completionRate, 1); ?>%</span>
                                                <div class="progress-bar">
                                                    <div class="progress-fill" style="width: <?php echo $completionRate; ?>%"></div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Top Students Card -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-user-graduate"></i> Top Students</h2>
                    <a href="admin_students.php" class="btn btn-sm"><i class="fas fa-list"></i> View All Students</a>
                </div>
                
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Lessons</th>
                                <th>Completed</th>
                                <th>Avg Progress</th>
                                <th>Amount Paid</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($studentStats)): ?>
                                <tr>
                                    <td colspan="5" style="text-align: center;">No student data available</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach($studentStats as $student): ?>
                                    <tr>
                                        <td>
                                            <a href="admin_students.php?student_id=<?php echo $student['id']; ?>" style="color: var(--primary);">
                                                <i class="fas fa-user"></i> <?php echo htmlspecialchars($student['name']); ?>
                                            </a>
                                        </td>
                                        <td><?php echo $student['lessons']; ?></td>
                                        <td><?php echo $student['completed']; ?></td>
                                        <td><?php echo round($student['avg_progress'] ?? 0, 1); ?>%</td>
                                        <td>KSh <?php echo number_format($student['paid'] ?? 0, 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Payment Methods Card -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-money-bill-wave"></i> Payment Methods</h2>
                    <a href="admin_payments.php" class="btn btn-sm"><i class="fas fa-list"></i> View All Payments</a>
                </div>
                
                <div class="chart-container" style="height: 300px;">
                    <canvas id="paymentMethodsChart"></canvas>
                </div>
                
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Payment Method</th>
                                <th>Transactions</th>
                                <th>Total Amount</th>
                                <th>Percentage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($paymentMethods)): ?>
                                <tr>
                                    <td colspan="4" style="text-align: center;">No payment data available</td>
                                </tr>
                            <?php else: ?>
                                <?php 
                                    $totalPayments = array_sum(array_column($paymentMethods, 'count'));
                                    $totalAmount = array_sum(array_column($paymentMethods, 'total'));
                                ?>
                                <?php foreach($paymentMethods as $method): ?>
                                    <tr>
                                        <td><?php echo ucfirst($method['method']); ?></td>
                                        <td><?php echo $method['count']; ?></td>
                                        <td>KSh <?php echo number_format($method['total'], 2); ?></td>
                                        <td>
                                            <?php 
                                                $percentage = $totalAmount > 0 ? ($method['total'] / $totalAmount) * 100 : 0;
                                            ?>
                                            <div style="display: flex; align-items: center; gap: 0.5rem;">
                                                <span><?php echo round($percentage, 1); ?>%</span>
                                                <div class="progress-bar">
                                                    <div class="progress-fill" style="width: <?php echo $percentage; ?>%"></div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer>
        <div class="footer-content">
            <div class="footer-section">
                <h4>About Us</h4>
                <p>Asap Driving School is committed to providing quality driver education that empowers students to become safe and responsible drivers.</p>
                <div class="social-icons">
                    <a href="https://www.facebook.com/kiarie03" target="_blank" title="Facebook"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://twitter.com/volatile_3" target="_blank" title="Twitter"><i class="fab fa-twitter"></i></a>
                    <a href="https://www.instagram.com/kiarie_03" target="_blank" title="Instagram"><i class="fab fa-instagram"></i></a>
                    <a href="https://www.linkedin.com/in/kiarie_03" target="_blank" title="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
                    <a href="https://wa.me/254791532156" target="_blank" title="WhatsApp"><i class="fab fa-whatsapp"></i></a>
                </div>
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
                <h4>Contact Info</h4>
                <p><i class="fas fa-map-marker-alt"></i> Langata, Nairobi County, Kenya</p>
                <p><i class="fas fa-phone-alt"></i> +254 791 532 156</p>
                <p><i class="fas fa-envelope"></i> kvolatile2@gmail.com</p>
                <p><i class="fas fa-clock"></i> Mon-Fri: 8:00 AM - 4:00 PM</p>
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
        </div>
        
        <div class="copyright">
            &copy; <?php echo date('Y'); ?> Asap Driving School. All rights reserved.
        </div>
    </footer>

    <!-- JavaScript for Charts -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.7.1/dist/chart.min.js"></script>
    <script>
        // Revenue Chart
        const revenueCtx = document.getElementById('revenueChart').getContext('2d');
        const revenueChart = new Chart(revenueCtx, {
            type: 'bar',
            data: {
                labels: [
                    <?php 
                    $months = [];
                    foreach($monthlyRevenue as $revenue) {
                        $months[] = "'" . date('M Y', strtotime($revenue['month'] . '-01')) . "'";
                    }
                    echo implode(', ', $months);
                    ?>
                ],
                datasets: [{
                    label: 'Monthly Revenue (KSh)',
                    data: [
                        <?php 
                        $amounts = [];
                        foreach($monthlyRevenue as $revenue) {
                            $amounts[] = $revenue['revenue'];
                        }
                        echo implode(', ', $amounts);
                        ?>
                    ],
                    backgroundColor: 'rgba(40, 167, 69, 0.7)',
                    borderColor: 'rgba(40, 167, 69, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return 'KSh ' + value.toLocaleString();
                            }
                        }
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return 'Revenue: KSh ' + context.raw.toLocaleString();
                            }
                        }
                    }
                }
            }
        });

        // Payment Methods Chart
        const paymentMethodsCtx = document.getElementById('paymentMethodsChart').getContext('2d');
        const paymentMethodsChart = new Chart(paymentMethodsCtx, {
            type: 'doughnut',
            data: {
                labels: [
                    <?php 
                    $methods = [];
                    foreach($paymentMethods as $method) {
                        $methods[] = "'" . ucfirst($method['method']) . "'";
                    }
                    echo implode(', ', $methods);
                    ?>
                ],
                datasets: [{
                    data: [
                        <?php 
                        $methodCounts = [];
                        foreach($paymentMethods as $method) {
                            $methodCounts[] = $method['count'];
                        }
                        echo implode(', ', $methodCounts);
                        ?>
                    ],
                    backgroundColor: [
                        'rgba(40, 167, 69, 0.7)',
                        'rgba(23, 162, 184, 0.7)',
                        'rgba(255, 193, 7, 0.7)',
                        'rgba(108, 117, 125, 0.7)'
                    ],
                    borderColor: [
                        'rgba(40, 167, 69, 1)',
                        'rgba(23, 162, 184, 1)',
                        'rgba(255, 193, 7, 1)',
                        'rgba(108, 117, 125, 1)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'right',
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const label = context.label || '';
                                const value = context.raw || 0;
                                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                const percentage = Math.round((value / total) * 100);
                                return `${label}: ${value} (${percentage}%)`;
                            }
                        }
                    }
                }
            }
        });
    </script>
</body>
</html>