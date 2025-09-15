<?php
function verifyStudent() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    if(!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'student') {
        header("Location: login.php");
        exit();
    }
}

function verifyInstructor() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    if(!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'instructor') {
        header("Location: login.php");
        exit();
    }
}

function verifyAdmin() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    if(!isset($_SESSION['admin_id'])) {
        header("Location: admin.php");
        exit();
    }
}

function verifyLoggedIn() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    if(!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit();
    }
    
    // Redirect to proper dashboard based on role
    if(isset($_SESSION['user_role'])) {
        $current_page = basename($_SERVER['PHP_SELF']);
        $role_pages = [
            'instructor' => 'instructor.php',
            'admin' => 'admin_dashboard.php',
            'super_admin' => 'admin_dashboard.php',
            'student' => 'dashboard.php'
        ];
        
        $proper_page = $role_pages[$_SESSION['user_role']] ?? 'dashboard.php';
        
        // Skip redirection for these common pages
        $common_pages = ['profile.php', 'logout.php', 'change_password.php'];
        
        if($current_page !== $proper_page && !in_array($current_page, $common_pages)) {
            header("Location: $proper_page");
            exit();
        }
    }
}