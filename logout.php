<?php
// logout.php — Secure Logout Handler for FinSight
require_once __DIR__ . '/session_handler.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Unset all session variables
session_unset();

// Destroy session cookie if cookies are used
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Destroy the session storage
session_destroy();

// Redirect to login page with status notification
header("Location: login.php?logged_out=1");
exit();
?>
