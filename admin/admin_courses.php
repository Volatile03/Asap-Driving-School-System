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

// Handle form submissions
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Add new course
    if(isset($_POST['add_course'])) {
        $name = $_POST['name'];
        $description = $_POST['description'];
        $price = $_POST['price'];
        $duration = $_POST['duration'];
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        
        try {
            $stmt = $conn->prepare("INSERT INTO courses (name, description, price, duration_months, is_active) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$name, $description, $price, $duration, $isActive]);
            $success = "Course added successfully!";
        } catch(PDOException $e) {
            $error = "Error adding course: " . $e->getMessage();
        }
    }
    
    // Update course
    if(isset($_POST['update_course'])) {
        $id = $_POST['course_id'];
        $name = $_POST['name'];
        $description = $_POST['description'];
        $price = $_POST['price'];
        $duration = $_POST['duration'];
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        
        try {
            $stmt = $conn->prepare("UPDATE courses SET name = ?, description = ?, price = ?, duration_months = ?, is_active = ? WHERE id = ?");
            $stmt->execute([$name, $description, $price, $duration, $isActive, $id]);
            $success = "Course updated successfully!";
        } catch(PDOException $e) {
            $error = "Error updating course: " . $e->getMessage();
        }
    }
    
    // Delete course
    if(isset($_POST['delete_course'])) {
        $id = $_POST['course_id'];
        
        try {
            $stmt = $conn->prepare("DELETE FROM courses WHERE id = ?");
            $stmt->execute([$id]);
            $success = "Course deleted successfully!";
        } catch(PDOException $e) {
            $error = "Error deleting course: " . $e->getMessage();
        }
    }
}

// Get all courses
try {
    $stmt = $conn->prepare("SELECT * FROM courses ORDER BY is_active DESC, name ASC");
    $stmt->execute();
    $courses = $stmt->fetchAll();
} catch(PDOException $e) {
    $courses = [];
    $error = "Error fetching courses: " . $e->getMessage();
}

// Get course details for editing
$editCourse = null;
if(isset($_GET['edit'])) {
    try {
        $stmt = $conn->prepare("SELECT * FROM courses WHERE id = ?");
        $stmt->execute([$_GET['edit']]);
        $editCourse = $stmt->fetch();
        
        if(!$editCourse) {
            $error = "Course not found";
        }
    } catch(PDOException $e) {
        $error = "Error fetching course details: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Courses | Asap Driving School</title>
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
            table {
                display: block;
                overflow-x: auto;
            }
        }
    </style>
</head>
<body>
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
                <h1>Manage Courses</h1>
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

            <!-- Tabs -->
            <div class="tabs">
                <div class="tab active" onclick="openTab(event, 'courses-list')">All Courses</div>
                <div class="tab" onclick="openTab(event, 'add-course')"><?php echo $editCourse ? 'Edit Course' : 'Add Course'; ?></div>
            </div>

            <!-- Courses List Tab -->
            <div id="courses-list" class="tab-content active">
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Description</th>
                                <th>Price (KSh)</th>
                                <th>Duration (hrs)</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($courses)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center;">No courses found</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach($courses as $course): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($course['name']); ?></td>
                                        <td><?php echo htmlspecialchars(substr($course['description'], 0, 50)); ?><?php echo strlen($course['description']) > 50 ? '...' : ''; ?></td>
                                        <td><?php echo number_format($course['price'], 2); ?></td>
                                        <td><?php echo $course['duration_months']; ?> month<?php echo $course['duration_months'] != 1 ? 's' : ''; ?></td>
                                        <td>
                                            <span class="status <?php echo $course['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                                <?php echo $course['is_active'] ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </td>
                                        <td>
    <?php 
    if($course['duration_months'] >= 1) {
        echo $course['duration_months'] . ' month' . ($course['duration_months'] != 1 ? 's' : '');
    } else {
        echo ceil($course['duration_months'] * 4) . ' week' . (ceil($course['duration_months'] * 4) != 1 ? 's' : '');
    }
    ?>
</td>
                                        <td>
                                            <a href="admin_courses.php?edit=<?php echo $course['id']; ?>" class="btn btn-sm">Edit</a>
                                            <form method="POST" style="display: inline-block;" onsubmit="return confirm('Are you sure you want to delete this course?');">
                                                <input type="hidden" name="course_id" value="<?php echo $course['id']; ?>">
                                                <button type="submit" name="delete_course" class="btn btn-sm btn-outline">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Add/Edit Course Tab -->
            <div id="add-course" class="tab-content">
                <div class="form-container">
                    <h3 class="form-title"><?php echo $editCourse ? 'Edit Course' : 'Add New Course'; ?></h3>
                    <form method="POST">
                        <?php if($editCourse): ?>
                            <input type="hidden" name="course_id" value="<?php echo $editCourse['id']; ?>">
                        <?php endif; ?>
                        
                        <div class="form-group">
                            <label for="name">Course Name</label>
                            <input type="text" id="name" name="name" required value="<?php echo $editCourse ? htmlspecialchars($editCourse['name']) : ''; ?>">
                        </div>
                        <div class="form-group">
                            <label for="description">Description</label>
                            <textarea id="description" name="description" required><?php echo $editCourse ? htmlspecialchars($editCourse['description']) : ''; ?></textarea>
                        </div>
                        <div class="form-group">
                            <label for="price">Price (KSh)</label>
                            <input type="number" id="price" name="price" min="0" step="100" required value="<?php echo $editCourse ? $editCourse['price'] : ''; ?>">
                        </div>
                        <div class="form-group">
    <label for="duration">Duration (months)</label>
    <input type="number" id="duration" name="duration" min="1" max="12" required 
           value="<?php echo $editCourse ? $editCourse['duration_months'] : ''; ?>">
</div>
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="is_active" <?php echo ($editCourse && $editCourse['is_active']) || !$editCourse ? 'checked' : ''; ?>> Active Course
                            </label>
                        </div>
                        <button type="submit" name="<?php echo $editCourse ? 'update_course' : 'add_course'; ?>" class="btn">
                            <?php echo $editCourse ? 'Update Course' : 'Add Course'; ?>
                        </button>
                        <?php if($editCourse): ?>
                            <a href="admin_courses.php" class="btn btn-outline">Cancel</a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Tab functionality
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
        document.querySelector('form').addEventListener('submit', function(e) {
    const months = parseInt(document.getElementById('duration').value);
    if(months < 1 || months > 12) {
        alert('Duration must be between 1 and 12 months');
        e.preventDefault();
    }
});
        // If editing a course, switch to the edit tab
        <?php if($editCourse): ?>
            window.addEventListener('load', function() {
                document.querySelector('.tab:nth-child(2)').click();
            });
        <?php endif; ?>
    </script>
</body>
</html>