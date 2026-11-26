<?php
// profile.php — User Profile & Settings Management for FinSight
require_once 'auth.php'; // Enforce authentication middleware
require_once 'db.php';   // PDO database connection
require_once 'csrf.php'; // CSRF security utility

$user_id = $_SESSION['user_id'];
$error = '';
$success = '';

// Flash message handling
if (isset($_SESSION['flash_success'])) {
    $success = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}
if (isset($_SESSION['flash_error'])) {
    $error = $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

// -----------------------------------------------------------------------------
// Fetch current user details from database
// -----------------------------------------------------------------------------
try {
    $stmt = $pdo->prepare("SELECT id, full_name, email, currency_symbol, created_at FROM users WHERE id = :user_id LIMIT 1");
    $stmt->execute([':user_id' => $user_id]);
    $user = $stmt->fetch();

    if (!$user) {
        header("Location: logout.php");
        exit();
    }
} catch (PDOException $e) {
    die("Error retrieving profile: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}

// -----------------------------------------------------------------------------
// HANDLE POST REQUESTS
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Protection validation for all mutating operations
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_error'] = "Security validation failed: invalid CSRF token.";
        header("Location: profile.php");
        exit();
    }

    $action = trim($_POST['action'] ?? '');

    // 1. UPDATE PROFILE & CURRENCY PREFERENCE
    if ($action === 'update_profile') {
        $full_name = trim($_POST['full_name'] ?? '');
        $currency_symbol = trim($_POST['currency_symbol'] ?? '$');

        $allowed_currencies = ['$', '₹', '€', '£', '¥', 'C$', 'A$'];
        if (!in_array($currency_symbol, $allowed_currencies, true)) {
            $currency_symbol = '$';
        }

        if (empty($full_name)) {
            $error = "Full Name cannot be empty.";
        } else {
            try {
                $up_stmt = $pdo->prepare("
                    UPDATE users 
                    SET full_name = :full_name, currency_symbol = :currency_symbol 
                    WHERE id = :user_id
                ");
                $up_stmt->execute([
                    ':full_name'       => $full_name,
                    ':currency_symbol' => $currency_symbol,
                    ':user_id'         => $user_id
                ]);

                // Immediately reflect app-wide in session without requiring re-login
                $_SESSION['user_name'] = $full_name;
                $_SESSION['currency_symbol'] = $currency_symbol;

                $_SESSION['flash_success'] = "Profile and currency preferences updated successfully!";
                header("Location: profile.php");
                exit();
            } catch (PDOException $e) {
                $error = "Failed to update profile settings. Please try again.";
            }
        }
    }

    // 2. CHANGE PASSWORD
    elseif ($action === 'change_password') {
        $current_password = $_POST['current_password'] ?? '';
        $new_password     = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (empty($current_password) || empty($new_password)) {
            $error = "Please provide both current and new passwords.";
        } elseif (strlen($new_password) < 6) {
            $error = "New password must be at least 6 characters long.";
        } elseif ($new_password !== $confirm_password) {
            $error = "New password and confirmation do not match.";
        } else {
            try {
                // Fetch existing password hash
                $pwd_stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = :user_id LIMIT 1");
                $pwd_stmt->execute([':user_id' => $user_id]);
                $pwd_row = $pwd_stmt->fetch();

                if (!$pwd_row || !password_verify($current_password, $pwd_row['password_hash'])) {
                    $error = "Current password is incorrect.";
                } else {
                    $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
                    $up_pwd = $pdo->prepare("UPDATE users SET password_hash = :hash WHERE id = :user_id");
                    $up_pwd->execute([
                        ':hash'    => $new_hash,
                        ':user_id' => $user_id
                    ]);

                    $_SESSION['flash_success'] = "Password changed successfully!";
                    header("Location: profile.php");
                    exit();
                }
            } catch (PDOException $e) {
                $error = "Failed to update password. Please try again.";
            }
        }
    }

    // 3. DELETE ACCOUNT (CASCADING PURGE)
    elseif ($action === 'delete_account') {
        $confirm_password = $_POST['delete_confirm_password'] ?? '';

        if (empty($confirm_password)) {
            $error = "Password confirmation is required to delete your account.";
        } else {
            try {
                // Verify password before destructive operation
                $chk_stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = :user_id LIMIT 1");
                $chk_stmt->execute([':user_id' => $user_id]);
                $chk_row = $chk_stmt->fetch();

                if (!$chk_row || !password_verify($confirm_password, $chk_row['password_hash'])) {
                    $error = "Incorrect password. Account deletion was aborted.";
                } else {
                    // Foreign keys with ON DELETE CASCADE will cleanly purge related
                    // transactions, budgets, savings goals, and custom categories
                    $del_stmt = $pdo->prepare("DELETE FROM users WHERE id = :user_id");
                    $del_stmt->execute([':user_id' => $user_id]);

                    // Secure session destruction
                    session_unset();
                    if (ini_get("session.use_cookies")) {
                        $params = session_get_cookie_params();
                        setcookie(session_name(), '', time() - 42000,
                            $params["path"], $params["domain"],
                            $params["secure"], $params["httponly"]
                        );
                    }
                    session_destroy();

                    header("Location: register.php?deleted=1");
                    exit();
                }
            } catch (PDOException $e) {
                $error = "An error occurred while deleting your account.";
            }
        }
    }
}

require_once 'header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Profile & Preferences</h1>
        <p class="page-subtitle">Manage your personal account credentials, preferred currency, and security</p>
    </div>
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

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">

    <!-- 1. Profile & Currency Preferences -->
    <div class="card">
        <h2 style="font-size: 1.25rem; font-weight: 700; margin-bottom: 1.25rem; color: #ffffff;">
            Account Details & Currency
        </h2>

        <form action="profile.php" method="POST" autocomplete="off">
            <input type="hidden" name="action" value="update_profile">
            <?php csrf_field(); ?>

            <div class="form-group">
                <label for="email" class="form-label">Email Address (Read-only)</label>
                <input type="email" id="email" class="form-control" 
                       value="<?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?>" disabled
                       style="opacity: 0.65; cursor: not-allowed;">
                <small style="color: var(--text-muted); font-size: 0.8rem;">Email address cannot be changed.</small>
            </div>

            <div class="form-group">
                <label for="full_name" class="form-label">Full Name</label>
                <input type="text" id="full_name" name="full_name" class="form-control" 
                       value="<?= htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8') ?>" required>
            </div>

            <div class="form-group">
                <label for="currency_symbol" class="form-label">Preferred Currency Symbol</label>
                <select id="currency_symbol" name="currency_symbol" class="form-control" required>
                    <option value="₹" <?= $user['currency_symbol'] === '₹' ? 'selected' : '' ?>>₹ (INR — Indian Rupee)</option>
                    <option value="$" <?= $user['currency_symbol'] === '$' ? 'selected' : '' ?>>$ (USD — US Dollar)</option>
                    <option value="€" <?= $user['currency_symbol'] === '€' ? 'selected' : '' ?>>€ (EUR — Euro)</option>
                    <option value="£" <?= $user['currency_symbol'] === '£' ? 'selected' : '' ?>>£ (GBP — British Pound)</option>
                    <option value="¥" <?= $user['currency_symbol'] === '¥' ? 'selected' : '' ?>>¥ (JPY / CNY — Yen / Yuan)</option>
                    <option value="C$" <?= $user['currency_symbol'] === 'C$' ? 'selected' : '' ?>>C$ (CAD — Canadian Dollar)</option>
                    <option value="A$" <?= $user['currency_symbol'] === 'A$' ? 'selected' : '' ?>>A$ (AUD — Australian Dollar)</option>
                </select>
                <small style="color: var(--text-muted); font-size: 0.8rem;">All transactions, budgets, and reports update immediately to this currency.</small>
            </div>

            <div style="margin-top: 1.5rem; text-align: right;">
                <button type="submit" class="btn btn-primary">Save Preferences</button>
            </div>
        </form>
    </div>

    <!-- 2. Security & Password Change -->
    <div class="card">
        <h2 style="font-size: 1.25rem; font-weight: 700; margin-bottom: 1.25rem; color: #ffffff;">
            Update Password
        </h2>

        <form action="profile.php" method="POST" autocomplete="off">
            <input type="hidden" name="action" value="change_password">
            <?php csrf_field(); ?>

            <div class="form-group">
                <label for="current_password" class="form-label">Current Password</label>
                <input type="password" id="current_password" name="current_password" class="form-control" 
                       placeholder="Enter current password" required>
            </div>

            <div class="form-group">
                <label for="new_password" class="form-label">New Password</label>
                <input type="password" id="new_password" name="new_password" class="form-control" 
                       placeholder="Minimum 6 characters" minlength="6" required>
            </div>

            <div class="form-group">
                <label for="confirm_password" class="form-label">Confirm New Password</label>
                <input type="password" id="confirm_password" name="confirm_password" class="form-control" 
                       placeholder="Re-enter new password" minlength="6" required>
            </div>

            <div style="margin-top: 1.5rem; text-align: right;">
                <button type="submit" class="btn btn-primary">Change Password</button>
            </div>
        </form>
    </div>

</div>

<!-- 3. Danger Zone: Delete Account -->
<div class="card" style="border: 1px solid rgba(239, 68, 68, 0.35); background-color: rgba(239, 68, 68, 0.05); margin-bottom: 2rem;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 1.5rem; flex-wrap: wrap;">
        <div>
            <h2 style="font-size: 1.2rem; font-weight: 700; color: var(--expense); margin-bottom: 0.35rem;">
                Danger Zone: Delete Account
            </h2>
            <p style="color: var(--text-secondary); font-size: 0.9rem; max-width: 600px;">
                Permanently purge your account and all associated transactions, budgets, and savings goals. This action is irreversible.
            </p>
        </div>

        <form action="profile.php" method="POST" 
              onsubmit="return confirm('WARNING: Are you absolutely sure you want to permanently delete your account and all financial records? This action CANNOT be undone.');">
            <input type="hidden" name="action" value="delete_account">
            <?php csrf_field(); ?>

            <div style="display: flex; gap: 0.75rem; align-items: center; flex-wrap: wrap;">
                <input type="password" name="delete_confirm_password" class="form-control" 
                       placeholder="Enter password to confirm" style="width: 220px;" required>
                <button type="submit" class="btn btn-danger" style="white-space: nowrap;">
                    Delete My Account
                </button>
            </div>
        </form>
    </div>
</div>

<?php require_once 'footer.php'; ?>
