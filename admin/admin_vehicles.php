<?php
session_start();
require_once 'db_connection.php';
require_once 'auth.php';
verifyAdmin();

// Check if user is logged in and is an admin
if(!isset($_SESSION['admin_id'])) {
    header("Location: admin.php");
    exit();
}

// Get admin information
$adminId = $_SESSION['admin_id'];
$adminName = $_SESSION['admin_name'];
$isSuperAdmin = $_SESSION['is_super_admin'];

// Handle vehicle actions
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    if(isset($_POST['add_vehicle'])) {
        $name = $_POST['make'];
        $type = $_POST['vehicle_type'];
        $model = $_POST['model'];
        $license_plate = $_POST['license_plate'];
        $year = $_POST['year'];
        
        try {
            $stmt = $conn->prepare("INSERT INTO vehicles (make, vehicle_type, model, license_plate, year) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$make, $vehicle_type, $model, $license_plate, $year]);
            $success = "Vehicle added successfully!";
        } catch(PDOException $e) {
            $error = "Error adding vehicle: " . $e->getMessage();
        }
    }
    
    if(isset($_POST['update_vehicle'])) {
        $vehicle_id = $_POST['vehicle_id'];
        $make = $_POST['make'];
        $vehicle_type = $_POST['vehicle_type'];
        $model = $_POST['model'];
        $license_plate = $_POST['license_plate'];
        $year = $_POST['year'];
        $status = $_POST['status'];
        
        try {
            $stmt = $conn->prepare("UPDATE vehicles SET make = ?, vehicle_type = ?, model = ?, license_plate = ?, year = ?, status = ? WHERE id = ?");
            $stmt->execute([$make, $vehicle_type, $model, $license_plate, $year, $status, $vehicle_id]);
            $success = "Vehicle updated successfully!";
        } catch(PDOException $e) {
            $error = "Error updating vehicle: " . $e->getMessage();
        }
    }
    
    if(isset($_POST['delete_vehicle'])) {
        $vehicle_id = $_POST['vehicle_id'];
        
        try {
           $stmt = $conn->prepare("DELETE FROM vehicles WHERE vehicle_id = ?");
            $stmt->execute([$vehicle_id]);
            $success = "Vehicle deleted successfully!";
        } catch(PDOException $e) {
            $error = "Error deleting vehicle: " . $e->getMessage();
        }
    }
    
    if(isset($_POST['assign_vehicle'])) {
        $vehicle_id = $_POST['vehicle_id'];
        $instructor_id = $_POST['instructor_id'];
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
        
        try {
            // Start transaction
            $conn->beginTransaction();
            
            // Update vehicle status
            $stmt = $conn->prepare("UPDATE vehicles SET status = 'assigned' WHERE id = ?");
            $stmt->execute([$vehicle_id]);
            
            // Create assignment
            $stmt = $conn->prepare("INSERT INTO vehicle_assignments (vehicle_id, instructor_id, assignment_type, start_date, end_date) VALUES (?, ?, 'instructor', ?, ?)");
            $stmt->execute([$vehicle_id, $instructor_id, $start_date, $end_date]);
            
            $conn->commit();
            $success = "Vehicle assigned to instructor successfully!";
        } catch(PDOException $e) {
            $conn->rollBack();
            $error = "Error assigning vehicle: " . $e->getMessage();
        }
    }
    
    if(isset($_POST['unassign_vehicle'])) {
        $assignment_id = $_POST['assignment_id'];
        
        try {
            // Start transaction
            $conn->beginTransaction();
            
            // Get vehicle ID from assignment
            $stmt = $conn->prepare("SELECT vehicle_id FROM vehicle_assignments WHERE id = ?");
            $stmt->execute([$assignment_id]);
            $assignment = $stmt->fetch();
            
            if($assignment) {
                // Update vehicle status to available
                $stmt = $conn->prepare("UPDATE vehicles SET status = 'available' WHERE id = ?");
                $stmt->execute([$assignment['vehicle_id']]);
                
                // Update assignment status to completed
                $stmt = $conn->prepare("UPDATE vehicle_assignments SET status = 'completed', end_date = CURDATE() WHERE id = ?");
                $stmt->execute([$assignment_id]);
            }
            
            $conn->commit();
            $success = "Vehicle unassigned successfully!";
        } catch(PDOException $e) {
            $conn->rollBack();
            $error = "Error unassigning vehicle: " . $e->getMessage();
        }
    }
}

// Get all vehicles
try {
    $stmt = $conn->prepare("SELECT * FROM vehicles ORDER BY status, make, model");
    $stmt->execute();
    $vehicles = $stmt->fetchAll();
} catch(PDOException $e) {
    $vehicles = [];
    $vehiclesError = "Error fetching vehicles: " . $e->getMessage();
    error_log("Vehicle fetch error: " . $e->getMessage());
}

