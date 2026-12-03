<?php
require_once __DIR__ . '/session_handler.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect if already authenticated
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

require_once 'db.php';
require_once 'csrf.php';

$error = '';
$success = '';
$email = '';

// Check for redirection messages
if (isset($_GET['registered'])) {
    $success = "Registration successful! You can now log in with your credentials.";
} elseif (isset($_GET['logged_out'])) {
    $success = "You have been securely logged out.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = "Security validation failed: invalid CSRF token.";
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = "Please enter both your email address and password.";
    } else {
        try {
            // Verify user credentials with PDO prepared statement
            $stmt = $pdo->prepare("
                SELECT id, full_name, email, password_hash, currency_symbol 
                FROM users 
                WHERE email = :email 
                LIMIT 1
            ");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                // Prevent session fixation
                session_regenerate_id(true);

                // Set session variables
                $_SESSION['user_id'] = (int)$user['id'];
                $_SESSION['user_name'] = $user['full_name'];
                $_SESSION['currency_symbol'] = $user['currency_symbol'] ?? '$';

                // Redirect to dashboard
                header("Location: dashboard.php");
                exit();
            } else {
                $error = "Invalid email address or password.";
            }
        } catch (PDOException $e) {
            $error = "Login service is currently unavailable. Please try again later.";
        }
    }
}
}

require_once 'header.php';
?>

<div class="auth-split">
    <!-- Left Fintech Showcase -->
    <div class="auth-showcase">
        <div class="auth-pill">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>
            Behavioral Finance Engine
        </div>
        <h1 class="auth-hero-title">
            Master your money <span>before you spend it.</span>
        </h1>
        <p class="auth-hero-desc">
            FinSight combines real-time cash flow tracking, category budgets, and proactive Smart Guardrails to stop impulse overspending before it happens.
        </p>

        <div class="auth-feature-list">
            <div class="auth-feature-item">
                <div class="metric-icon income">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                </div>
                <div>
                    <strong>Daily Spend Limits &amp; Expense Freeze</strong>
                    <span>Soft warnings or strict blocks anchored to your savings milestones.</span>
                </div>
            </div>

            <div class="auth-feature-item">
                <div class="metric-icon primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                </div>
                <div>
                    <strong>Impulse Cooling-Off Queue</strong>
                    <span>Quarantine tempting purchases with live timers and convert resisted urges into savings.</span>
                </div>
            </div>

            <div class="auth-feature-item">
                <div class="metric-icon expense">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                </div>
                <div>
                    <strong>FinSight Health Score &amp; What-If Sandbox</strong>
                    <span>Track your 0–100 financial wellness score and simulate future balances risk-free.</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Sign-In Card -->
    <div class="auth-card">
        <div style="margin-bottom: 1.5rem;">
            <h2 class="page-title" style="font-size: 1.65rem; margin-bottom: 0.35rem;">Welcome Back</h2>
            <p class="page-subtitle">Sign in to access your financial command center</p>
        </div>

        <?php if (!empty($success)): ?>
            <div class="alert alert-success">
                <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form action="login.php" method="POST" autocomplete="off">
            <?php csrf_field(); ?>
            <div class="form-group">
                <label for="email" class="form-label">Email Address</label>
                <input type="email" id="email" name="email" class="form-control" 
                       placeholder="name@example.com" 
                       value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" required autofocus>
            </div>

            <div class="form-group">
                <label for="password" class="form-label">Password</label>
                <div class="password-wrap">
                    <input type="password" id="password" name="password" class="form-control" 
                           placeholder="Enter your password" required>
                    <button type="button" class="password-toggle" data-target="password" aria-label="Show password">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                    </button>
                </div>
            </div>

            <div style="margin-top: 1.5rem;">
                <button type="submit" class="btn btn-primary" style="width: 100%; padding: 0.85rem;">Sign In &rarr;</button>
            </div>
        </form>

        <div style="text-align: center; margin-top: 1.5rem; border-top: 1px solid var(--border); padding-top: 1rem; color: var(--text-muted); font-size: 0.9rem;">
            Don't have an account yet? <a href="register.php" style="font-weight: 600;">Create free account</a>
        </div>
    </div>
</div>

<?php require_once 'footer.php'; ?>
