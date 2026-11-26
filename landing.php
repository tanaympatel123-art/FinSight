<?php
// landing.php — Public Landing Page for FinSight
require_once __DIR__ . '/session_handler.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect authenticated users straight to their dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

require_once 'header.php';
?>

<!-- Hero Section -->
<div style="text-align: center; max-width: 800px; margin: 3rem auto 4rem auto; padding: 0 1rem;">
    <span class="badge badge-income" style="font-size: 0.85rem; padding: 0.4rem 1rem; margin-bottom: 1.25rem;">
        Intelligent Personal Finance Planner
    </span>
    <h1 style="font-size: 2.75rem; font-weight: 800; color: #ffffff; line-height: 1.2; margin-bottom: 1.25rem; letter-spacing: -0.03em;">
        Gain Total Clarity and Control Over Your Money
    </h1>
    <p style="font-size: 1.15rem; color: var(--text-secondary); line-height: 1.7; margin-bottom: 2rem;">
        FinSight empowers students and individuals to record cash flow, establish category budgets, achieve savings milestones, and test financial decisions risk-free with our interactive simulator.
    </p>

    <div style="display: flex; gap: 1rem; justify-content: center; flex-wrap: wrap;">
        <a href="register.php" class="btn btn-primary" style="font-size: 1rem; padding: 0.85rem 1.75rem;">
            Create Free Account &rarr;
        </a>
        <a href="login.php" class="btn btn-secondary" style="font-size: 1rem; padding: 0.85rem 1.75rem;">
            Sign In to Dashboard
        </a>
    </div>
</div>

<!-- Core Capabilities Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.75rem; margin-bottom: 4rem;">

    <div class="card">
        <div style="width: 44px; height: 44px; border-radius: var(--radius-sm); background-color: var(--primary-light); color: var(--primary); display: flex; align-items: center; justify-content: center; margin-bottom: 1rem;">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="2" y="5" width="20" height="14" rx="2"></rect>
                <line x1="2" y1="10" x2="22" y2="10"></line>
            </svg>
        </div>
        <h3 style="font-size: 1.2rem; font-weight: 700; color: #ffffff; margin-bottom: 0.5rem;">Transactions Management</h3>
        <p style="color: var(--text-secondary); font-size: 0.92rem;">
            Record and categorize daily income and expenses. Filter by date or category, search records, and track real-time net available balances.
        </p>
    </div>

    <div class="card">
        <div style="width: 44px; height: 44px; border-radius: var(--radius-sm); background-color: var(--warning-bg); color: var(--warning); display: flex; align-items: center; justify-content: center; margin-bottom: 1rem;">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="8" x2="12" y2="12"></line>
                <line x1="12" y1="16" x2="12.01" y2="16"></line>
            </svg>
        </div>
        <h3 style="font-size: 1.2rem; font-weight: 700; color: #ffffff; margin-bottom: 0.5rem;">Budget Limit Monitoring</h3>
        <p style="color: var(--text-secondary); font-size: 0.92rem;">
            Establish monthly spending limits per category. Visual progress bars alert you when you reach 80% or exceed your budget limits.
        </p>
    </div>

    <div class="card">
        <div style="width: 44px; height: 44px; border-radius: var(--radius-sm); background-color: var(--income-bg); color: var(--income); display: flex; align-items: center; justify-content: center; margin-bottom: 1rem;">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M19 5c-1.5 0-2.8 1.4-3 2-3.5-1.5-11-.3-11 5 0 1.8 0 3 2 4.5V20h4v-2h3v2h4v-4c1-.5 1.7-1 2-1.8.5-1.5.3-3.2-.5-4.2 1.3-1.3 1.5-3.3.5-4.5z"></path>
                <path d="M16 9h.01"></path>
            </svg>
        </div>
        <h3 style="font-size: 1.2rem; font-weight: 700; color: #ffffff; margin-bottom: 0.5rem;">Savings Goals Tracker</h3>
        <p style="color: var(--text-secondary); font-size: 0.92rem;">
            Set targets with custom deadlines. Make incremental deposits and celebrate achievements as progress reaches 100%.
        </p>
    </div>

    <div class="card">
        <div style="width: 44px; height: 44px; border-radius: var(--radius-sm); background-color: var(--primary-light); color: var(--primary-hover); display: flex; align-items: center; justify-content: center; margin-bottom: 1rem;">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
            </svg>
        </div>
        <h3 style="font-size: 1.2rem; font-weight: 700; color: #ffffff; margin-bottom: 0.5rem;">"What-If?" Scenario Simulator</h3>
        <p style="color: var(--text-secondary); font-size: 0.92rem;">
            Hypothetically model spending cuts or side-income boosts over 1 to 24 months in a 100% read-only sandbox with zero database mutations.
        </p>
    </div>

    <div class="card">
        <div style="width: 44px; height: 44px; border-radius: var(--radius-sm); background-color: rgba(192, 132, 252, 0.15); color: #c084fc; display: flex; align-items: center; justify-content: center; margin-bottom: 1rem;">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <line x1="18" y1="20" x2="18" y2="10"></line>
                <line x1="12" y1="20" x2="12" y2="4"></line>
                <line x1="6" y1="20" x2="6" y2="14"></line>
            </svg>
        </div>
        <h3 style="font-size: 1.2rem; font-weight: 700; color: #ffffff; margin-bottom: 0.5rem;">Visual Analytics & Charts</h3>
        <p style="color: var(--text-secondary); font-size: 0.92rem;">
            Interactive Chart.js visualizations illustrate monthly cash flow trends, category breakdown donuts, and actionable financial tips.
        </p>
    </div>

    <div class="card">
        <div style="width: 44px; height: 44px; border-radius: var(--radius-sm); background-color: rgba(56, 189, 248, 0.15); color: #38bdf8; display: flex; align-items: center; justify-content: center; margin-bottom: 1rem;">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                <polyline points="7 10 12 15 17 10"></polyline>
                <line x1="12" y1="15" x2="12" y2="3"></line>
            </svg>
        </div>
        <h3 style="font-size: 1.2rem; font-weight: 700; color: #ffffff; margin-bottom: 0.5rem;">Export Hardened Reports</h3>
        <p style="color: var(--text-secondary); font-size: 0.92rem;">
            Filter your financial history by date range and download clean CSV reports protected against spreadsheet formula injection attacks.
        </p>
    </div>

</div>

<!-- Bottom Call to Action Card -->
<div class="card" style="text-align: center; padding: 3rem 1.5rem; background: linear-gradient(135deg, rgba(30, 41, 59, 0.7) 0%, rgba(15, 23, 42, 0.9) 100%); border: 1px solid var(--border);">
    <h2 style="font-size: 1.75rem; font-weight: 800; color: #ffffff; margin-bottom: 0.75rem;">
        Ready to take control of your finances?
    </h2>
    <p style="color: var(--text-secondary); max-width: 550px; margin: 0 auto 1.5rem auto;">
        Create your free FinSight account in under 30 seconds and start making informed financial decisions today.
    </p>
    <a href="register.php" class="btn btn-primary" style="font-size: 1rem; padding: 0.85rem 2rem;">
        Get Started Now
    </a>
</div>

<?php require_once 'footer.php'; ?>