// Get all instructors for assignment
try {
    $stmt = $conn->prepare("SELECT i.id, u.first_name, u.last_name FROM instructors i JOIN users u ON i.user_id = u.id WHERE u.is_active = 1 ORDER BY u.first_name, u.last_name");
    $stmt->execute();
    $instructors = $stmt->fetchAll();
} catch(PDOException $e) {
    $instructors = [];
    $instructorsError = "Error fetching instructors: " . $e->getMessage();
}

// Get vehicle assignments
try {
    $stmt = $conn->prepare("
    SELECT va.*, v.make as vehicle_make, v.model, v.license_plate, 
           CONCAT(u.first_name, ' ', u.last_name) as instructor_name
    FROM vehicle_assignments va
    JOIN vehicles v ON va.vehicle_id = v.id
    LEFT JOIN instructors i ON va.instructor_id = i.id
    LEFT JOIN users u ON i.user_id = u.id
    WHERE va.status = 'active'
    ORDER BY va.start_date DESC
");
    $stmt->execute();
    $assignments = $stmt->fetchAll();
} catch(PDOException $e) {
    $assignments = [];
    $assignmentsError = "Error fetching assignments: " . $e->getMessage();
    error_log("Assignment fetch error: " . $e->getMessage()); // Add this
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vehicle Management | Asap Driving School</title>
    <link rel="icon" href="/Asap/assets/img/icons/logo.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Same styles as admin_dashboard.php */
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
        
        .user-profile {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .user-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background-color: var(--primary);
            color: var(--secondary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            font-weight: bold;
        }
        
        .user-info h3 {
            margin-bottom: 0.2rem;
        }
        
        .user-info p {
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
        
        .status-available {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status-assigned {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .status-maintenance {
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
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        
        .modal-content {
            background: white;
            width: 90%;
            max-width: 500px;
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
            
            .dashboard-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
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
            <a href="admin_dashboard.php">Dashboard</a>
        </div>
    </nav>

    <!-- Dashboard Content -->
    <div class="dashboard">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-menu">
                <a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Overview</a>
                <a href="admin_students.php"><i class="fas fa-users"></i> Students</a>
                <a href="admin_instructors.php"><i class="fas fa-chalkboard-teacher"></i> Instructors</a>
                <a href="admin_courses.php"><i class="fas fa-book"></i> Courses</a>
                <a href="admin_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a>
                <a href="admin_payments.php"><i class="fas fa-credit-card"></i> Payments</a>
                <a href="admin_reports.php"><i class="fas fa-chart-bar"></i> Reports</a>
                <a href="admin_vehicles.php" class="active"><i class="fas fa-car"></i> Vehicles</a>
                <a href="admin_settings.php"><i class="fas fa-cog"></i> Settings</a>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <div class="dashboard-header">
                <h1>Vehicle Management</h1>
                <div class="user-profile">
                    <div class="user-avatar"><?php echo strtoupper(substr($adminName, 0, 1)); ?></div>
                    <div class="user-info">
                        <h3><?php echo htmlspecialchars($adminName); ?></h3>
                        <p><?php echo $isSuperAdmin ? 'Super Admin' : 'Admin'; ?></p>
                    </div>
                </div>
            </div>

            <?php if(isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if(isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>

            <!-- Add Vehicle Form -->
            <div class="form-container">
                <h3 class="form-title">Add New Vehicle</h3>
                <form method="POST">
                    <div class="form-group">
                        <label for="name">Vehicle make</label>
                        <input type="text" id="name" name="name" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="type">Transmission Type</label>
                        <select id="type" make="type" required>
                            <option value="">Select Type</option>
                            <option value="manual">Manual</option>
                            <option value="automatic">Automatic</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="model">Model</label>
                        <input type="text" id="model" name="model" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="license_plate">License Plate</label>
                        <input type="text" id="license_plate" name="license_plate" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="year">Year</label>
                        <input type="number" id="year" name="year" min="2000" max="2025" value="2025" required>
                    </div>
                    
                    <button type="submit" name="add_vehicle" class="btn">Add Vehicle</button>
                </form>
            </div>
            
            <!-- Vehicles List -->
            <h3>Available Vehicles</h3>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Make</th>
                            <th>Vehice Type</th>
                            <th>Model</th>
                            <th>License Plate</th>
                            <th>Year</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($vehicles)): ?>
                            <tr>
                                <td colspan="7" style="text-align: center;">No vehicles found</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach($vehicles as $vehicle): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($vehicle['make']); ?></td>
                                <td><?php echo ucfirst($vehicle['vehicle_type']); ?></td>
                                <td><?php echo htmlspecialchars($vehicle['model']); ?></td>
                                <td><?php echo htmlspecialchars($vehicle['license_plate']); ?></td>
                                <td><?php echo $vehicle['year']; ?></td>
                                <td>
                                    <span class="status status-<?php echo $vehicle['status']; ?>">
                                        <?php echo ucfirst($vehicle['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <button class="btn btn-sm" onclick="openEditModal(<?php echo $vehicle['id']; ?>, '<?php echo htmlspecialchars($vehicle['make']); ?>', '<?php echo $vehicle['vehicle_type']; ?>', '<?php echo htmlspecialchars($vehicle['model']); ?>', '<?php echo htmlspecialchars($vehicle['license_plate']); ?>', <?php echo $vehicle['year']; ?>, '<?php echo $vehicle['status']; ?>')">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="vehicle_id" value="<?php echo $vehicle['id']; ?>">
                                        <button type="submit" name="delete_vehicle" class="btn btn-outline btn-sm" onclick="return confirm('Are you sure you want to delete this vehicle?')">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </form>
                                    <?php if($vehicle['status'] == 'available'): ?>
                                        <button class="btn btn-sm" onclick="openAssignModal(<?php echo $vehicle['id']; ?>, '<?php echo htmlspecialchars($vehicle['make']); ?>')">
                                            <i class="fas fa-user-plus"></i> Assign
                                        </button>                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Active Assignments -->
            <h3>Active Vehicle Assignments</h3>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Vehicle</th>
                            <th>Instructor</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($assignments)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center;">No active assignments found</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach($assignments as $assignment): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($assignment['vehicle_make']); ?> (<?php echo htmlspecialchars($assignment['license_plate']); ?>)</td>
                                <td><?php echo htmlspecialchars($assignment['instructor_name']); ?></td>
                                <td><?php echo date('M j, Y', strtotime($assignment['start_date'])); ?></td>
                                <td><?php echo $assignment['end_date'] ? date('M j, Y', strtotime($assignment['end_date'])) : 'No end date'; ?></td>
                                <td>
                                    <span class="status status-<?php echo $assignment['status']; ?>">
                                        <?php echo ucfirst($assignment['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="assignment_id" value="<?php echo $assignment['id']; ?>">
                                        <button type="submit" name="unassign_vehicle" class="btn btn-outline btn-sm" onclick="return confirm('Are you sure you want to unassign this vehicle?')">
                                            <i class="fas fa-user-minus"></i> Unassign
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Edit Vehicle Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Edit Vehicle</h3>
                <button class="close-modal" onclick="closeModal('editModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" id="editForm">
                    <input type="hidden" name="vehicle_id" id="edit_vehicle_id">
                    <input type="hidden" name="update_vehicle" value="1">
                    
                    <div class="form-group">
                        <label for="edit_name">Vehicle make</label>
                        <input type="text" id="edit_name" name="name" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="edit_type">Transmission Type</label>
                        <select id="edit_type" name="type" required>
                            <option value="">Select Type</option>
                            <option value="manual">Manual</option>
                            <option value="automatic">Automatic</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="edit_model">Model</label>
                        <input type="text" id="edit_model" name="model" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="edit_license_plate">License Plate</label>
                        <input type="text" id="edit_license_plate" name="license_plate" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="edit_year">Year</label>
                        <input type="number" id="edit_year" name="year" min="2000" max="2025" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="edit_status">Status</label>
                        <select id="edit_status" name="status" required>
                            <option value="available">Available</option>
                            <option value="assigned">Assigned</option>
                            <option value="maintenance">Maintenance</option>
                        </select>
                    </div>
                    
                    <button type="submit" class="btn">Update Vehicle</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Assign Vehicle Modal -->
    <div id="assignModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Assign Vehicle</h3>
                <button class="close-modal" onclick="closeModal('assignModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" id="assignForm">
                    <input type="hidden" name="vehicle_id" id="assign_vehicle_id">
                    <input type="hidden" name="assign_vehicle" value="1">
                    
                    <div class="form-group">
                        <label for="assign_vehicle_name">Vehicle</label>
                        <input type="text" id="assign_vehicle_name" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label for="instructor_id">Assign to Instructor</label>
                        <select id="instructor_id" name="instructor_id" required>
                            <option value="">Select Instructor</option>
                            <?php foreach($instructors as $instructor): ?>
                                <option value="<?php echo $instructor['id']; ?>">
                                    <?php echo htmlspecialchars($instructor['first_name'] . ' ' . $instructor['last_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="start_date">Start Date</label>
                        <input type="date" id="start_date" name="start_date" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="end_date">End Date </label>
                        <input type="date" id="end_date" name="end_date">
                    </div>
                    
                    <button type="submit" class="btn">Assign Vehicle</button>
                </form>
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
            <p>&copy; 2025 Asap Driving School. All rights reserved.</p>
        </div>
    </footer>

    <script>
        // Modal functions
        function openEditModal(id, make, vehicle_type, model, licensePlate, year, status) {
            document.getElementById('edit_vehicle_id').value = id;
            document.getElementById('edit_make').value = make;
            document.getElementById('edit_type').value = type;
            document.getElementById('edit_model').value = model;
            document.getElementById('edit_license_plate').value = licensePlate;
            document.getElementById('edit_year').value = year;
            document.getElementById('edit_status').value = status;
            
            document.getElementById('editModal').style.display = 'flex';
        }
        
        function openAssignModal(id, name) {
            document.getElementById('assign_vehicle_id').value = id;
            document.getElementById('assign_vehicle_name').value = name;
            
            // Set default start date to today
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('start_date').value = today;
            
            document.getElementById('assignModal').style.display = 'flex';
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
    </script>
</body>
</html>