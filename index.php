<?php
// index.php — Root Entry Point & Router for FinSight
// Redirects authenticated users to dashboard.php and guests to login.php
require_once __DIR__ . '/session_handler.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
} else {
    header("Location: login.php");
    exit();
}
