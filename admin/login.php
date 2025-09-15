<?php
session_start();
require_once 'db_connection.php';

// Check if user is already logged in
if(isset($_SESSION['user_id'])) {
    // Redirect based on role
    if($_SESSION['user_role'] === 'instructor') {
        header("Location: instructor.php");
    } elseif($_SESSION['user_role'] === 'admin' || $_SESSION['user_role'] === 'super_admin') {
        header("Location: admin_dashboard.php");
    } else {
        header("Location: dashboard.php");
    }
    exit();
}

// Handle login form submission
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = $_POST['email'];
    $password = $_POST['password'];
    $remember = isset($_POST['remember']) ? true : false;
    
    try {
        // Check if user exists
        $stmt = $conn->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if($user && password_verify($password, $user['password'])) {
            // Login successful
            session_start([
                'name' => 'ASAP_SESSION',
                'cookie_lifetime' => 86400,
                'cookie_secure' => isset($_SERVER['HTTPS']),
                'cookie_httponly' => true,
                'cookie_samesite' => 'Lax'
            ]);
            
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_phone'] = $user['phone'];
            $_SESSION['user_role'] = $user['role'];
            
            // For admin users
            if($user['role'] === 'admin' || $user['role'] === 'super_admin') {
                $stmt = $conn->prepare("SELECT * FROM admins WHERE user_id = ?");
                $stmt->execute([$user['id']]);
                $admin = $stmt->fetch();
                
                if($admin) {
                    $_SESSION['admin_id'] = $admin['id'];
                    $_SESSION['admin_name'] = $user['first_name'] . ' ' . $user['last_name'];
                    $_SESSION['is_super_admin'] = ($user['role'] === 'super_admin') ? 1 : 0;
                }
            }
            
            // For instructors
            if($user['role'] === 'instructor') {
                $stmt = $conn->prepare("SELECT id FROM instructors WHERE user_id = ?");
                $stmt->execute([$user['id']]);
                $instructor = $stmt->fetch();
                
                if($instructor) {
                    $_SESSION['instructor_id'] = $instructor['id'];
                }
            }
            
            // Handle remember me
            if($remember) {
                $selector = bin2hex(random_bytes(8));
                $token = random_bytes(32);
                $expires = date('Y-m-d\TH:i:s', time() + 86400 * 30); // 30 days
                
                // Store in database
                $stmt = $conn->prepare("INSERT INTO remember_tokens (user_id, selector, token, expires_at) VALUES (?, ?, ?, ?)");
                $stmt->execute([$user['id'], $selector, hash('sha256', $token), $expires]);
                
                // Set cookie
                setcookie('remember_token', $selector . ':' . bin2hex($token), [
                    'expires' => time() + 86400 * 30,
                    'path' => '/',
                    'domain' => $_SERVER['HTTP_HOST'],
                    'secure' => isset($_SERVER['HTTPS']),
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
            }
            
            // Redirect based on role
            if($user['role'] === 'instructor') {
                header("Location: instructor.php");
            } elseif($user['role'] === 'admin' || $user['role'] === 'super_admin') {
                header("Location: admin_dashboard.php");
            } else {
                header("Location: dashboard.php");
            }
            exit();
        } else {
            $error = "Invalid email or password";
        }
    } catch(PDOException $e) {
        $error = "Error: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Asap Driving School</title>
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
        
        /* Login Section */
        .auth-container {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 60vh;
            padding: 2rem 5%;
        }
        
        .auth-form {
            background: var(--secondary);
            padding: 3rem;
            border-radius: 8px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            width: 100%;
            max-width: 500px;
        }
        
        .auth-form h2 {
            color: var(--dark);
            margin-bottom: 1.5rem;
            text-align: center;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
            position: relative;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: var(--dark);
            font-weight: 500;
        }
        
        .form-group input {
            width: 100%;
            padding: 0.8rem;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 1rem;
        }
        
        .password-toggle {
            position: absolute;
            right: 10px;
            top: 38px;
            cursor: pointer;
            color: #666;
        }
        
        .remember-me {
            display: flex;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .remember-me input {
            width: auto;
            margin-right: 0.5rem;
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
            width: 100%;
            font-size: 1rem;
        }
        
        .btn:hover {
            background-color: #218838;
            transform: translateY(-3px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        
        .auth-footer {
            text-align: center;
            margin-top: 1.5rem;
            color: #666;
        }
        
        .auth-footer a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
        }
        
        .error-message {
            color: #dc3545;
            background-color: #f8d7da;
            padding: 0.8rem;
            border-radius: 4px;
            margin-bottom: 1.5rem;
            text-align: center;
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
            
            .auth-form {
                padding: 2rem;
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
            <a href="login.php" class="active">Login</a>
        </div>
    </nav>

    <!-- Login Section -->
    <section class="auth-container">
        <div class="auth-form">
            <h2>Login to Your Account</h2>
            
            <?php if(isset($error)): ?>
                <div class="error-message"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" required value="<?php echo isset($_COOKIE['remember_token']) ? htmlspecialchars($_SESSION['user_email'] ?? '') : ''; ?>">
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required>
                    <i class="fas fa-eye password-toggle" id="togglePassword"></i>
                </div>
                <div class="remember-me">
                    <input type="checkbox" id="remember" name="remember">
                    <label for="remember">Remember me</label>
                </div>
                <button type="submit" class="btn">Login</button>
            </form>
            <div class="auth-footer">
<p>Don't have an account? <a href="signup.php">Sign up here</a></p>                <p><a href="forgot-password.php">Forgot your password?</a></p>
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
        
        // Toggle password visibility
        const togglePassword = document.querySelector('#togglePassword');
        const password = document.querySelector('#password');
        
        togglePassword.addEventListener('click', function() {
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            this.classList.toggle('fa-eye-slash');
        });
    </script>
</body>
</html>