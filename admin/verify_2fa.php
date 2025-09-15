<?php
session_start();
require_once 'db_connection.php';

// Redirect if not coming from 2FA process
if(!isset($_SESSION['pending_admin_id'])) {
    header("Location: admin.php");
    exit();
}

// Handle verification form submission
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $code = $_POST['code'];
    
    try {
        // Get admin data including verification code
        $stmt = $conn->prepare("SELECT * FROM admins WHERE id = ?");
        $stmt->execute([$_SESSION['pending_admin_id']]);
        $admin = $stmt->fetch();
        
        // Check if code matches and isn't expired
        if($admin && $admin['twofa_code'] == $code && strtotime($admin['twofa_expiry']) > time()) {
            // Verification successful - complete login
            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['admin_name'] = $admin['name'];
            $_SESSION['is_super_admin'] = $admin['is_super_admin'];
            
            // Clear verification code
            $stmt = $conn->prepare("UPDATE admins SET twofa_code = NULL, twofa_expiry = NULL, last_login = NOW() WHERE id = ?");
            $stmt->execute([$admin['id']]);
            
            // Clear pending session data
            unset($_SESSION['pending_admin_id']);
            unset($_SESSION['pending_admin_name']);
            unset($_SESSION['pending_is_super_admin']);
            
            header("Location: admin_dashboard.php");
            exit();
        } else {
            $error = "Invalid or expired verification code";
        }
    } catch(PDOException $e) {
        $error = "Database error: ".$e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Identity | Asap Driving School</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Reuse your existing styles */
        .auth-form {
            text-align: center;
        }
        .verification-method {
            margin: 1rem 0;
            font-size: 0.9rem;
            color: #666;
        }
        .resend-link {
            margin-top: 1rem;
            font-size: 0.9rem;
        }
        .resend-link a {
            color: var(--primary);
            text-decoration: none;
        }
    </style>
</head>
<body>
    <section class="auth-container">
        <div class="auth-form">
            <h2><i class="fas fa-shield-alt"></i> Verify Your Identity</h2>
            
            <?php if(isset($error)): ?>
                <div class="error-message"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="verification-method">
                We sent a verification code to your <?php 
                $stmt = $conn->prepare("SELECT twofa_method FROM admins WHERE id = ?");
                $stmt->execute([$_SESSION['pending_admin_id']]);
                $method = $stmt->fetchColumn();
                echo $method == 'email' ? 'email' : 'phone'; 
                ?>.
            </div>
            
            <form method="POST">
                <div class="form-group">
                    <label for="code">Verification Code</label>
                    <input type="text" id="code" name="code" required maxlength="6" pattern="\d{6}">
                </div>
                <button type="submit" class="btn">Verify</button>
            </form>
            
            <div class="resend-link">
                Didn't receive the code? <a href="resend_2fa.php">Resend Code</a>
            </div>
        </div>
    </section>
</body>
</html>