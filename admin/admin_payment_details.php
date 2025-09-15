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

// Get payment ID from URL
if(!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: admin_payments.php");
    exit();
}

$paymentId = $_GET['id'];

// Fetch payment details
try {
    $stmt = $conn->prepare("
        SELECT p.*, 
               CONCAT(u.first_name, ' ', u.last_name) as student_name,
               u.email as student_email,
               u.phone as student_phone,
               a.course_id, 
               a.appointment_date,
               a.appointment_time,
               c.name as course_name,
               c.price as course_price,
               CONCAT(ua.first_name, ' ', ua.last_name) as admin_name,
               p.verified_at
        FROM payments p
        JOIN users u ON p.user_id = u.id
        JOIN appointments a ON p.appointment_id = a.id
        JOIN courses c ON a.course_id = c.id
        LEFT JOIN admins ad ON p.verified_by = ad.id
        LEFT JOIN users ua ON ad.user_id = ua.id
        WHERE p.id = ?
    ");
    $stmt->execute([$paymentId]);
    $payment = $stmt->fetch();
    
    if(!$payment) {
        header("Location: admin_payments.php");
        exit();
    }
} catch(PDOException $e) {
    $error = "Error fetching payment details: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Details | Asap Driving School</title>
    <link rel="icon" href="/Asap/assets/img/icons/logo.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Reuse the same styles from admin_payments.php */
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
        
        /* Payment Details Card */
        .details-card {
            background: var(--secondary);
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            padding: 2rem;
            margin-bottom: 2rem;
        }
        
        .details-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #eee;
        }
        
        .details-header h2 {
            color: var(--dark);
        }
        
        .status {
            display: inline-block;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 500;
        }
        
        .status-confirmed {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .status-failed {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
        }
        
        .detail-group {
            margin-bottom: 1.5rem;
        }
        
        .detail-group h3 {
            color: #666;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 0.5rem;
        }
        
        .detail-group p {
            font-size: 1.1rem;
            color: var(--dark);
        }
        
        .detail-group .amount {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--primary);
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
        
        .btn-outline {
            background-color: transparent;
            border: 1px solid var(--primary);
            color: var(--primary);
        }
        
        .btn-outline:hover {
            background-color: var(--primary);
            color: var(--secondary);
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
            
            .details-grid {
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
                <h1>Payment Details</h1>
                <div>
                    <a href="admin_payments.php" class="btn btn-outline">Back to Payments</a>
                </div>
            </div>

            <?php if(isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>

            <!-- Payment Details Card -->
            <div class="details-card">
                <div class="details-header">
                    <h2>Payment #<?php echo $payment['id']; ?></h2>
                    <span class="status status-<?php echo strtolower($payment['status']); ?>">
                        <?php echo ucfirst($payment['status']); ?>
                    </span>
                </div>
                
                <div class="details-grid">
                    <div>
                        <div class="detail-group">
                            <h3>Student Information</h3>
                            <p><?php echo htmlspecialchars($payment['student_name']); ?></p>
                            <p><?php echo htmlspecialchars($payment['student_email']); ?></p>
                            <p><?php echo htmlspecialchars($payment['student_phone']); ?></p>
                        </div>
                        
                        <div class="detail-group">
                            <h3>Course Information</h3>
                            <p><?php echo htmlspecialchars($payment['course_name']); ?></p>
                            <p>Course Price: KSh <?php echo number_format($payment['course_price'], 2); ?></p>
                        </div>
                        
                        <div class="detail-group">
                            <h3>Appointment Details</h3>
                            <p><?php echo date('F j, Y', strtotime($payment['appointment_date'])); ?></p>
                            <p><?php echo date('g:i A', strtotime($payment['appointment_time'])); ?></p>
                        </div>
                    </div>
                    
                    <div>
                        <div class="detail-group">
                            <h3>Payment Amount</h3>
                            <p class="amount">KSh <?php echo number_format($payment['amount'], 2); ?></p>
                        </div>
                        
                        <div class="detail-group">
                            <h3>Payment Method</h3>
                            <p><?php echo ucfirst($payment['method']); ?></p>
                        </div><?php if(!empty($payment['transaction_code'])): ?>
<div class="detail-group">
    <h3>Transaction Code</h3>
    <p><?php echo htmlspecialchars($payment['transaction_code']); ?></p>
</div>
<?php endif; ?>
                        
                        <div class="detail-group">
                            <h3>Transaction Code</h3>
                            <p><?php echo htmlspecialchars($payment['transaction_code']); ?></p>
                        </div>
                        
                        <div class="detail-group">
                            <h3>Payment Date</h3>
                            <p><?php echo date('F j, Y g:i A', strtotime($payment['payment_date'])); ?></p>
                        </div>
                        
                        <?php if($payment['status'] == 'confirmed'): ?>
                            <div class="detail-group">
                                <h3>Verified By</h3>
                                <p><?php echo htmlspecialchars($payment['admin_name']); ?></p>
                                <p><?php echo date('F j, Y g:i A', strtotime($payment['verified_at'])); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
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
        </div>
        <div class="copyright">
            &copy; <?php echo date('Y'); ?> Asap Driving School. All Rights Reserved.
        </div>
    </footer>
</body>
</html>