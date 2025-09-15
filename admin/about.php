<?php
session_start();
require_once 'db_connection.php';

// Check if user is logged in
$loggedIn = isset($_SESSION['user_id']);

// Get stats from database using PDO
try {
    $studentsTrainedStmt = $conn->query("SELECT COUNT(DISTINCT user_id) FROM appointments WHERE status = 'completed'");
    $studentsTrained = $studentsTrainedStmt->fetchColumn();
    
    $instructorsCountStmt = $conn->query("SELECT COUNT(*) FROM instructors");
    $instructorsCount = $instructorsCountStmt->fetchColumn();
    
    $totalExperienceStmt = $conn->query("SELECT SUM(years_experience) FROM instructors");
    $totalExperience = $totalExperienceStmt->fetchColumn();
} catch (PDOException $e) {
    // Fallback values if database query fails
    $studentsTrained = 500;
    $instructorsCount = 3;
    $totalExperience = 25;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About | Asap Driving School</title>
    <meta name="description" content="Learn about Asap Driving School in Langata, Nairobi - professional driving lessons with certified instructors and well-maintained vehicles.">
    <meta name="keywords" content="driving school, Nairobi, Langata, Kenya, driving lessons, driving license">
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
            background-image: linear-gradient(rgba(0,0,0,0.6), rgba(0,0,0,0.6)), url('/Asap/assets/img/carousel-1.png');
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
        
        /* About Section */
        .about {
            padding: 5rem 5%;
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
        
        .section-title {
            margin-bottom: 3rem;
            text-align: center;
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
        
        /* Team Section */
        .team {
            padding: 5rem 5%;
            background-color: #f9f9f9;
            text-align: center;
        }
        
        .team-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
            margin-top: 3rem;
        }
        
        .team-card {
            background: var(--secondary);
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        
        .team-card:hover {
            transform: translateY(-10px);
        }
        
        .team-img {
            height: 250px;
            overflow: hidden;
        }
        
        .team-img img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.5s;
        }
        
        .team-card:hover .team-img img {
            transform: scale(1.1);
        }
        
        .team-info {
            padding: 1.5rem;
        }
        
        .team-info h3 {
            margin-bottom: 0.5rem;
            color: var(--dark);
        }
        
        .team-info p {
            color: var(--primary);
            font-weight: 500;
            margin-bottom: 1rem;
        }
        
        /* Stats Section */
        .stats {
            padding: 5rem 5%;
            background-color: var(--dark);
            color: var(--secondary);
            text-align: center;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 2rem;
            margin-top: 3rem;
        }
        
        .stat-item {
            padding: 2rem;
        }
        
        .stat-number {
            font-size: 3rem;
            font-weight: bold;
            color: var(--primary);
            margin-bottom: 0.5rem;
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
            <a href="index.php">Home</a>
            <a href="about.php" class="active">About</a>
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

    <!-- Page Header -->
    <section class="page-header">
        <h1>About Our Driving School</h1>
        <ul class="breadcrumb">
            <li class="breadcrumb-item"><a href="index.php">Home</a></li>
            <li class="breadcrumb-item active">About</li>
        </ul>
    </section>

    <!-- About Section -->
    <section class="about">
        <div class="about-container">
            <div class="about-image">
                <img src="/Asap/assets/img/school.png" alt="About Asap Driving School">
            </div>
            <div class="about-content">
                <h2>About Asap Driving School</h2>
                <p>Asap Driving School has been serving the Langata community since 2015, providing quality driving education to students of all ages and skill levels. Our mission is to create confident, skilled, and responsible drivers through comprehensive training programs.</p>
                <p>With our team of <?= $instructorsCount ?> professional instructors and well-maintained vehicles, we offer personalized driving lessons that cater to each student's unique learning needs. Our dedicated staff ensures smooth operations and excellent customer service.</p>
                <ul class="about-list">
                    <li><i class="fas fa-check"></i> <?= $instructorsCount ?> Certified Instructors with <?= $totalExperience ?>+ years combined experience</li>
                    <li><i class="fas fa-check"></i> Well-maintained training vehicles (manual and automatic)</li>
                    <li><i class="fas fa-check"></i> Dedicated secretary for scheduling and support</li>
                    <li><i class="fas fa-check"></i> Flexible scheduling from 8AM to 4PM, Monday to Friday</li>
                    <li><i class="fas fa-check"></i> NTSA approved curriculum and training methods</li>
                    <li><i class="fas fa-check"></i> 95% first-time pass rate for driving tests</li>
                </ul>
                <a href="courses.php" class="btn">View Our Courses</a>
            </div>
        </div>
    </section>

    <!-- Team Section -->
    <section class="team">
        <div class="section-title">
            <h2>Meet Our Team</h2>
            <p>Our professional instructors and staff are committed to your driving success</p>
        </div>
        <div class="team-grid">
            <?php
            try {
                // Get all active instructors using PDO
                $instructorsQuery = "SELECT u.id, u.first_name, u.middle_name, u.last_name, 
                    i.specialization, i.years_experience, 
                    u.profile_picture 
                    FROM users u 
                    JOIN instructors i ON u.id = i.user_id 
                    WHERE u.role = 'instructor' AND u.is_active = 1";
                $instructors = $conn->query($instructorsQuery);
                
                if ($instructors) {
                    foreach($instructors as $instructor) {
                        // Build full name
                        $fullName = htmlspecialchars($instructor['first_name']);
                        if (!empty($instructor['middle_name'])) {
                            $fullName .= ' ' . htmlspecialchars($instructor['middle_name']);
                        }
                        $fullName .= ' ' . htmlspecialchars($instructor['last_name']);
                        ?>
                        <div class="team-card">
                            <div class="team-img">
                                <img src="/Asap/assets/img/instructor-default.jpg" alt="<?= $fullName ?>">
                            </div>
                            <div class="team-info">
                                <h3><?= $fullName ?></h3>
                                <p><?= htmlspecialchars($instructor['specialization']) ?></p>
                                <p><?= htmlspecialchars($instructor['years_experience']) ?>+ years experience</p>
                            </div>
                        </div>
                        <?php
                    }
                }
                
                // Add Grace separately since she's an admin
                $graceQuery = "SELECT first_name, middle_name, last_name FROM users WHERE email = 'grace.wabosha@asapdrivingschool.com'";
                $graceStmt = $conn->query($graceQuery);
                
                if ($graceStmt) {
                    $graceData = $graceStmt->fetch();
                    if ($graceData) {
                        $graceFullName = htmlspecialchars($graceData['first_name']);
                        if (!empty($graceData['middle_name'])) {
                            $graceFullName .= ' ' . htmlspecialchars($graceData['middle_name']);
                        }
                        $graceFullName .= ' ' . htmlspecialchars($graceData['last_name']);
                        ?>
                        <div class="team-card">
                            <div class="team-img">
                                <img src="/Asap/assets/img/instructor-3.png" alt="<?= $graceFullName ?>">
                            </div>
                            <div class="team-info">
                                <h3><?= $graceFullName ?></h3>
                                <p>School Secretary</p>
                                <p>Customer Support</p>
                            </div>
                        </div>
                        <?php
                    }
                }
            } catch (PDOException $e) {
                // Fallback static content if database fails
                ?>
                <div class="team-card">
                    <div class="team-img">
                        <img src="/asap/assets/img/profiles/john-kamau.jpeg" alt="John Albert Kamau">
                    </div>
                    <div class="team-info">
                        <h3>John Albert Kamau</h3>
                        <p>Senior Instructor</p>
                        <p>10+ years experience</p>
                    </div>
                </div>
                <div class="team-card">
                    <div class="team-img">
                        <img src="/Asap/assets/img/profiles/sarah-chao.png" alt="Sarah Dine Chao">
                    </div>
                    <div class="team-info">
                        <h3>Sarah Dine Chao</h3>
                        <p>Defensive Driving Expert</p>
                        <p>7+ years experience</p>
                    </div>
                </div>
                <div class="team-card">
                    <div class="team-img">
                        <img src="/Asap/assets/img/profiles/david-ochieng.png" alt="David Kebaso Ochieng">
                    </div>
                    <div class="team-info">
                        <h3>David Kebaso Ochieng</h3>
                        <p>Beginner Specialist</p>
                        <p>8+ years experience</p>
                    </div>
                </div>
                <div class="team-card">
                    <div class="team-img">
                        <img src="/Asap/assets/img/profiles/grace-wabosha.png" alt="Grace Maxine Wabosha">
                    </div>
                    <div class="team-info">
                        <h3>Grace Maxine Wabosha</h3>
                        <p>School Secretary</p>
                        <p>Customer Support</p>
                    </div>
                </div>
                <?php
            }
            ?>
        </div>
    </section>

    <!-- Stats Section -->
    <section class="stats">
        <div class="section-title">
            <h2>Our Achievements</h2>
            <p>Numbers that speak about our success in training drivers</p>
        </div>
        <div class="stats-grid">
            <div class="stat-item">
                <div class="stat-number"><?= $studentsTrained ?>+</div>
                <p>Students Trained</p>
            </div>
            <div class="stat-item">
                <div class="stat-number">95%</div>
                <p>First-Time Pass Rate</p>
            </div>
            <div class="stat-item">
                <div class="stat-number"><?= $totalExperience ?>+</div>
                <p>Years Combined Experience</p>
            </div>
            <div class="stat-item">
                <div class="stat-number">100%</div>
                <p>Satisfaction Guarantee</p>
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
                <p><?= $instructorsCount ?> Certified Instructors</p>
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
    </script>
</body>
</html>