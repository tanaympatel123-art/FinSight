<?php
// savings.php — Savings Goals Tracker for FinSight
require_once 'auth.php'; // Enforce authentication middleware
require_once 'db.php';   // PDO database connection
require_once 'csrf.php'; // CSRF security utility

$user_id = $_SESSION['user_id'];
$currency_symbol = $_SESSION['currency_symbol'] ?? '$';

$error = '';
$success = '';

// Handle flash messages from session
if (isset($_SESSION['flash_success'])) {
    $success = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}
if (isset($_SESSION['flash_error'])) {
    $error = $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

// -----------------------------------------------------------------------------
// CSRF VALIDATION: Validate token for all POST requests
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_error'] = "Security validation failed: invalid CSRF token.";
        header("Location: savings.php");
        exit();
    }
}

// -----------------------------------------------------------------------------
// CREATE GOAL LOGIC: Add a new savings goal
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create') {
    $title          = trim($_POST['title'] ?? '');
    $target_amount  = filter_input(INPUT_POST, 'target_amount', FILTER_VALIDATE_FLOAT);
    $initial_amount = filter_input(INPUT_POST, 'initial_amount', FILTER_VALIDATE_FLOAT);
    $target_date    = trim($_POST['target_date'] ?? '');
    $is_locked      = isset($_POST['is_locked']) ? 1 : 0;

    if ($initial_amount === false || $initial_amount < 0) {
        $initial_amount = 0.00;
    }

    if (empty($title)) {
        $error = "Please provide a title for your savings goal.";
    } elseif ($target_amount === false || $target_amount <= 0) {
        $error = "Target amount must be a positive number greater than zero.";
    } else {
        $date_value = null;
        if (!empty($target_date)) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $target_date)) {
                $date_value = $target_date;
            } else {
                $error = "Please enter a valid target date (YYYY-MM-DD).";
            }
        }

        if (empty($error)) {
            try {
                $status = ($initial_amount >= $target_amount) ? 'achieved' : 'in_progress';
                $stmt = $pdo->prepare("
                    INSERT INTO savings_goals (user_id, title, target_amount, current_amount, target_date, status, is_locked)
                    VALUES (:user_id, :title, :target_amount, :current_amount, :target_date, :status, :is_locked)
                ");
                $stmt->execute([
                    ':user_id'        => $user_id,
                    ':title'          => $title,
                    ':target_amount'  => $target_amount,
                    ':current_amount' => $initial_amount,
                    ':target_date'    => $date_value,
                    ':status'         => $status,
                    ':is_locked'      => $is_locked
                ]);

                $_SESSION['flash_success'] = "Savings goal created successfully!" . ($is_locked ? " (Locked in Vault)" : "");
                header("Location: savings.php");
                exit();
            } catch (PDOException $e) {
                $error = "Failed to create savings goal. Please try again.";
            }
        }
    }
}

// -----------------------------------------------------------------------------
// LOCK GOAL LOGIC: Secure goal into Vault
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'lock_goal') {
    $lock_id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if ($lock_id) {
        $l_stmt = $pdo->prepare("UPDATE savings_goals SET is_locked = 1 WHERE id = :lid AND user_id = :luid");
        $l_stmt->execute([':lid' => $lock_id, ':luid' => $user_id]);
        $_SESSION['flash_success'] = "Goal has been locked into the Vault!";
    }
    header("Location: savings.php");
    exit();
}

