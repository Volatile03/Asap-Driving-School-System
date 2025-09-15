<?php
session_start();
require_once 'db_connection.php';

// Check if user is logged in
$loggedIn = isset($_SESSION['user_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Courses | Asap Driving School</title>
    <link rel="icon" href="/Asap/assets/img/icons/logo.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Same CSS as in index.php */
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
            background-image: linear-gradient(rgba(0,0,0,0.6), rgba(0,0,0,0.6)), url('/Asap/assets/img/classroom.png');
            background-size: cover;
            background-position: center;
            color: var(--secondary);
            padding: 8rem 5%;
            text-align: center;
        }
        
        .page-header h1 {
            font-size: 3rem;
            margin-bottom: 1.5rem;
            text-shadow: 0 2px 4px rgba(0,0,0,0.5);
        }
        
        .breadcrumb {
            display: flex;
            justify-content: center;
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .breadcrumb-item {
            margin: 0 0.5rem;
        }
        
        .breadcrumb-item a {
            color: var(--secondary);
            text-decoration: none;
        }
        
        .breadcrumb-item.active {
            color: var(--primary);
        }
        
        .breadcrumb-item:not(:last-child)::after {
            content: "/";
            margin-left: 1rem;
            color: var(--secondary);
        }
        
        /* Courses Section */
        .courses {
            padding: 5rem 5%;
            text-align: center;
        }
        
        .section-title {
            margin-bottom: 3rem;
        }
        
        .section-title h2 {
            font-size: 2.2rem;
            color: var(--dark);
            margin-bottom: 1rem;
        }
        
        .section-title p {
            color: #666;
            max-width: 700px;
            margin: 0 auto;
        }
        
        .courses-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
            margin-top: 3rem;
        }
        
        .course-card {
            background: var(--secondary);
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        
        .course-card:hover {
            transform: translateY(-10px);
        }
        
        .course-img {
            height: 200px;
            overflow: hidden;
        }
        
        .course-img img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.5s;
        }
        
        .course-card:hover .course-img img {
            transform: scale(1.1);
        }
        
        .course-info {
            padding: 1.5rem;
            text-align: left;
        }
        
        .course-price {
            display: inline-block;
            background-color: var(--primary);
            color: var(--secondary);
            padding: 0.3rem 1rem;
            border-radius: 4px;
            font-weight: bold;
            margin-bottom: 1rem;
        }
        
        .course-info h3 {
            margin-bottom: 1rem;
            color: var(--dark);
        }
        
        .course-meta {
            display: flex;
            justify-content: space-between;
            margin-top: 1.5rem;
            color: #666;
        }
        
        .course-meta span {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .course-meta i {
            color: var(--primary);
        }
        
        .btn {
            display: inline-block;
            background-color: var(--primary);
            color: var(--secondary);
            padding: 0.8rem 2rem;
            border-radius: 4px;
            text-decoration: none;
            font-weight: bold;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
            font-size: 1rem;
        }
        
        .btn:hover {
            background-color: #218838;
            transform: translateY(-3px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        
        /* Additional Course Info */
        .course-structure {
            background-color: #f9f9f9;
            padding: 5rem 5%;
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
                padding: 6rem 1rem;
            }
            
            .page-header h1 {
                font-size: 2.2rem;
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
            <a href="courses.php" class="active">Courses</a>
            <a href="appointment.php">Appointment</a>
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
        <h1>Our Driving Courses</h1>
        <ul class="breadcrumb">
            <li class="breadcrumb-item"><a href="index.php">Home</a></li>
            <li class="breadcrumb-item active">Courses</li>
        </ul>
    </section>

    <!-- Courses Section -->
    <section class="courses">
        <div class="section-title">
            <h2>Professional Driving Courses</h2>
            <p>Learn to drive with our certified instructors using our 2 well-maintained vehicles. 3-month program with theory and practical classes.</p>
        </div>
        <div class="courses-grid">
            <div class="course-card">
                <div class="course-img">
                    <img src="/Asap/assets/img/lesson.jpeg" alt="Beginner Driving Course">
                </div>
                <div class="course-info">
                    <span class="course-price">KSh 15,000</span>
                    <h3>Beginner Driving Course</h3>
                    <p>Perfect for first-time drivers. Learn the fundamentals of vehicle control, road rules, and defensive driving techniques.</p>
                    <div class="course-meta">
                        <span><i class="fas fa-signal"></i> Beginner</span>
                        <span><i class="fas fa-calendar-alt"></i> 3 Months</span>
                    </div>
                    <a href="<?php echo $loggedIn ? 'appointment.php' : 'login.php'; ?>" class="btn">Enroll Now</a>
                </div>
            </div>
            <div class="course-card">
                <div class="course-img">
                    <img src="/Asap/assets/img/classroom-2.png" alt="Refresher Course">
                </div>
                <div class="course-info">
                    <span class="course-price">KSh 10,000</span>
                    <h3>Refresher Course</h3>
                    <p>For those who need to brush up on their skills or prepare for the driving test after a long break from driving.</p>
                    <div class="course-meta">
                        <span><i class="fas fa-signal"></i> Intermediate</span>
                        <span><i class="fas fa-calendar-alt"></i> 1 Month</span>
                    </div>
                    <a href="<?php echo $loggedIn ? 'appointment.php' : 'login.php'; ?>" class="btn">Enroll Now</a>
                </div>
            </div>
            <div class="course-card">
                <div class="course-img">
                    <img src="/Asap/assets/img/teacher-1.png" alt="Defensive Driving">
                </div>
                <div class="course-info">
                    <span class="course-price">KSh 20,000</span>
                    <h3>Defensive Driving</h3>
                    <p>Advanced techniques to anticipate hazards and avoid accidents. Ideal for professional drivers and fleet operators.</p>
                    <div class="course-meta">
                        <span><i class="fas fa-signal"></i> Advanced</span>
                        <span><i class="fas fa-calendar-alt"></i> 2 Months</span>
                    </div>
                    <a href="<?php echo $loggedIn ? 'appointment.php' : 'login.php'; ?>" class="btn">Enroll Now</a>
                </div>
            </div>
        </div>
    </section>

    <!-- Course Structure Section -->
    <section class="course-structure">
        <div class="section-title" style="text-align: center;">
            <h2>Course Structure</h2>
            <p>Our comprehensive 3-month program combines theory and practical lessons</p>
        </div>
        <div style="max-width: 800px; margin: 0 auto;">
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; margin-top: 2rem;">
                <div>
                    <h3 style="color: var(--primary); margin-bottom: 1rem;"><i class="fas fa-book" style="margin-right: 0.5rem;"></i> Theory Classes</h3>
                    <ul style="list-style: none;">
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check" style="color: var(--primary); margin-right: 0.5rem;"></i> Traffic rules and regulations</li>
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check" style="color: var(--primary); margin-right: 0.5rem;"></i> Road signs and markings</li>
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check" style="color: var(--primary); margin-right: 0.5rem;"></i> Vehicle maintenance basics</li>
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check" style="color: var(--primary); margin-right: 0.5rem;"></i> Defensive driving principles</li>
                    </ul>
                </div>
                <div>
                    <h3 style="color: var(--primary); margin-bottom: 1rem;"><i class="fas fa-car" style="margin-right: 0.5rem;"></i> Practical Lessons</h3>
                    <ul style="list-style: none;">
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check" style="color: var(--primary); margin-right: 0.5rem;"></i> Vehicle control and handling</li>
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check" style="color: var(--primary); margin-right: 0.5rem;"></i> Parking maneuvers</li>
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check" style="color: var(--primary); margin-right: 0.5rem;"></i> Highway and urban driving</li>
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check" style="color: var(--primary); margin-right: 0.5rem;"></i> Emergency handling</li>
                    </ul>
                </div>
            </div>
            <div style="text-align: center; margin-top: 3rem;">
                <p><strong>Class Schedule:</strong> Monday to Friday, 8:00 AM - 4:00 PM</p>
                <p><strong>Instructors:</strong> 3 certified professionals</p>
                <p><strong>Vehicles:</strong> 2 well-maintained training cars</p>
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
                <p>3 Certified Instructors</p>
                <p>2 Well-maintained Vehicles</p>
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
    </script>
</body>
</html>