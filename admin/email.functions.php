<?php
// email.functions.php

function sendInstructorApprovalRequest($instructorEmail, $instructorName) {
    // Get all admin emails
    global $conn;
    $stmt = $conn->prepare("SELECT u.email FROM users u JOIN admins a ON u.id = a.user_id WHERE u.role IN ('admin', 'super_admin')");
    $stmt->execute();
    $admins = $stmt->fetchAll();
    
    $subject = "New Instructor Approval Request: $instructorName";
    
    $message = "
    <html>
    <head>
        <title>New Instructor Approval Request</title>
    </head>
    <body>
        <h2>New Instructor Approval Request</h2>
        <p>A new instructor has registered and requires approval:</p>
        <p><strong>Name:</strong> $instructorName</p>
        <p><strong>Email:</strong> $instructorEmail</p>
        <p>Please review this request in the admin panel.</p>
        <p><a href='".(isset($_SERVER['HTTPS']) ? 'https://' : 'http://').$_SERVER['HTTP_HOST']."/admin_dashboard.php?tab=instructors'>Go to Admin Panel</a></p>
    </body>
    </html>
    ";
    
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= "From: Asap Driving School <noreply@asapdrivingschool.com>" . "\r\n";
    
    foreach ($admins as $admin) {
        //  send the email
        error_log("Would send email to: {$admin['email']} with subject: $subject");
        // mail($admin['email'], $subject, $message, $headers);
    }
}

// Other email-related functions can go here...
?>