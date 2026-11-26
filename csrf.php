<?php
// csrf.php — Standalone CSRF Protection Utility for FinSight
require_once __DIR__ . '/session_handler.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Generate and return a cryptographically secure CSRF token.
 * Generates bin2hex(random_bytes(32)) and stores it in $_SESSION['csrf_token'].
 *
 * @return string
 */
function get_csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify an incoming CSRF token against the session token using timing-safe comparison.
 *
 * @param string|null $token
 * @return bool
 */
function verify_csrf_token(?string $token): bool {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Helper to render a hidden HTML input field containing the active CSRF token.
 *
 * @return void
 */
function csrf_field(): void {
    $token = htmlspecialchars(get_csrf_token(), ENT_QUOTES, 'UTF-8');
    echo '<input type="hidden" name="csrf_token" value="' . $token . '">';
}
?>
