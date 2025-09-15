<?php
function verifyAdmin() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit();
    }

    // Check for admin role (either 'admin' or 'super_admin')
    if(!isset($_SESSION['user_role']) || ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'super_admin')) {
        // Redirect based on actual role
        if($_SESSION['user_role'] === 'instructor') {
            header("Location: instructor.php");
        } else {
            header("Location: dashboard.php");
        }
        exit();
    }
}

function verifySuperAdmin() {
    verifyAdmin();
    
    if(!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'super_admin') {
        header("Location: admin_dashboard.php");
        exit();
    }
}