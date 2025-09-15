<?php
require_once 'db_connection.php';
require_once 'daraja_api.php';

// Get the callback data
$callbackData = file_get_contents('php://input');

// Log the raw callback data
file_put_contents('mpesa_callback.log', date('Y-m-d H:i:s') . " - " . $callbackData . "\n", FILE_APPEND);

// Process the callback
$daraja = new DarajaAPI();
$result = $daraja->processCallback($callbackData);

// Send response to M-Pesa
header('Content-Type: application/json');
echo json_encode([
    'ResultCode' => 0,
    'ResultDesc' => 'Callback processed successfully'
]);