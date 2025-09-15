<?php
// Start session with secure settings
session_start([
    'name' => 'ASAP_SESSION',
    'cookie_lifetime' => 0,
    'cookie_path' => '/',
    'cookie_domain' => $_SERVER['HTTP_HOST'],
    'cookie_secure' => isset($_SERVER['HTTPS']),
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax'
]);

require_once 'db_connection.php';

// If remember token exists, delete it from database
if(isset($_COOKIE['remember_token'])) {
    try {
        // Validate token format before processing
        if (strpos($_COOKIE['remember_token'], ':') !== false) {
            list($selector, $token) = explode(':', $_COOKIE['remember_token'], 2);
            
            // Delete the token from database
            $stmt = $conn->prepare("DELETE FROM remember_tokens WHERE selector = ?");
            $stmt->execute([$selector]);
        }
        
        // Clear the cookie - set expiration to past
        setcookie('remember_token', '', [
            'expires' => time() - 3600,
            'path' => '/',
            'domain' => $_SERVER['HTTP_HOST'],
            'secure' => isset($_SERVER['HTTPS']),
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    } catch(PDOException $e) {
        error_log("Logout error: " . $e->getMessage());
    }
}

// Unset all session variables
$_SESSION = [];

// Destroy the session
if (session_id()) {
    // Delete the session cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite']
        ]);
    }
    
    session_destroy();
}

// Clear all cookies (optional)
foreach ($_COOKIE as $name => $value) {
    setcookie($name, '', [
        'expires' => time() - 3600,
        'path' => '/',
        'domain' => $_SERVER['HTTP_HOST'],
        'secure' => isset($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

// Prevent caching of the logout page
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// Redirect to index page with logout confirmation
header("Location: index.php?logout=1");
exit();
?>