// -----------------------------------------------------------------------------
// ADD FUNDS LOGIC: Increase current_amount for a goal
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_funds') {
    $goal_id    = filter_input(INPUT_POST, 'goal_id', FILTER_VALIDATE_INT);
    $add_amount = filter_input(INPUT_POST, 'add_amount', FILTER_VALIDATE_FLOAT);

    if (!$goal_id) {
        $error = "Invalid goal selected.";
    } elseif ($add_amount === false || $add_amount <= 0) {
        $error = "Contribution amount must be greater than zero.";
    } else {
        try {
            // Update current amount and automatically mark achieved if target reached
            $update_stmt = $pdo->prepare("
                UPDATE savings_goals 
                SET current_amount = current_amount + :add_amount1,
                    status = CASE 
                        WHEN (current_amount + :add_amount2) >= target_amount THEN 'achieved' 
                        ELSE status 
                    END
                WHERE id = :id AND user_id = :user_id
            ");
            
            $update_stmt->execute([
                ':add_amount1' => $add_amount,
                ':add_amount2' => $add_amount,
                ':id'          => $goal_id,
                ':user_id'     => $user_id
            ]);

            if ($update_stmt->rowCount() > 0) {
                $success_msg = "Added " . htmlspecialchars($currency_symbol) . number_format($add_amount, 2) . " to your savings goal!";

                // Check if goal reached achieved and was linked to Discipline Mode
                $chk_achieved = $pdo->prepare("SELECT status FROM savings_goals WHERE id = :chk_gid AND user_id = :chk_uid LIMIT 1");
                $chk_achieved->execute([':chk_gid' => $goal_id, ':chk_uid' => $user_id]);
                if ($chk_achieved->fetchColumn() === 'achieved') {
                    $u_chk = $pdo->prepare("SELECT discipline_goal_id FROM users WHERE id = :chk_u LIMIT 1");
                    $u_chk->execute([':chk_u' => $user_id]);
                    if ((int)$u_chk->fetchColumn() === $goal_id) {
                        $unfreeze = $pdo->prepare("UPDATE users SET discipline_goal_id = NULL WHERE id = :unfreeze_uid");
                        $unfreeze->execute([':unfreeze_uid' => $user_id]);
                        $success_msg .= " 🏆 Goal reached 100%! Savings Discipline Mode (Expense Freeze) has been automatically unlocked!";
                    }
                }

                $_SESSION['flash_success'] = $success_msg;
            } else {
                $_SESSION['flash_error'] = "Goal could not be updated or unauthorized.";
            }
        } catch (PDOException $e) {
            $_SESSION['flash_error'] = "Error updating savings goal.";
        }
    }
    header("Location: savings.php");
    exit();
}

// -----------------------------------------------------------------------------
// DELETE LOGIC: Remove a goal (Prevented if is_locked = 1 AND status != 'achieved')
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $goal_id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if ($goal_id) {
        try {
            // Guardrail check: Prevent deleting locked active goals
            $chk_lock = $pdo->prepare("SELECT is_locked, status FROM savings_goals WHERE id = :chk_id AND user_id = :chk_uid LIMIT 1");
            $chk_lock->execute([':chk_id' => $goal_id, ':chk_uid' => $user_id]);
            $goal_row = $chk_lock->fetch();

            if ($goal_row && $goal_row['is_locked'] == 1 && $goal_row['status'] !== 'achieved') {
                $_SESSION['flash_error'] = "Vault Lock Active: This goal is locked and cannot be deleted until achieved.";
            } else {
                $del_stmt = $pdo->prepare("DELETE FROM savings_goals WHERE id = :id AND user_id = :user_id");
                $del_stmt->execute([
                    ':id'      => $goal_id,
                    ':user_id' => $user_id
                ]);

                if ($del_stmt->rowCount() > 0) {
                    $_SESSION['flash_success'] = "Savings goal deleted.";
                } else {
                    $_SESSION['flash_error'] = "Savings goal not found.";
                }
            }
        } catch (PDOException $e) {
            $_SESSION['flash_error'] = "Error deleting savings goal.";
        }
    }
    header("Location: savings.php");
    exit();
}

// -----------------------------------------------------------------------------
// DATA FETCHING: User's savings goals
// -----------------------------------------------------------------------------
$goals = [];
$total_target_amount = 0.00;
$total_saved_amount  = 0.00;
$achieved_count      = 0;

