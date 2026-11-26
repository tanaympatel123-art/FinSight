<?php
require_once __DIR__ . '/session_handler.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FinSight — Personal Finance Planner</title>
    <!-- Core Responsive Stylesheet -->
    <link rel="stylesheet" href="style.css">
    <!-- Chart.js CDN for Financial Visualizations -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <header class="navbar">
        <div class="nav-container">
            <a href="dashboard.php" class="brand-logo">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"></path>
                    <path d="M3 5v14a2 2 0 0 0 2 2h16v-5"></path>
                    <path d="M18 12a2 2 0 0 0 0 4h4v-4Z"></path>
                </svg>
                <span>FinSight</span>
            </a>
            <nav>
                <ul class="nav-menu">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <li><a href="dashboard.php" class="nav-link <?= ($current_page === 'dashboard.php') ? 'active' : '' ?>">Dashboard</a></li>
                        <li><a href="transactions.php" class="nav-link <?= ($current_page === 'transactions.php') ? 'active' : '' ?>">Transactions</a></li>
                        <li><a href="budgets.php" class="nav-link <?= ($current_page === 'budgets.php') ? 'active' : '' ?>">Budgets</a></li>
                        <li><a href="savings.php" class="nav-link <?= ($current_page === 'savings.php') ? 'active' : '' ?>">Savings</a></li>
                        <li><a href="guardrails.php" class="nav-link <?= ($current_page === 'guardrails.php') ? 'active' : '' ?>">Guardrails</a></li>
                        <li><a href="analytics.php" class="nav-link <?= ($current_page === 'analytics.php') ? 'active' : '' ?>">Analytics</a></li>
                        <li><a href="simulator.php" class="nav-link <?= ($current_page === 'simulator.php') ? 'active' : '' ?>">Simulator</a></li>
                        <li><a href="reports.php" class="nav-link <?= ($current_page === 'reports.php') ? 'active' : '' ?>">Reports</a></li>
                        <li><a href="profile.php" class="nav-link <?= ($current_page === 'profile.php') ? 'active' : '' ?>">Profile</a></li>
                        <li><a href="logout.php" class="nav-link logout-btn">Logout</a></li>
                    <?php else: ?>
                        <li><a href="login.php" class="nav-link <?= ($current_page === 'login.php') ? 'active' : '' ?>">Login</a></li>
                        <li><a href="register.php" class="btn btn-primary">Register</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
    </header>
    <main class="main-content">
