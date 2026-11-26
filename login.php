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

<div style="max-width: 440px; margin: 3rem auto;">
    <div class="card">
        <div style="text-align: center; margin-bottom: 1.5rem;">
            <h1 class="page-title" style="font-size: 1.75rem; margin-bottom: 0.5rem;">Welcome Back</h1>
            <p class="page-subtitle">Log in to view and manage your financial plans</p>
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
                <input type="password" id="password" name="password" class="form-control" 
                       placeholder="Enter your password" required>
            </div>

            <div style="margin-top: 1.5rem;">
                <button type="submit" class="btn btn-primary" style="width: 100%;">Sign In</button>
            </div>
        </form>

        <div style="text-align: center; margin-top: 1.5rem; border-top: 1px solid var(--border); padding-top: 1rem; color: var(--text-muted); font-size: 0.9rem;">
            Don't have an account yet? <a href="register.php" style="font-weight: 600;">Sign up here</a>
        </div>
    </div>
</div>

<?php require_once 'footer.php'; ?>
