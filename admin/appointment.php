<?php
session_start();
require_once 'db_connection.php';

// Check if user is logged in
$loggedIn = isset($_SESSION['user_id']);

// Redirect to login if not logged in
if (!$loggedIn) {
    header("Location: login.php");
    exit();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $userId = $_SESSION['user_id'];
    $courseId = $_POST['course'];
    $date = $_POST['date'];
    $time = $_POST['time'];
    $message = $_POST['message'];
    $status = 'pending'; // Default status
    
    try {
        // Insert appointment into database
        $stmt = $conn->prepare("INSERT INTO appointments (user_id, course_id, appointment_date, appointment_time, message, status) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $courseId, $date, $time, $message, $status]);
        
        $success = "Appointment booked successfully! Our secretary will confirm within 24 hours.";
    } catch(PDOException $e) {
        $error = "Error booking appointment: " . $e->getMessage();
    }
}

// Get courses for dropdown
try {
    $courses = $conn->query("SELECT * FROM courses WHERE is_active = 1")->fetchAll();
} catch(PDOException $e) {
    $courses = [];
    $coursesError = "Error fetching courses: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Appointment | Asap Driving School</title>
    <meta name="description" content="Book your driving lessons with Asap Driving School in Langata, Nairobi - professional instructors and well-maintained vehicles.">
    <meta name="keywords" content="driving school appointment, book driving lessons, Nairobi driving school, Langata driving lessons">
    <link rel="icon" href="/Asap/assets/img/icons/logo.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #28a745; /* Green */
            --secondary: #ffffff; /* White */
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
        
        /* Page Header */
        .page-header {
            background-image: linear-gradient(rgba(0,0,0,0.6), rgba(0,0,0,0.6)), url('/Asap/assets/img/appointment-1.png');
            background-size: cover;
            background-position: center;
            color: var(--secondary);
            padding: 6rem 5%;
            text-align: center;
            position: relative;
        }
        
        .page-header h1 {
            font-size: 2.5rem;
            margin-bottom: 1.5rem;
            text-shadow: 0 2px 4px rgba(0,0,0,0.5);
        }
        
        .page-header p {
            font-size: 1.2rem;
            max-width: 700px;
            margin: 0 auto;
            text-shadow: 0 1px 3px rgba(0,0,0,0.5);
        }
        
        /* Appointment Section */
        .appointment {
            padding: 4rem 5%;
        }
        
        .appointment-container {
            display: flex;
            flex-wrap: wrap;
            gap: 2rem;
            align-items: center;
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .appointment-image {
            flex: 1;
            min-width: 300px;
            max-width: 500px;
            border-radius: 8px;
            overflow: hidden;
            margin: 0 auto;
        }
        
        .appointment-image img {
            width: 100%;
            height: auto;
            display: block;
        }
        
        .appointment-form {
            flex: 1;
            min-width: 300px;
        }
        
        .appointment-form h2 {
            font-size: 1.8rem;
            color: var(--dark);
            margin-bottom: 1rem;
        }
        
        .appointment-form p {
            margin-bottom: 1.5rem;
            color: #555;
        }
        
        .form-title {
            color: var(--primary);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }
        
        form {
            display: grid;
            gap: 1.5rem;
        }
        
        .form-group {
            display: grid;
            gap: 0.5rem;
        }
        
        label {
            font-weight: 500;
            color: var(--dark);
        }
        
        input, select, textarea {
            padding: 0.8rem;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 1rem;
        }
        
        textarea {
            resize: vertical;
            min-height: 100px;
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
        
        /* Footer */
        footer {
            background-color: var(--dark);
            color: var(--secondary);
            padding: 3rem 5% 0;
        }
        
        .footer-content {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 2rem;
            margin-bottom: 2.5rem;
        }
        
        .footer-section h4 {
            margin-bottom: 1.2rem;
            color: var(--primary);
            font-size: 1.2rem;
        }
        
        .footer-section p {
            margin-bottom: 0.8rem;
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
            margin-top: 1.2rem;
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
            padding: 1.2rem;
            background-color: #222;
            color: var(--secondary);
        }
        
        /* Success/Error Messages */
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
            
            .page-header {
                padding: 4rem 1rem;
            }
            
            .page-header h1 {
                font-size: 2rem;
            }
            
            .page-header p {
                font-size: 1rem;
            }
            
            .appointment-container {
                flex-direction: column;
            }
            
            .appointment-image {
                max-width: 100%;
            }
            
            .footer-content {
                grid-template-columns: 1fr;
                text-align: center;
            }
            
            .social-icons {
                justify-content: center;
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
            <a href="appointment.php" class="active">Appointment</a>
            <a href="contact.php">Contact</a>
            <?php if($loggedIn): ?>
                <a href="dashboard.php">Dashboard</a>
            <?php else: ?>
                <a href="login.php">Login</a>
            <?php endif; ?>
        </div>
    </nav>

    <!-- Page Header -->
    <section class="page-header">
        <h1>Book Your Driving Lesson</h1>
        <p>Schedule your appointment with our professional instructors and well-maintained vehicles</p>
    </section>

    <!-- Appointment Section -->
    <section class="appointment">
        <div class="appointment-container">
            <div class="appointment-image">
                <img src="/Asap/assets/img/class-1.png" alt="Driving Lesson in Progress">
            </div>
            <div class="appointment-form">
                <h6 class="form-title">SCHEDULE APPOINTMENT</h6>
                <h2>Book Your Driving Lesson</h2>
                <p>Enroll for the course you would like by filling out your information given below and our secretary will confirm your appointment within 24 hours.</p>
                
                <?php if(isset($success)): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                <?php endif; ?>
                
                <?php if(isset($error)): ?>
                    <div class="alert alert-error"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <?php if(isset($coursesError)): ?>
                    <div class="alert alert-error"><?php echo $coursesError; ?></div>
                <?php endif; ?>
                
                <form id="appointmentForm" method="POST">
                    <div class="form-group">
                        <label for="course">Course Type</label>
                        <select id="course" name="course" required>
                            <option value="">Select a course</option>
                            <?php foreach ($courses as $course): ?>
                                <option value="<?php echo $course['id']; ?>">
                                    <?php echo htmlspecialchars($course['name']); ?> 
                                    (<?php echo $course['duration_months']; ?> months - KSh <?php echo number_format($course['price'], 2); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="date">Preferred Date</label>
                        <input type="date" id="date" name="date" required min="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="form-group">
                        <label for="time">Preferred Time</label>
                        <input type="time" id="time" name="time" required min="08:00" max="16:00">
                    </div>
                    <div class="form-group">
                        <label for="message">Special Requests</label>
                        <textarea id="message" name="message" placeholder="Any special requests or notes"></textarea>
                    </div>
                    <button type="submit" class="btn">Book Appointment</button>
                </form>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer>
        <div class="footer-content">
            <div class="footer-section">
                <h4>Get In Touch</h4>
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
                    <a href="contact.php">Contact</a>
                </div>
            </div>
            <div class="footer-section">
                <h4>School Info</h4>
                <p>Certified Instructors</p>
                <p>Well-maintained Vehicles</p>
                <p>Dedicated Secretary</p>
                <p>Licensed by NTSA</p>
            </div>
            <div class="footer-section">
                <h4>Connect With Us</h4>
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
            <p>&copy; <span id="year"></span> Asap Driving School. All Rights Reserved.</p>
        </div>
    </footer>

    <!-- Scripts -->
    <script>
        // Update copyright year
        document.getElementById('year').textContent = new Date().getFullYear();
        
        // Form submission handling
        document.getElementById('appointmentForm').addEventListener('submit', function(e) {
            // Validation is handled by HTML5 required attributes
            // Form submission is handled by PHP
        });
    </script>
</body>
</html>