try {
    $goals_stmt = $pdo->prepare("
        SELECT id, title, target_amount, current_amount, target_date, status, is_locked, created_at
        FROM savings_goals
        WHERE user_id = :user_id
        ORDER BY FIELD(status, 'in_progress', 'achieved', 'cancelled'), target_date ASC, id DESC
    ");
    $goals_stmt->execute([':user_id' => $user_id]);
    $goals = $goals_stmt->fetchAll();

    foreach ($goals as $g) {
        $total_target_amount += (float)$g['target_amount'];
        $total_saved_amount  += (float)$g['current_amount'];
        if ($g['status'] === 'achieved') {
            $achieved_count++;
        }
    }
} catch (PDOException $e) {
    $error = "Unable to load savings goals.";
}

$overall_progress = ($total_target_amount > 0) 
    ? min(100, round(($total_saved_amount / $total_target_amount) * 100, 1)) 
    : 0;

require_once 'header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Savings Goals</h1>
        <p class="page-subtitle">Set financial milestones, track your progress, and celebrate achievements</p>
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

<!-- Summary Metric Cards -->
<div class="metrics-grid">
    <div class="card">
        <div class="card-title">Total Saved</div>
        <div class="card-value income">
            <?= htmlspecialchars($currency_symbol) ?><?= number_format($total_saved_amount, 2) ?>
        </div>
    </div>
    <div class="card">
        <div class="card-title">Total Target Goal</div>
        <div class="card-value">
            <?= htmlspecialchars($currency_symbol) ?><?= number_format($total_target_amount, 2) ?>
        </div>
    </div>
    <div class="card">
        <div class="card-title">Overall Progress</div>
        <div class="card-value income">
            <?= $overall_progress ?>%
        </div>
        <div class="progress-bar-bg" style="margin-top: 0.75rem;">
            <div class="progress-bar-fill safe" style="width: <?= $overall_progress ?>%;"></div>
        </div>
    </div>
</div>

<!-- Create New Savings Goal Form Card -->
<div class="card" style="margin-bottom: 2rem;">
    <h2 style="font-size: 1.25rem; font-weight: 700; margin-bottom: 1.25rem; color: var(--bg-dark);">Create New Savings Goal</h2>

    <form action="savings.php" method="POST" autocomplete="off">
        <input type="hidden" name="action" value="create">
        <?php csrf_field(); ?>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label for="title" class="form-label">Goal Title</label>
                <input type="text" id="title" name="title" class="form-control" 
                       placeholder="e.g. Emergency Fund, New Laptop, Vacation" maxlength="100" required>
            </div>

            <div class="form-group">
                <label for="target_amount" class="form-label">Target Amount (<?= htmlspecialchars($currency_symbol) ?>)</label>
                <input type="number" id="target_amount" name="target_amount" class="form-control" 
                       step="0.01" min="0.01" placeholder="e.g. 1500.00" required>
            </div>

            <div class="form-group">
                <label for="initial_amount" class="form-label">Initial Amount Saved (<?= htmlspecialchars($currency_symbol) ?>)</label>
                <input type="number" id="initial_amount" name="initial_amount" class="form-control" 
                       step="0.01" min="0" placeholder="0.00" value="0.00">
            </div>

            <div class="form-group">
                <label for="target_date" class="form-label">Target Date (Optional)</label>
                <input type="date" id="target_date" name="target_date" class="form-control" 
                       min="<?= date('Y-m-d') ?>">
            </div>
        </div>

        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 1.25rem; flex-wrap: wrap; gap: 0.75rem;">
            <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.88rem; color: var(--text-primary); cursor: pointer;">
                <input type="checkbox" name="is_locked" value="1" style="width: 17px; height: 17px; accent-color: var(--primary);">
                🔒 <strong>Vault Lock:</strong> Prevent accidental deletion until milestone reaches 100%
            </label>
            <button type="submit" class="btn btn-primary">Create Goal</button>
        </div>
    </form>
</div>

<!-- Active Savings Goals Table Card -->
<div class="card">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
        <h2 style="font-size: 1.25rem; font-weight: 700; color: var(--bg-dark);">Your Savings Goals</h2>
        <span style="color: var(--text-muted); font-size: 0.9rem; font-weight: 500;">
            <?= count($goals) ?> Goal<?= count($goals) === 1 ? '' : 's' ?> (<?= $achieved_count ?> Achieved)
        </span>
    </div>

    <?php if (empty($goals)): ?>
        <div style="text-align: center; padding: 3rem 1rem; color: var(--text-muted);">
            <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom: 1rem; opacity: 0.5;">
                <path d="M19 5c-1.5 0-2.8 1.4-3 2-3.5-1.5-11-.3-11 5 0 1.8 0 3 2 4.5V20h4v-2h3v2h4v-4c1-.5 1.7-1 2-1.8.5-1.5.3-3.2-.5-4.2 1.3-1.3 1.5-3.3.5-4.5z"></path>
                <path d="M16 9h.01"></path>
            </svg>
            <p style="font-size: 1.1rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 0.25rem;">No savings goals set yet</p>
            <p style="font-size: 0.95rem;">Define a target amount and start depositing funds toward your milestones.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Goal Title</th>
                        <th style="text-align: right;">Target</th>
                        <th style="text-align: right;">Current Saved</th>
                        <th style="width: 25%;">Progress</th>
                        <th>Target Date</th>
                        <th>Status</th>
                        <th style="width: 200px;">Add Funds</th>
                        <th style="text-align: center; width: 80px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($goals as $g): 
                        $target  = (float)$g['target_amount'];
                        $current = (float)$g['current_amount'];
                        $pct     = $target > 0 ? round(($current / $target) * 100, 1) : 0;
                        $is_achieved = ($g['status'] === 'achieved' || $pct >= 100);
                    ?>
                        <tr>
                            <td style="font-weight: 600; color: #ffffff;">
                                <?= htmlspecialchars($g['title'], ENT_QUOTES, 'UTF-8') ?>
                                <?php if (!empty($g['is_locked'])): ?>
                                    <span title="Vault Locked: Cannot be deleted until 100% achieved" style="margin-left: 0.35rem; font-size: 0.85rem; cursor: help;">🔒</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right; font-weight: 600;">
                                <?= htmlspecialchars($currency_symbol) ?><?= number_format($target, 2) ?>
                            </td>
                            <td style="text-align: right; font-weight: 700; color: var(--income);">
                                <?= htmlspecialchars($currency_symbol) ?><?= number_format($current, 2) ?>
                            </td>
                            <td>
                                <div style="display: flex; justify-content: space-between; font-size: 0.8rem; margin-bottom: 0.25rem; font-weight: 600;">
                                    <span><?= min(100, $pct) ?>%</span>
                                    <span><?= htmlspecialchars($currency_symbol) ?><?= number_format($current, 2) ?> / <?= htmlspecialchars($currency_symbol) ?><?= number_format($target, 2) ?></span>
                                </div>
                                <div class="progress-bar-bg">
                                    <div class="progress-bar-fill <?= $is_achieved ? 'safe' : 'safe' ?>" 
                                         style="width: <?= min(100, $pct) ?>%; background-color: <?= $is_achieved ? '#10b981' : '#3b82f6' ?>;">
                                    </div>
                                </div>
                            </td>
                            <td style="font-size: 0.9rem; color: var(--text-secondary); white-space: nowrap;">
                                <?php if (!empty($g['target_date'])): ?>
                                    <?= htmlspecialchars(date('M d, Y', strtotime($g['target_date'])), ENT_QUOTES, 'UTF-8') ?>
                                <?php else: ?>
                                    <span style="color: var(--text-muted); font-style: italic;">No deadline</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($is_achieved): ?>
                                    <span class="badge badge-income" style="background-color: #ecfdf5; color: #059669; font-weight: 700;">
                                        Achieved
                                    </span>
                                <?php else: ?>
                                    <span class="badge" style="background-color: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe;">
                                        In Progress
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <!-- Quick Add Funds Form -->
                                <form action="savings.php" method="POST" style="display: flex; gap: 0.4rem; align-items: center;">
                                    <input type="hidden" name="action" value="add_funds">
                                    <input type="hidden" name="goal_id" value="<?= (int)$g['id'] ?>">
                                    <?php csrf_field(); ?>
                                    <input type="number" name="add_amount" class="form-control" 
                                           style="padding: 0.35rem 0.5rem; font-size: 0.85rem; width: 90px;" 
                                           step="0.01" min="0.01" placeholder="+ 50" required>
                                    <button type="submit" class="btn btn-primary" style="padding: 0.35rem 0.65rem; font-size: 0.8rem; white-space: nowrap;">
                                        Deposit
                                    </button>
                                </form>
                            </td>
                            <td style="text-align: center; white-space: nowrap;">
                                <?php if (!empty($g['is_locked']) && !$is_achieved): ?>
                                    <button type="button" class="btn btn-secondary" disabled 
                                            style="padding: 0.35rem 0.65rem; font-size: 0.8rem; opacity: 0.45; cursor: not-allowed;" 
                                            title="Vault Locked until 100% achieved">
                                        🔒 Locked
                                    </button>
                                <?php else: ?>
                                    <?php if (empty($g['is_locked']) && !$is_achieved): ?>
                                        <form action="savings.php" method="POST" style="display: inline;"
                                              onsubmit="return confirm('Lock <?= htmlspecialchars($g['title'], ENT_QUOTES, 'UTF-8') ?> into Vault? It cannot be deleted until achieved.');">
                                            <input type="hidden" name="action" value="lock_goal">
                                            <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                                            <?php csrf_field(); ?>
                                            <button type="submit" class="btn btn-secondary" style="padding: 0.35rem 0.55rem; font-size: 0.8rem;" title="Lock in Vault">
                                                🔒
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <form action="savings.php" method="POST" style="display: inline;"
                                          onsubmit="return confirm('Delete the savings goal: <?= htmlspecialchars($g['title'], ENT_QUOTES, 'UTF-8') ?>?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                                        <?php csrf_field(); ?>
                                        <button type="submit" class="btn btn-danger" style="padding: 0.35rem 0.65rem; font-size: 0.8rem;">
                                            Delete
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once 'footer.php'; ?>
