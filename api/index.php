<?php
// api/index.php — Vercel Serverless Function Entry & Router for FinSight
// Executes root PHP scripts in response to incoming HTTP requests on Vercel.

// Extract the path from REQUEST_URI
$request_uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($request_uri, PHP_URL_PATH);
$path = trim($path, '/');

// Set the working directory to the project root so all relative requires work flawlessly
$root_dir = realpath(__DIR__ . '/..');
chdir($root_dir);

// Root path '/' or empty -> route to index.php
if ($path === '' || $path === 'index.php') {
    require $root_dir . '/index.php';
    exit;
}

// Extract base script name
$script_name = basename($path);

// If request does not have an extension (e.g. /login instead of /login.php), append .php
if (pathinfo($script_name, PATHINFO_EXTENSION) === '') {
    $script_name .= '.php';
}

$target_file = $root_dir . '/' . $script_name;

// Whitelist of valid application scripts to prevent directory traversal
$allowed_scripts = [
    'index.php',
    'landing.php',
    'login.php',
    'register.php',
    'logout.php',
    'dashboard.php',
    'transactions.php',
    'budgets.php',
    'savings.php',
    'guardrails.php',
    'analytics.php',
    'simulator.php',
    'reports.php',
    'export_csv.php',
    'profile.php'
];

if (in_array($script_name, $allowed_scripts, true) && file_exists($target_file)) {
    // Set environment server variables for proper script execution
    $_SERVER['PHP_SELF']    = '/' . $script_name;
    $_SERVER['SCRIPT_NAME'] = '/' . $script_name;
    
    require $target_file;
    exit;
}

// 404 Fallback
http_response_code(404);
header("Content-Type: text/html; charset=UTF-8");
echo "<!DOCTYPE html><html><head><title>404 Not Found</title><link rel='stylesheet' href='/style.css'></head><body style='display:flex;align-items:center;justify-content:center;min-height:100vh;text-align:center;'><div class='card'><h1>404 Page Not Found</h1><p style='color:var(--text-secondary);margin:1rem 0;'>The requested page could not be found.</p><a href='/' class='btn btn-primary'>Back to Home</a></div></body></html>";
