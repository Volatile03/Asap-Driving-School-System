<?php
session_start();
require_once 'db_connection.php';

// Check if resend request is valid
if(!isset($_SESSION['pending_admin_id'])) {
    header("Location: admin.php");
    exit();
}

try {
    // Get admin data
    $stmt = $conn->prepare("SELECT * FROM admins WHERE id = ?");
    $stmt->execute([$_SESSION['pending_admin_id']]);
    $admin = $stmt->fetch();
    
    if($admin) {
        // Generate new verification code
        $verification_code = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiry = date('Y-m-d H:i:s', strtotime('+5 minutes'));
        
        // Update admin record with new code
        $stmt = $conn->prepare("UPDATE admins SET twofa_code = ?, twofa_expiry = ? WHERE id = ?");
        $stmt->execute([$verification_code, $expiry, $admin['id']]);
        
        // Resend code via selected method
        if($admin['twofa_method'] == 'email' && !empty($admin['email'])) {
            sendVerificationEmail($admin['email'], $verification_code);
        } elseif($admin['twofa_method'] == 'sms' && !empty($admin['phone'])) {
            sendVerificationSMS($admin['phone'], $verification_code);
        }
    }
    
    // Redirect back to verification page
    header("Location: verify_2fa.php");
    exit();
    
} catch(PDOException $e) {
    // Log error and redirect
    file_put_contents('admin_errors.log', date('Y-m-d H:i:s')." - 2FA resend error: ".$e->getMessage()."\n", FILE_APPEND);
    header("Location: verify_2fa.php?error=resend_failed");
    exit();
}

// Include the same sendVerificationEmail and sendVerificationSMS functions from admin.php
function sendVerificationEmail($email, $code) {
    // Same as in admin.php
}

function sendVerificationSMS($phone, $code) {
    // Same as in admin.php
}
?>