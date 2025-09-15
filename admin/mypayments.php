<?php
session_start();
require_once 'db_connection.php';

// Check if user is logged in
if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Get user information
$userId = $_SESSION['user_id'];
$userName = $_SESSION['user_name'];
$userEmail = $_SESSION['user_email'];

// Handle payment search/filter
$statusFilter = isset($_GET['status']) ? $_GET['status'] : 'all';
$methodFilter = isset($_GET['method']) ? $_GET['method'] : 'all';
$dateFrom = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$dateTo = isset($_GET['date_to']) ? $_GET['date_to'] : '';

// Build query for payments
$query = "
    SELECT p.*, 
           c.name as course_name,
           a.appointment_date,
           CONCAT(ua.first_name, ' ', ua.last_name) as admin_name
    FROM payments p
    JOIN appointments a ON p.appointment_id = a.id
    JOIN courses c ON a.course_id = c.id
    LEFT JOIN admins ad ON p.verified_by = ad.id
    LEFT JOIN users ua ON ad.user_id = ua.id
    WHERE p.user_id = ?
";

$params = [$userId];
$conditions = [];

if($statusFilter != 'all') {
    $conditions[] = "p.status = ?";
    $params[] = $statusFilter;
}

if($methodFilter != 'all') {
    $conditions[] = "p.method = ?";
    $params[] = $methodFilter;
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
    $query .= " AND " . implode(" AND ", $conditions);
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
}

// Get payment statistics
try {
    // Total payments
    $stmt = $conn->prepare("SELECT COUNT(*) as count, SUM(amount) as total FROM payments WHERE user_id = ?");
    $stmt->execute([$userId]);
    $paymentStats = $stmt->fetch();
    
    // Confirmed payments
    $stmt = $conn->prepare("SELECT COUNT(*) as count, SUM(amount) as total FROM payments WHERE user_id = ? AND status = 'confirmed'");
    $stmt->execute([$userId]);
    $confirmedStats = $stmt->fetch();
    
    // Pending payments
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM payments WHERE user_id = ? AND status = 'pending'");
    $stmt->execute([$userId]);
    $pendingStats = $stmt->fetch();
    
    // Failed payments
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM payments WHERE user_id = ? AND status = 'failed'");
    $stmt->execute([$userId]);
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
    <title>My Payments | Asap Driving School</title>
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
            
            .form-row {
                flex-direction: column;
                gap: 0;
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
    <a href="dashboard.php">Dashboard</a>
    <a href="myappointments.php" class="active">My Appointments</a> <!-- Change this -->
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
    <a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Overview</a>
    <a href="myappointments.php"><i class="fas fa-calendar"></i> My Appointments</a>
    <a href="mypayments.php" class="active"><i class="fas fa-credit-card"></i> My Payments</a>
    <a href="progress.php"><i class="fas fa-chart-line"></i> Progress</a>
    <a href="messaging.php"><i class="fas fa-envelope"></i> Messages</a>
    <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
    <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
</div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="page-header">
                <h1>My Payments</h1>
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

            <!-- Payment Statistics -->
            <div class="dashboard-cards">
                <div class="card">
                    <div class="card-header">
                        <h3>Total Payments</h3>
                        <div class="card-icon">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                    </div>
                    <div class="card-value"><?php echo $paymentStats['count']; ?></div>
                    <div class="card-text">KSh <?php echo number_format($paymentStats['total'], 2); ?></div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h3>Confirmed Payments</h3>
                        <div class="card-icon">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                    <div class="card-value"><?php echo $confirmedStats['count']; ?></div>
                    <div class="card-text">KSh <?php echo number_format($confirmedStats['total'], 2); ?></div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h3>Pending Payments</h3>
                        <div class="card-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                    </div>
                    <div class="card-value"><?php echo $pendingStats['count']; ?></div>
                    <div class="card-text">Waiting for confirmation</div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h3>Failed Payments</h3>
                        <div class="card-icon">
                            <i class="fas fa-times-circle"></i>
                        </div>
                    </div>
                    <div class="card-value"><?php echo $failedStats['count']; ?></div>
                    <div class="card-text">Require attention</div>
                </div>
            </div>

            <!-- Search and Filter Form -->
            <div class="form-container">
                <h3 class="form-title">Filter Payments</h3>
                <form method="GET" action="payments.php">
                    <div class="form-row">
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
                            <label for="method">Payment Method</label>
                            <select id="method" name="method">
                                <option value="all" <?php echo $methodFilter == 'all' ? 'selected' : ''; ?>>All Methods</option>
                                <option value="mpesa" <?php echo $methodFilter == 'mpesa' ? 'selected' : ''; ?>>M-Pesa</option>
                                <option value="card" <?php echo $methodFilter == 'card' ? 'selected' : ''; ?>>Card</option>
                                <option value="bank" <?php echo $methodFilter == 'bank' ? 'selected' : ''; ?>>Bank Transfer</option>
                                <option value="cash" <?php echo $methodFilter == 'cash' ? 'selected' : ''; ?>>Cash</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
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
                        <a href="payments.php" class="btn btn-outline">Reset Filters</a>
                    </div>
                </form>
            </div>

            <!-- Payments Table -->
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Course</th>
                            <th>Amount</th>
                            <th>Date</th>
                            <th>Method</th>
                            <th>Transaction Code</th>
                            <th>Status</th>
                            <th>Verified By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($payments)): ?>
                            <tr>
                                <td colspan="7" style="text-align: center;">No payments found</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach($payments as $payment): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($payment['course_name']); ?></td>
                                    <td>KSh <?php echo number_format($payment['amount'], 2); ?></td>
                                    <td><?php echo date('M j, Y h:i A', strtotime($payment['payment_date'])); ?></td>
                                    <td><?php echo ucfirst($payment['method']); ?></td>
                                    <td><?php echo htmlspecialchars($payment['transaction_code']); ?></td>
                                    <td>
                                        <span class="status status-<?php echo strtolower($payment['status']); ?>">
                                            <?php echo ucfirst($payment['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if($payment['status'] == 'confirmed' && !empty($payment['admin_name'])): ?>
                                            <?php echo htmlspecialchars($payment['admin_name']); ?>
                                        <?php else: ?>
                                            -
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

    <!-- Footer -->
    <footer>
        <div class="footer-content">
            <div class="footer-section">
                <h4>About Asap Driving School</h4>
                <p>Your trusted partner in comprehensive driver education. We're committed to making you a confident and safe driver.</p>
                <div class="social-icons">
                    <a href="https://www.facebook.com/kiarie03" target="_blank" title="Facebook"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://twitter.com/volatile_3" target="_blank" title="Twitter"><i class="fab fa-twitter"></i></a>
                    <a href="https://www.instagram.com/kiarie_03" target="_blank" title="Instagram"><i class="fab fa-instagram"></i></a>
                    <a href="https://www.linkedin.com/in/kiarie_03" target="_blank" title="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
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
                    <a href="courses.php#beginner">Beginner Driving</a>
                    <a href="courses.php#defensive">Defensive Driving</a>
                    <a href="courses.php#refresher">Refresher Course</a>
                    <a href="courses.php#commercial">Commercial Driving</a>
                    <a href="courses.php#motorcycle">Motorcycle Training</a>
                </div>
            </div>
        </div>
        
        <div class="copyright">
            &copy; <?php echo date('Y'); ?> Asap Driving School. All rights reserved.
        </div>
    </footer>
</body>
</html>