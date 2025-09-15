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
    <title>Home | Asap Driving School</title>
    <meta name="description" content="Learn at a Professional driving school - certified instructors and well-maintained vehicles for driving lessons.">
    <meta name="keywords" content="driving school, Nairobi, Langata, Kenya, driving lessons, driving license">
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
        
        /* Hero Section */
        .hero {
            background-image: linear-gradient(rgba(0,0,0,0.6), rgba(0,0,0,0.6)), url('/Asap/assets/img/car-2.png');
            background-size: cover;
            background-position: center;
            color: var(--secondary);
            padding: 8rem 5%;
            text-align: center;
        }
        
        .hero h1 {
            font-size: 3rem;
            margin-bottom: 1.5rem;
            text-shadow: 0 2px 4px rgba(0,0,0,0.5);
        }
        
        .hero p {
            font-size: 1.3rem;
            max-width: 700px;
            margin: 0 auto 2rem;
            text-shadow: 0 1px 3px rgba(0,0,0,0.5);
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
        }
        
        .btn:hover {
            background-color: #218838;
            transform: translateY(-3px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        
        /* Features Section */
        .features {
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
        
        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
            margin-top: 3rem;
        }
        
        .feature-card {
            background: var(--secondary);
            padding: 2rem;
            border-radius: 8px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        
        .feature-card:hover {
            transform: translateY(-10px);
        }
        
        .feature-icon {
            font-size: 2.5rem;
            color: var(--primary);
            margin-bottom: 1.5rem;
        }
        
        .feature-card h3 {
            margin-bottom: 1rem;
            color: var(--dark);
        }
        
        /* About Section */
        .about {
            padding: 5rem 5%;
            background-color: #f9f9f9;
        }
        
        .about-container {
            display: flex;
            flex-wrap: wrap;
            gap: 3rem;
            align-items: center;
        }
        
        .about-image {
            flex: 1;
            min-width: 300px;
            border-radius: 8px;
            overflow: hidden;
        }
        
        .about-image img {
            width: 100%;
            height: auto;
            display: block;
        }
        
        .about-content {
            flex: 1;
            min-width: 300px;
        }
        
        .about-content h2 {
            font-size: 2.2rem;
            color: var(--dark);
            margin-bottom: 1.5rem;
        }
        
        .about-content p {
            margin-bottom: 1.5rem;
            color: #555;
        }
        
        .about-list {
            margin-bottom: 2rem;
        }
        
        .about-list li {
            margin-bottom: 0.8rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .about-list i {
            color: var(--primary);
        }
        
        /* Instructors Section */
        .instructors {
            padding: 5rem 5%;
            text-align: center;
        }
        
        .instructors-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
            margin-top: 3rem;
        }
        
        .instructor-card {
            background: var(--secondary);
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        
        .instructor-card:hover {
            transform: translateY(-10px);
        }
        
        .instructor-img {
            height: 250px;
            overflow: hidden;
        }
        
        .instructor-img img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.5s;
        }
        
        .instructor-card:hover .instructor-img img {
            transform: scale(1.1);
        }
        
        .instructor-info {
            padding: 1.5rem;
        }
        
        .instructor-info h3 {
            margin-bottom: 0.5rem;
            color: var(--dark);
        }
        
        .instructor-info p {
            color: var(--primary);
            font-weight: 500;
            margin-bottom: 1rem;
        }
        
        /* Call to Action */
        .cta {
            background-image: linear-gradient(rgba(0,0,0,0.7), rgba(0,0,0,0.7)), url('img/car-1.png');
            background-size: cover;
            background-position: center;
            color: var(--secondary);
            padding: 5rem 5%;
            text-align: center;
        }
        
        .cta h2 {
            font-size: 2.5rem;
            margin-bottom: 1.5rem;
        }
        
        .cta p {
            font-size: 1.2rem;
            max-width: 700px;
            margin: 0 auto 2rem;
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
            
            .hero {
                padding: 6rem 1rem;
            }
            
            .hero h1 {
                font-size: 2.2rem;
            }
            
            .about-container {
                flex-direction: column;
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
            <a href="index.php" class="active">Home</a>
            <a href="about.php">About</a>
            <a href="courses.php">Courses</a>
            <a href="appointment.php">Appointment</a>
            <a href="contact.php">Contact</a>
            <?php if($loggedIn): ?>
                <a href="dashboard.php">Dashboard</a>
            <?php else: ?>
                <a href="login.php">Login</a>
            <?php endif; ?>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero">
        <h1>Learn at a Professional Driving School </h1>
        <p>Learn to drive with our certified instructors using our well-maintained vehicles. Get your license on the first try!</p>
        <a href="<?php echo $loggedIn ? 'appointment.php' : 'login.php'; ?>" class="btn">Book a Lesson</a>
    </section>

    <!-- Features Section -->
    <section class="features">
        <div class="section-title">
            <h2>Why Choose Asap Driving School</h2>
            <p>We offer the best driving education in Nairobi with our professional instructors and dedicated secretary</p>
        </div>
        <div class="features-grid">
            <div class="feature-card">
                <div class="feature-icon">
                    <i class="fas fa-car"></i>
                </div>
                <h3>Modern Vehicles</h3>
                <p>Learn with our well-maintained, dual-control vehicles perfect for beginners and advanced drivers</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">
                    <i class="fas fa-user-tie"></i>
                </div>
                <h3>Certified Instructors</h3>
                <p>Our professional instructors have over 10 years combined experience in driver education</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">
                    <i class="fas fa-certificate"></i>
                </div>
                <h3>High Pass Rate</h3>
                <p>95% of our students pass their driving test on the first attempt with our proven methods</p>
            </div>
        </div>
    </section>

    <!-- About Section -->
    <section class="about">
        <div class="about-container">
            <div class="about-image">
                <img src="/Asap/assets/img/about.png" alt="About Asap Driving School">
            </div>
            <div class="about-content">
                <h2>About Our Driving School</h2>
                <p>Asap Driving School has been serving the Langata community since 2015, providing quality driving education to students of all ages and skill levels.</p>
                <ul class="about-list">
                    <li><i class="fas fa-check"></i> Certified Instructors</li>
                    <li><i class="fas fa-check"></i> Well-maintained Vehicles</li>
                    <li><i class="fas fa-check"></i> Dedicated Secretary for Support</li>
                    <li><i class="fas fa-check"></i> Flexible Scheduling (8AM-4PM)</li>
                    <li><i class="fas fa-check"></i> NTSA Approved Curriculum</li>
                </ul>
                <a href="about.php" class="btn">Learn More</a>
            </div>
        </div>
    </section>

    <!-- Instructors Section -->
    <section class="instructors">
        <div class="section-title">
            <h2>Meet Our Staff</h2>
            <p>Our team of professional instructors will guide you through every step of your driving journey</p>
        </div>
        <div class="instructors-grid">
            <div class="instructor-card">
                <div class="instructor-img">
                    <img src="/asap/assets/img/profiles/john-kamau.jpeg" alt="Instructor John">
                </div>
                <div class="instructor-info">
                    <h3>John Kamau</h3>
                    <p>Senior Instructor</p>
                    <p>10+ years experience</p>
                </div>
            </div>
            <div class="instructor-card">
                <div class="instructor-img">
                    <img src="/Asap/assets/img/profiles/sarah-chao.png" alt="Instructor Sarah">
                </div>
                <div class="instructor-info">
                    <h3>Sarah Chao</h3>
                    <p>Defensive Driving Expert</p>
                    <p>7+ years experience</p>
                </div>
            </div>
            <div class="instructor-card">
                <div class="instructor-img">
                    <img src="/Asap/assets/img/profiles/grace-wabosha.png" alt="Instructor David">
                </div>
                <div class="instructor-info">
                    <h3>David Ochieng</h3>
                    <p>Beginner Specialist</p>
                    <p>8+ years experience</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Call to Action -->
    <section class="cta">
        <h2>Ready to Start Your Driving Journey?</h2>
        <p>Join hundreds of satisfied students who got their license with Asap Driving School in Langata</p>
        <a href="<?php echo $loggedIn ? 'appointment.php' : 'login.php'; ?>" class="btn">Book Your First Lesson</a>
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
                <p>Affordable pricings</p>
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