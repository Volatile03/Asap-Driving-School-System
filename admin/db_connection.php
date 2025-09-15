<?php
// Database configuration
$host = "127.0.0.1"; // Hostname
$port = 3306; // Port number
$dbname = "asap_driving_school"; // Database name
$username = "root"; // Database username
$password = ""; // Database password (empty by default in XAMPP)

try {
    // Create a new PDO connection
    $conn = new PDO("mysql:host=$host;port=$port;dbname=$dbname", $username, $password);
    
    // Set the PDO error mode to exception
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Optional: Set default fetch mode to associative array
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
    // echo "Connected successfully to database: $dbname";
    
} catch(PDOException $e) {
    // Display error message if connection fails
    die("Connection failed: " . $e->getMessage());
}
?>