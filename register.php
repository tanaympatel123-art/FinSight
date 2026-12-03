<?php
require_once __DIR__ . '/session_handler.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect logged-in users straight to dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

require_once 'db.php';
require_once 'csrf.php';

$error = '';
$success = '';
$full_name = '';
$email = '';
$currency_symbol = '$';

if (isset($_GET['deleted'])) {
    $success = "Your account and all associated financial records have been permanently deleted.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = "Security validation failed: invalid CSRF token.";
    } else {
        $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $currency_symbol = trim($_POST['currency_symbol'] ?? '$');

    if (empty($full_name) || empty($email) || empty($password)) {
        $error = "Please fill in all required fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {
        try {
            // Check if email already exists using PDO prepared statement
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
            $stmt->execute([':email' => $email]);

            if ($stmt->fetch()) {
                $error = "An account with this email address already exists.";
            } else {
                // Securely hash the password
                $password_hash = password_hash($password, PASSWORD_DEFAULT);

                // Insert the new user
                $insert_stmt = $pdo->prepare("
                    INSERT INTO users (full_name, email, password_hash, currency_symbol) 
                    VALUES (:full_name, :email, :password_hash, :currency_symbol)
                ");
                $insert_stmt->execute([
                    ':full_name' => $full_name,
                    ':email' => $email,
                    ':password_hash' => $password_hash,
                    ':currency_symbol' => $currency_symbol
                ]);

                // Redirect to login with success indicator
                header("Location: login.php?registered=1");
                exit();
            }
        } catch (PDOException $e) {
            $error = "Registration failed. Please try again later.";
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
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
            Free Personal Finance Suite
        </div>
        <h1 class="auth-hero-title">
            Build lasting habits with <span>smart financial guardrails.</span>
        </h1>
        <p class="auth-hero-desc">
            Set up your multi-currency account in seconds. Track every rupee or dollar, lock savings milestones in the Vault, and export audit-ready reports.
        </p>

        <div class="auth-feature-list">
            <div class="auth-feature-item">
                <div class="metric-icon income">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                </div>
                <div>
                    <strong>Bank-Grade Security by Default</strong>
                    <span>BCRYPT password hashing, CSRF token validation, and isolated user ledgers.</span>
                </div>
            </div>

            <div class="auth-feature-item">
                <div class="metric-icon primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"></path><path d="M12 18V6"></path></svg>
                </div>
                <div>
                    <strong>Multi-Currency Support</strong>
                    <span>Choose USD ($), INR (₹), EUR (€), GBP (£), and more—switchable anytime.</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Registration Card -->
    <div class="auth-card">
        <div style="margin-bottom: 1.5rem;">
            <h2 class="page-title" style="font-size: 1.65rem; margin-bottom: 0.35rem;">Create Account</h2>
            <p class="page-subtitle">Join FinSight and take control of your financial future</p>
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

        <form action="register.php" method="POST" autocomplete="off">
            <?php csrf_field(); ?>
            <div class="form-group">
                <label for="full_name" class="form-label">Full Name</label>
                <input type="text" id="full_name" name="full_name" class="form-control" 
                       placeholder="e.g. Alex Morgan" 
                       value="<?= htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8') ?>" required>
            </div>

            <div style="display: grid; grid-template-columns: 1.4fr 1fr; gap: 0.85rem;">
                <div class="form-group">
                    <label for="email" class="form-label">Email Address</label>
                    <input type="email" id="email" name="email" class="form-control" 
                           placeholder="name@example.com" 
                           value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" required>
                </div>

                <div class="form-group">
                    <label for="currency_symbol" class="form-label">Currency</label>
                    <select id="currency_symbol" name="currency_symbol" class="form-control">
                        <option value="$" <?= $currency_symbol === '$' ? 'selected' : '' ?>>USD ($)</option>
                        <option value="₹" <?= $currency_symbol === '₹' ? 'selected' : '' ?>>INR (₹)</option>
                        <option value="€" <?= $currency_symbol === '€' ? 'selected' : '' ?>>EUR (€)</option>
                        <option value="£" <?= $currency_symbol === '£' ? 'selected' : '' ?>>GBP (£)</option>
                        <option value="¥" <?= $currency_symbol === '¥' ? 'selected' : '' ?>>JPY / CNY (¥)</option>
                        <option value="C$" <?= $currency_symbol === 'C$' ? 'selected' : '' ?>>CAD (C$)</option>
                        <option value="A$" <?= $currency_symbol === 'A$' ? 'selected' : '' ?>>AUD (A$)</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="password" class="form-label">Password</label>
                <div class="password-wrap">
                    <input type="password" id="password" name="password" class="form-control" 
                           placeholder="At least 6 characters" minlength="6" required>
                    <button type="button" class="password-toggle" data-target="password" aria-label="Show password">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                    </button>
                </div>
            </div>

            <div class="form-group">
                <label for="confirm_password" class="form-label">Confirm Password</label>
                <div class="password-wrap">
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" 
                           placeholder="Re-enter your password" minlength="6" required>
                    <button type="button" class="password-toggle" data-target="confirm_password" aria-label="Show password">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                    </button>
                </div>
            </div>

            <div style="margin-top: 1.5rem;">
                <button type="submit" class="btn btn-primary" style="width: 100%; padding: 0.85rem;">Create Free Account &rarr;</button>
            </div>
        </form>

        <div style="text-align: center; margin-top: 1.5rem; border-top: 1px solid var(--border); padding-top: 1rem; color: var(--text-muted); font-size: 0.9rem;">
            Already have an account? <a href="login.php" style="font-weight: 600;">Log in here</a>
        </div>
    </div>
</div>

<?php require_once 'footer.php'; ?>
