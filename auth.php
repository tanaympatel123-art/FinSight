<?php
// auth.php — Authentication Middleware for FinSight Protected Pages
require_once __DIR__ . '/session_handler.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Restrict access: redirect to login if session is not authenticated
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
?>