<?php
// init.php - Core initialization file

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database connection
$db = new mysqli('localhost', 'root', '', 'attendance_db');
if ($db->connect_error) {
    die("Connection failed: " . $db->connect_error);
}

// Set default timezone (adjust to your location)
date_default_timezone_set('Asia/Kolkata');

// Enable error reporting for development
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>