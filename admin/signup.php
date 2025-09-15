<?php
session_start([
    'name' => 'ASAP_SESSION',
    'cookie_lifetime' => 86400,
    'cookie_secure' => isset($_SERVER['HTTPS']),
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax'
]);

require_once 'db_connection.php';
require_once 'email.functions.php';

// Check if user is already logged in
if(isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

// Handle signup form submission
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $first_name = $_POST['first_name'];
    $middle_name = $_POST['middle_name'] ?? '';
    $last_name = $_POST['last_name'];
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $dob = $_POST['dob'];
    $gender = $_POST['gender'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $remember = isset($_POST['remember']) ? true : false;
    $role = $_POST['role'] ?? 'student'; // Default to student if not specified
    
    // Validate inputs
    $errors = [];
    
    if(empty($first_name)) {
        $errors[] = "First name is required";
    }
    
    if(empty($last_name)) {
        $errors[] = "Last name is required";
    }
    
    if(empty($email)) {
        $errors[] = "Email is required";
    } elseif(!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format";
    }
    
    if(empty($phone)) {
        $errors[] = "Phone number is required";
    }
    
    if(empty($dob)) {
        $errors[] = "Date of birth is required";
    } else {
        $today = new DateTime();
        $birthdate = new DateTime($dob);
        $age = $today->diff($birthdate)->y;
        
        if($age < 18) {
            $errors[] = "You must be at least 18 years old to register";
        }
    }
    
    if(empty($gender)) {
        $errors[] = "Gender is required";
    }
    
    if(empty($password)) {
        $errors[] = "Password is required";
    } elseif(strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters";
    } elseif(!preg_match('/[A-Z]/', $password)) {
        $errors[] = "Password must contain at least one uppercase letter";
    } elseif(!preg_match('/[a-z]/', $password)) {
        $errors[] = "Password must contain at least one lowercase letter";
    } elseif(!preg_match('/[^a-zA-Z0-9]/', $password)) {
        $errors[] = "Password must contain at least one special character";
    }
    
    if($password !== $confirm_password) {
        $errors[] = "Passwords do not match";
    }
    
    if(empty($errors)) {
        try {
            // Check if email already exists
            $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            
            if($stmt->rowCount() > 0) {
                $errors[] = "Email already registered";
            } else {
                // Hash password
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                // Insert new user
                $stmt = $conn->prepare("INSERT INTO users (first_name, middle_name, last_name, email, phone, dob, gender, password, role) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$first_name, $middle_name, $last_name, $email, $phone, $dob, $gender, $hashed_password, $role]);
                
                // Get the new user ID
                $user_id = $conn->lastInsertId();
                
                // If instructor, add to instructors table
                if($role === 'instructor') {
                    $license_number = $_POST['license_number'] ?? '';
                    $years_experience = $_POST['years_experience'] ?? 0;
                    $specialization = $_POST['specialization'] ?? '';
                    
                    $stmt = $conn->prepare("INSERT INTO instructors (user_id, license_number, specialization, years_experience) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$user_id, $license_number, $specialization, $years_experience]);
                }
                
                // Log in the user
                $_SESSION['user_id'] = $user_id;
                $_SESSION['user_name'] = $first_name . ' ' . $last_name;
                $_SESSION['user_email'] = $email;
                $_SESSION['user_phone'] = $phone;
                $_SESSION['user_dob'] = $dob;
                $_SESSION['user_role'] = $role;
                
                // Handle remember me
                if($remember) {
                    $selector = bin2hex(random_bytes(8));
                    $token = random_bytes(32);
                    $expires = date('Y-m-d\TH:i:s', time() + 86400 * 30); // 30 days
                    
                    // Store in database
                    $stmt = $conn->prepare("INSERT INTO remember_tokens (user_id, selector, token, expires_at) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$user_id, $selector, hash('sha256', $token), $expires]);
                    
                    // Set cookie - works across browsers
                    setcookie('remember_token', $selector . ':' . bin2hex($token), [
                        'expires' => time() + 86400 * 30,
                        'path' => '/',
                        'domain' => $_SERVER['HTTP_HOST'],
                        'secure' => isset($_SERVER['HTTPS']),
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ]);
                }
                
                // Send welcome email
                sendWelcomeEmail($email, $first_name);
                
                // Redirect to dashboard
                header("Location: dashboard.php");
                exit();
            }
        } catch(PDOException $e) {
            $errors[] = "Error: " . $e->getMessage();
        }
    }
}

// Function to send welcome email
function sendWelcomeEmail($toEmail, $firstName) {
    $subject = "Welcome to Asap Driving School";
    
    $message = "
    <html>
    <head>
        <title>Welcome to Asap Driving School</title>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { color: #28a745; font-size: 24px; margin-bottom: 20px; }
            .content { margin-bottom: 20px; }
            .footer { font-size: 12px; color: #666; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>Welcome to Asap Driving School!</div>
            <div class='content'>
                <p>Hello $firstName,</p>
                <p>Thank you for registering with Asap Driving School. Your account has been successfully created.</p>
                <p>You can now log in to your account to book lessons, track your progress, and more.</p>
                <p>We look forward to helping you become a confident and safe driver!</p>
            </div>
            <div class='footer'>
                <p>Best regards,<br>The Asap Driving School Team</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= "From: Asap Driving School <noreply@asapdrivingschool.com>" . "\r\n";
    
    //  send the email
    //  log it
    error_log("Would send email to: $toEmail with subject: $subject");
    // mail($toEmail, $subject, $message, $headers);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up | Asap Driving School</title>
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
        
        /* Signup Section */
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
        
        .form-group input, 
        .form-group select {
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
        
        .password-requirements {
            font-size: 0.8rem;
            color: #666;
            margin-top: 0.3rem;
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
        
        .role-selector {
            margin-bottom: 1.5rem;
        }
        
        .role-selector label {
            display: inline-block;
            margin-right: 1rem;
            cursor: pointer;
        }
        
        .role-selector input[type="radio"] {
            margin-right: 0.5rem;
        }
        
        .instructor-fields {
            display: none;
            margin-top: 1rem;
            padding: 1rem;
            background-color: #f8f9fa;
            border-radius: 4px;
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
            <a href="login.php">Login</a>
        </div>
    </nav>

    <!-- Signup Section -->
    <section class="auth-container">
        <div class="auth-form">
            <h2>Create Your Account</h2>
            
            <?php if(!empty($errors)): ?>
                <div class="error-message">
                    <?php foreach($errors as $error): ?>
                        <p><?php echo $error; ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="form-group">
                    <label for="first_name">First Name *</label>
                    <input type="text" id="first_name" name="first_name" required value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label for="middle_name">Middle Name</label>
                    <input type="text" id="middle_name" name="middle_name" value="<?php echo htmlspecialchars($_POST['middle_name'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label for="last_name">Last Name *</label>
                    <input type="text" id="last_name" name="last_name" required value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label for="email">Email Address *</label>
                    <input type="email" id="email" name="email" required value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label for="phone">Phone Number *</label>
                    <input type="tel" id="phone" name="phone" required value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label for="dob">Date of Birth *</label>
                    <input type="date" id="dob" name="dob" required max="<?php echo date('Y-m-d', strtotime('-18 years')); ?>" value="<?php echo htmlspecialchars($_POST['dob'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label for="gender">Gender *</label>
                    <select id="gender" name="gender" required>
                        <option value="">Select Gender</option>
                        <option value="male" <?php echo (isset($_POST['gender']) && $_POST['gender'] == 'male') ? 'selected' : ''; ?>>Male</option>
                        <option value="female" <?php echo (isset($_POST['gender']) && $_POST['gender'] == 'female') ? 'selected' : ''; ?>>Female</option>
                        <option value="other" <?php echo (isset($_POST['gender']) && $_POST['gender'] == 'other') ? 'selected' : ''; ?>>Other</option>
                    </select>
                </div>
                
                <div class="role-selector">
                    <label>
                        <input type="radio" name="role" value="student" checked onchange="toggleInstructorFields()"> 
                        I'm a student
                    </label>
                    <label>
                        <input type="radio" name="role" value="instructor" onchange="toggleInstructorFields()"> 
                        I'm an instructor
                    </label>
                </div>
                
                <div class="instructor-fields" id="instructorFields">
                    <div class="form-group">
                        <label for="license_number">License Number *</label>
                        <input type="text" id="license_number" name="license_number" value="<?php echo htmlspecialchars($_POST['license_number'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="years_experience">Years of Experience *</label>
                        <input type="number" id="years_experience" name="years_experience" min="0" value="<?php echo htmlspecialchars($_POST['years_experience'] ?? '0'); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="specialization">Specialization</label>
                        <input type="text" id="specialization" name="specialization" value="<?php echo htmlspecialchars($_POST['specialization'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="password">Password *</label>
                    <input type="password" id="password" name="password" required minlength="8">
                    <i class="fas fa-eye password-toggle" id="togglePassword"></i>
                    <div class="password-requirements">
                        Must be at least 8 characters with uppercase, lowercase, and special character
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password">Confirm Password *</label>
                    <input type="password" id="confirm_password" name="confirm_password" required>
                    <i class="fas fa-eye password-toggle" id="toggleConfirmPassword"></i>
                </div>
                
                <div class="remember-me">
                    <input type="checkbox" id="remember" name="remember">
                    <label for="remember">Remember me</label>
                </div>
                
                <button type="submit" class="btn">Sign Up</button>
            </form>
            <div class="auth-footer">
                <p>Already have an account? <a href="login.php">Login here</a></p>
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
                <p><i class="fas fa-envelope"></i> kvolatile1@gmail.com</p>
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
        
        // Toggle password visibility
        const togglePassword = document.querySelector('#togglePassword');
        const password = document.querySelector('#password');
        const toggleConfirmPassword = document.querySelector('#toggleConfirmPassword');
        const confirmPassword = document.querySelector('#confirm_password');
        
        togglePassword.addEventListener('click', function() {
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            this.classList.toggle('fa-eye-slash');
        });
        
        toggleConfirmPassword.addEventListener('click', function() {
            const type = confirmPassword.getAttribute('type') === 'password' ? 'text' : 'password';
            confirmPassword.setAttribute('type', type);
            this.classList.toggle('fa-eye-slash');
        });
        
        // Set max date for DOB (18 years ago)
        document.getElementById('dob').max = new Date(new Date().setFullYear(new Date().getFullYear() - 18)).toISOString().split('T')[0];
        
        // Toggle instructor fields
        function toggleInstructorFields() {
            const instructorFields = document.getElementById('instructorFields');
            const isInstructor = document.querySelector('input[name="role"]:checked').value === 'instructor';
            
            if(isInstructor) {
                instructorFields.style.display = 'block';
                // Make instructor fields required
                document.getElementById('license_number').required = true;
                document.getElementById('years_experience').required = true;
            } else {
                instructorFields.style.display = 'none';
                // Remove required attribute
                document.getElementById('license_number').required = false;
                document.getElementById('years_experience').required = false;
            }
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', toggleInstructorFields);
    </script>
</body>
</html>