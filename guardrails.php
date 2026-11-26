<?php
// guardrails.php — Behavioral Finance & Smart Guardrails Hub for FinSight
require_once 'auth.php'; // Enforce authentication middleware
require_once 'db.php';   // PDO database connection
require_once 'csrf.php'; // CSRF security utility

$user_id = $_SESSION['user_id'];
$currency_symbol = $_SESSION['currency_symbol'] ?? '$';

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
// 1. Fetch Current User Details (Limits, Discipline Mode, Hash)
// -----------------------------------------------------------------------------
$user_stmt = $pdo->prepare("
    SELECT id, full_name, password_hash, currency_symbol, daily_spend_limit, strict_daily_lock, discipline_goal_id 
    FROM users 
    WHERE id = :uid_fetch 
    LIMIT 1
");
$user_stmt->execute([':uid_fetch' => $user_id]);
$current_user = $user_stmt->fetch();

if (!$current_user) {
    header("Location: logout.php");
    exit();
}

// -----------------------------------------------------------------------------
// 2. Automatically sync Discipline Goal status if already achieved
// -----------------------------------------------------------------------------
if (!empty($current_user['discipline_goal_id'])) {
    $chk_disc_stmt = $pdo->prepare("
        SELECT id, title, target_amount, current_amount, status 
        FROM savings_goals 
        WHERE id = :dgoal_id AND user_id = :dgoal_uid 
        LIMIT 1
    ");
    $chk_disc_stmt->execute([
        ':dgoal_id'  => $current_user['discipline_goal_id'],
        ':dgoal_uid' => $user_id
    ]);
    $discipline_goal = $chk_disc_stmt->fetch();

    if (!$discipline_goal || $discipline_goal['status'] === 'achieved') {
        // Goal achieved or removed: automatically clear discipline lock
        $clear_stmt = $pdo->prepare("UPDATE users SET discipline_goal_id = NULL WHERE id = :uid_clear");
        $clear_stmt->execute([':uid_clear' => $user_id]);
        $current_user['discipline_goal_id'] = null;
        $discipline_goal = null;
    }
} else {
    $discipline_goal = null;
}

// -----------------------------------------------------------------------------
// 3. Handle POST Actions (Protected with CSRF and scoped by user_id)
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_error'] = "Security validation failed: invalid CSRF token.";
        header("Location: guardrails.php");
        exit();
    }

    $action = trim($_POST['action'] ?? '');

    // ACTION: Set / Clear Daily Spend Limit Controls
    if ($action === 'save_daily_limit') {
        $clear_limit = isset($_POST['clear_limit']);
        if ($clear_limit) {
            $up_limit_stmt = $pdo->prepare("
                UPDATE users 
                SET daily_spend_limit = NULL, strict_daily_lock = 0 
                WHERE id = :uid_save_limit
            ");
            $up_limit_stmt->execute([':uid_save_limit' => $user_id]);
            $_SESSION['flash_success'] = "Daily spend limit has been disabled.";
        } else {
            $new_limit = filter_input(INPUT_POST, 'daily_spend_limit', FILTER_VALIDATE_FLOAT);
            $strict_lock = isset($_POST['strict_daily_lock']) ? 1 : 0;

            if ($new_limit === false || $new_limit <= 0) {
                $_SESSION['flash_error'] = "Daily spend limit must be a positive number greater than zero.";
            } else {
                $up_limit_stmt = $pdo->prepare("
                    UPDATE users 
                    SET daily_spend_limit = :new_limit, strict_daily_lock = :strict_lock 
                    WHERE id = :uid_save_limit
                ");
                $up_limit_stmt->execute([
                    ':new_limit'        => $new_limit,
                    ':strict_lock'      => $strict_lock,
                    ':uid_save_limit'   => $user_id
                ]);
                $_SESSION['flash_success'] = "Daily spend limit updated successfully!";
            }
        }
        header("Location: guardrails.php");
        exit();
    }

    // ACTION: Activate Savings Discipline Mode (Expense Freeze)
    elseif ($action === 'activate_discipline') {
        $goal_id = filter_input(INPUT_POST, 'discipline_goal_id', FILTER_VALIDATE_INT);
        if (!$goal_id) {
            $_SESSION['flash_error'] = "Please select an active savings goal.";
        } else {
            // Verify goal belongs to user and is in_progress
            $v_goal = $pdo->prepare("
                SELECT id, title FROM savings_goals 
                WHERE id = :gid_act AND user_id = :uid_act AND status = 'in_progress' 
                LIMIT 1
            ");
            $v_goal->execute([':gid_act' => $goal_id, ':uid_act' => $user_id]);
            $valid_goal = $v_goal->fetch();

            if (!$valid_goal) {
                $_SESSION['flash_error'] = "Selected savings goal is invalid or already achieved.";
            } else {
                $act_stmt = $pdo->prepare("UPDATE users SET discipline_goal_id = :gid_set WHERE id = :uid_set");
                $act_stmt->execute([':gid_set' => $goal_id, ':uid_set' => $user_id]);
                $_SESSION['flash_success'] = "Discipline Mode activated! Expenses are frozen until '" . htmlspecialchars($valid_goal['title'], ENT_QUOTES, 'UTF-8') . "' is achieved.";
            }
        }
        header("Location: guardrails.php");
        exit();
    }

    // ACTION: Unlock Discipline Mode Early with Password
    elseif ($action === 'unlock_discipline_early') {
        $confirm_pwd = $_POST['unlock_password'] ?? '';
        if (empty($confirm_pwd)) {
            $_SESSION['flash_error'] = "Password is required to prematurely unlock Discipline Mode.";
        } elseif (!password_verify($confirm_pwd, $current_user['password_hash'])) {
            $_SESSION['flash_error'] = "Incorrect password. Discipline Mode remains locked.";
        } else {
            $unlock_stmt = $pdo->prepare("UPDATE users SET discipline_goal_id = NULL WHERE id = :uid_unlock");
            $unlock_stmt->execute([':uid_unlock' => $user_id]);
            $_SESSION['flash_success'] = "Savings Discipline Mode has been unlocked.";
        }
        header("Location: guardrails.php");
        exit();
    }

    // ACTION: Add Item to Impulse-Buy Cooling-Off Queue
    elseif ($action === 'add_cooling_item') {
        $item_name   = trim($_POST['item_name'] ?? '');
        $amount      = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);
        $category_id = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
        $cooldown    = trim($_POST['cooldown_duration'] ?? '24_hours');

        if (empty($item_name)) {
            $_SESSION['flash_error'] = "Please provide an item or purchase name.";
        } elseif ($amount === false || $amount <= 0) {
            $_SESSION['flash_error'] = "Amount must be a positive number greater than zero.";
        } elseif (!$category_id) {
            $_SESSION['flash_error'] = "Please select a valid expense category.";
        } else {
            // Verify category
            $cat_v = $pdo->prepare("
                SELECT id FROM categories 
                WHERE id = :cid_chk AND type = 'expense' AND (user_id IS NULL OR user_id = :uid_cat_chk)
                LIMIT 1
            ");
            $cat_v->execute([':cid_chk' => $category_id, ':uid_cat_chk' => $user_id]);
            if (!$cat_v->fetch()) {
                $_SESSION['flash_error'] = "Invalid expense category selected.";
            } else {
                $interval_sql = 'INTERVAL 24 HOUR';
                if ($cooldown === '1_min') {
                    $interval_sql = 'INTERVAL 1 MINUTE';
                } elseif ($cooldown === '48_hours') {
                    $interval_sql = 'INTERVAL 48 HOUR';
                }

                $ins_q_stmt = $pdo->prepare("
                    INSERT INTO cooling_queue (user_id, category_id, item_name, amount, unlock_at, status)
                    VALUES (:uid_ins_q, :cid_ins_q, :name_ins_q, :amt_ins_q, DATE_ADD(NOW(), $interval_sql), 'waiting')
                ");
                $ins_q_stmt->execute([
                    ':uid_ins_q'  => $user_id,
                    ':cid_ins_q'  => $category_id,
                    ':name_ins_q' => $item_name,
                    ':amt_ins_q'  => $amount
                ]);
                $_SESSION['flash_success'] = "Impulse purchase placed into cooling-off queue. Let your willpower do the work!";
            }
        }
        header("Location: guardrails.php");
        exit();
    }

    // ACTION: Buy & Log Expired Queue Item
    elseif ($action === 'buy_cooling_item') {
        $queue_id = filter_input(INPUT_POST, 'queue_id', FILTER_VALIDATE_INT);
        if ($queue_id) {
            $q_item_stmt = $pdo->prepare("
                SELECT id, category_id, item_name, amount, unlock_at, status 
                FROM cooling_queue 
                WHERE id = :qid_buy AND user_id = :uid_buy AND status = 'waiting' 
                LIMIT 1
            ");
            $q_item_stmt->execute([':qid_buy' => $queue_id, ':uid_buy' => $user_id]);
            $q_item = $q_item_stmt->fetch();

            if (!$q_item) {
                $_SESSION['flash_error'] = "Item not found or already processed.";
            } elseif (strtotime($q_item['unlock_at']) > time()) {
                $_SESSION['flash_error'] = "Cooling-off period has not expired yet! Stay patient.";
            } else {
                // Log real expense into transactions
                $tx_ins = $pdo->prepare("
                    INSERT INTO transactions (user_id, category_id, amount, type, transaction_date, description)
                    VALUES (:uid_tx_buy, :cid_tx_buy, :amt_tx_buy, 'expense', CURDATE(), :desc_tx_buy)
                ");
                $tx_ins->execute([
                    ':uid_tx_buy'  => $user_id,
                    ':cid_tx_buy'  => $q_item['category_id'],
                    ':amt_tx_buy'  => $q_item['amount'],
                    ':desc_tx_buy' => 'Purchased after cooling off: ' . $q_item['item_name']
                ]);

                // Update queue status
                $q_up = $pdo->prepare("UPDATE cooling_queue SET status = 'purchased' WHERE id = :qid_up_buy AND user_id = :uid_up_buy");
                $q_up->execute([':qid_up_buy' => $queue_id, ':uid_up_buy' => $user_id]);

                $_SESSION['flash_success'] = "Item purchased and logged to your transactions.";
            }
        }
        header("Location: guardrails.php");
        exit();
    }

    // ACTION: Resist & Save Expired Queue Item
    elseif ($action === 'resist_cooling_item') {
        $queue_id = filter_input(INPUT_POST, 'queue_id', FILTER_VALIDATE_INT);
        $target_goal_id = filter_input(INPUT_POST, 'target_goal_id', FILTER_VALIDATE_INT);

        if (!$queue_id || !$target_goal_id) {
            $_SESSION['flash_error'] = "Please select a valid item and savings goal.";
        } else {
            $q_item_stmt = $pdo->prepare("
                SELECT id, item_name, amount, unlock_at, status 
                FROM cooling_queue 
                WHERE id = :qid_res AND user_id = :uid_res AND status = 'waiting' 
                LIMIT 1
            ");
            $q_item_stmt->execute([':qid_res' => $queue_id, ':uid_res' => $user_id]);
            $q_item = $q_item_stmt->fetch();

            if (!$q_item) {
                $_SESSION['flash_error'] = "Item not found or already processed.";
            } elseif (strtotime($q_item['unlock_at']) > time()) {
                $_SESSION['flash_error'] = "Cooling-off timer is still active.";
            } else {
                // Verify savings goal
                $g_chk = $pdo->prepare("SELECT id, title, target_amount, current_amount FROM savings_goals WHERE id = :gid_res AND user_id = :uid_gres LIMIT 1");
                $g_chk->execute([':gid_res' => $target_goal_id, ':uid_gres' => $user_id]);
                $goal_row = $g_chk->fetch();

                if (!$goal_row) {
                    $_SESSION['flash_error'] = "Savings goal not found.";
                } else {
                    $item_amt = (float)$q_item['amount'];

                    // Deposit amount into savings goal and mark achieved if goal reached
                    $up_goal_stmt = $pdo->prepare("
                        UPDATE savings_goals 
                        SET current_amount = current_amount + :amt_deposit,
                            status = CASE WHEN (current_amount + :amt_deposit_chk) >= target_amount THEN 'achieved' ELSE status END
                        WHERE id = :gid_deposit AND user_id = :uid_deposit
                    ");
                    $up_goal_stmt->execute([
                        ':amt_deposit'     => $item_amt,
                        ':amt_deposit_chk' => $item_amt,
                        ':gid_deposit'     => $target_goal_id,
                        ':uid_deposit'     => $user_id
                    ]);

                    // If goal reached achieved and matches discipline_goal_id, clear discipline lock
                    if (!empty($current_user['discipline_goal_id']) && (int)$current_user['discipline_goal_id'] === $target_goal_id) {
                        $c_chk = $pdo->prepare("SELECT status FROM savings_goals WHERE id = :gid_cchk AND user_id = :uid_cchk LIMIT 1");
                        $c_chk->execute([':gid_cchk' => $target_goal_id, ':uid_cchk' => $user_id]);
                        if ($c_chk->fetchColumn() === 'achieved') {
                            $cl_stmt = $pdo->prepare("UPDATE users SET discipline_goal_id = NULL WHERE id = :uid_dcl");
                            $cl_stmt->execute([':uid_dcl' => $user_id]);
                        }
                    }

                    // Update queue status
                    $q_up_res = $pdo->prepare("UPDATE cooling_queue SET status = 'resisted' WHERE id = :qid_up_res AND user_id = :uid_up_res");
                    $q_up_res->execute([':qid_up_res' => $queue_id, ':uid_up_res' => $user_id]);

                    $_SESSION['flash_success'] = "Awesome willpower! " . htmlspecialchars($currency_symbol) . number_format($item_amt, 2) . " was redirected directly into your '" . htmlspecialchars($goal_row['title'], ENT_QUOTES, 'UTF-8') . "' savings goal!";
                }
            }
        }
        header("Location: guardrails.php");
        exit();
    }
}

// -----------------------------------------------------------------------------
// 4. Calculate Today's Expenses Total vs. Daily Spend Limit
// -----------------------------------------------------------------------------
$today_spent = 0.00;
try {
    $today_stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount), 0.00) 
        FROM transactions 
        WHERE user_id = :uid_today 
          AND type = 'expense' 
          AND transaction_date = CURDATE()
    ");
    $today_stmt->execute([':uid_today' => $user_id]);
    $today_spent = (float)$today_stmt->fetchColumn();
} catch (PDOException $e) {
    // Fallback
}

$daily_limit = $current_user['daily_spend_limit'] !== null ? (float)$current_user['daily_spend_limit'] : null;
$remaining_allowance = ($daily_limit !== null) ? ($daily_limit - $today_spent) : null;
$daily_pct = ($daily_limit !== null && $daily_limit > 0) ? round(($today_spent / $daily_limit) * 100, 1) : 0;

// -----------------------------------------------------------------------------
// 5. Fetch Active Savings Goals for Discipline & Cooling Actions
// -----------------------------------------------------------------------------
$active_goals = [];
try {
    $g_stmt = $pdo->prepare("
        SELECT id, title, target_amount, current_amount, status 
        FROM savings_goals 
        WHERE user_id = :uid_active_goals AND status = 'in_progress'
        ORDER BY title ASC
    ");
    $g_stmt->execute([':uid_active_goals' => $user_id]);
    $active_goals = $g_stmt->fetchAll();
} catch (PDOException $e) {
    // Fallback
}

// -----------------------------------------------------------------------------
// 6. Fetch Expense Categories for Cooling-Off Queue
// -----------------------------------------------------------------------------
$expense_categories = [];
try {
    $cat_stmt = $pdo->prepare("
        SELECT id, name 
        FROM categories 
        WHERE type = 'expense' AND (user_id IS NULL OR user_id = :uid_exp_cats)
        ORDER BY name ASC
    ");
    $cat_stmt->execute([':uid_exp_cats' => $user_id]);
    $expense_categories = $cat_stmt->fetchAll();
} catch (PDOException $e) {
    // Fallback
}

// -----------------------------------------------------------------------------
// 7. Fetch Cooling Queue Items
// -----------------------------------------------------------------------------
$waiting_items = [];
$resolved_items = [];
try {
    $q_stmt = $pdo->prepare("
        SELECT q.id, q.item_name, q.amount, q.unlock_at, q.status, q.created_at, q.category_id,
               c.name AS category_name, c.color_code,
               TIMESTAMPDIFF(SECOND, NOW(), q.unlock_at) AS seconds_remaining
        FROM cooling_queue q
        JOIN categories c ON q.category_id = c.id
        WHERE q.user_id = :uid_q_fetch
        ORDER BY (q.status = 'waiting') DESC, q.unlock_at ASC
    ");
    $q_stmt->execute([':uid_q_fetch' => $user_id]);
    $all_queue = $q_stmt->fetchAll();

    foreach ($all_queue as $it) {
        if ($it['status'] === 'waiting') {
            $waiting_items[] = $it;
        } else {
            $resolved_items[] = $it;
        }
    }
} catch (PDOException $e) {
    // Fallback
}

require_once 'header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Smart Guardrails & Behavioral Hub</h1>
        <p class="page-subtitle">Behavioral nudges, impulse control cooling-off, and strict spending limits</p>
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

<!-- 3-Card Grid for Guardrails Hub -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 1.5rem; margin-bottom: 2.5rem;">

    <!-- CARD 1: DAILY SPEND LIMIT CONTROLS -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
            <h2 style="font-size: 1.2rem; font-weight: 700; color: #ffffff;">Daily Spend Allowance</h2>
            <?php if ($daily_limit !== null): ?>
                <span class="badge <?= $current_user['strict_daily_lock'] ? 'badge-expense' : 'badge-warning' ?>">
                    <?= $current_user['strict_daily_lock'] ? 'Strict Block' : 'Soft Warning' ?>
                </span>
            <?php else: ?>
                <span class="badge" style="background-color: var(--bg-elevated); color: var(--text-muted);">
                    Disabled
                </span>
            <?php endif; ?>
        </div>

        <!-- Today's Spend Meter -->
        <div style="background-color: var(--bg-primary); padding: 1.25rem; border-radius: var(--radius-sm); margin-bottom: 1.5rem; border: 1px solid var(--border);">
            <div style="display: flex; justify-content: space-between; font-size: 0.88rem; margin-bottom: 0.35rem;">
                <span style="color: var(--text-secondary);">Today's Spending:</span>
                <span style="font-weight: 700; color: <?= ($daily_limit !== null && $today_spent > $daily_limit) ? 'var(--expense)' : 'var(--income)' ?>;">
                    <?= htmlspecialchars($currency_symbol) ?><?= number_format($today_spent, 2) ?>
                    <?php if ($daily_limit !== null): ?>
                        / <?= htmlspecialchars($currency_symbol) ?><?= number_format($daily_limit, 2) ?>
                    <?php endif; ?>
                </span>
            </div>

            <?php if ($daily_limit !== null): ?>
                <div class="progress-bar-bg">
                    <div class="progress-bar-fill <?= $daily_pct >= 100 ? 'danger' : ($daily_pct >= 80 ? 'warning' : 'safe') ?>" 
                         style="width: <?= min(100, $daily_pct) ?>%;">
                    </div>
                </div>
                <div style="display: flex; justify-content: space-between; font-size: 0.8rem; color: var(--text-muted); margin-top: 0.35rem;">
                    <span><?= $daily_pct ?>% spent</span>
                    <span>
                        <?= $remaining_allowance >= 0 ? '+' : '-' ?><?= htmlspecialchars($currency_symbol) ?><?= number_format(abs($remaining_allowance), 2) ?> remaining
                    </span>
                </div>
            <?php else: ?>
                <p style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.4rem;">
                    No daily limit set. Set an allowance below to activate proactive spending alerts.
                </p>
            <?php endif; ?>
        </div>

        <!-- Limit Configuration Form -->
        <form action="guardrails.php" method="POST" autocomplete="off">
            <input type="hidden" name="action" value="save_daily_limit">
            <?php csrf_field(); ?>

            <div class="form-group">
                <label for="daily_spend_limit" class="form-label">
                    Max Daily Spend Limit (<?= htmlspecialchars($currency_symbol) ?>)
                </label>
                <input type="number" id="daily_spend_limit" name="daily_spend_limit" class="form-control" 
                       step="0.01" min="0.01" placeholder="e.g. 50.00" 
                       value="<?= $daily_limit !== null ? number_format($daily_limit, 2, '.', '') : '' ?>">
            </div>

            <div class="form-group" style="display: flex; align-items: center; gap: 0.6rem; margin-top: 0.75rem;">
                <input type="checkbox" id="strict_daily_lock" name="strict_daily_lock" value="1" 
                       <?= $current_user['strict_daily_lock'] ? 'checked' : '' ?> style="width: 18px; height: 18px; accent-color: var(--primary);">
                <label for="strict_daily_lock" style="font-size: 0.9rem; color: var(--text-primary); cursor: pointer;">
                    <strong>Strict Mode:</strong> Block transactions that exceed this limit unless Emergency Override is checked
                </label>
            </div>

            <div style="display: flex; gap: 0.75rem; margin-top: 1.5rem; justify-content: flex-end;">
                <?php if ($daily_limit !== null): ?>
                    <button type="submit" name="clear_limit" value="1" class="btn btn-secondary" style="font-size: 0.85rem;">
                        Disable Limit
                    </button>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary" style="font-size: 0.85rem;">
                    Save Allowance
                </button>
            </div>
        </form>
    </div>

    <!-- CARD 2: SAVINGS DISCIPLINE MODE (EXPENSE FREEZE) -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
            <h2 style="font-size: 1.2rem; font-weight: 700; color: #ffffff;">Discipline Mode (Freeze)</h2>
            <?php if ($discipline_goal): ?>
                <span class="badge badge-expense" style="animation: pulse 2s infinite;">
                    FREEZE ACTIVE
                </span>
            <?php else: ?>
                <span class="badge badge-income">
                    Normal
                </span>
            <?php endif; ?>
        </div>

        <?php if ($discipline_goal): 
            $d_target = (float)$discipline_goal['target_amount'];
            $d_curr   = (float)$discipline_goal['current_amount'];
            $d_pct    = $d_target > 0 ? min(100, round(($d_curr / $d_target) * 100, 1)) : 0;
        ?>
            <!-- Active Lock Banner -->
            <div style="background-color: rgba(239, 68, 68, 0.08); border: 1px solid rgba(239, 68, 68, 0.3); border-radius: var(--radius-sm); padding: 1.25rem; margin-bottom: 1.25rem;">
                <div style="font-weight: 700; color: var(--expense); font-size: 1rem; margin-bottom: 0.25rem;">
                    🔒 All Expenses Currently Frozen
                </div>
                <p style="font-size: 0.88rem; color: var(--text-secondary); line-height: 1.5; margin-bottom: 0.75rem;">
                    FinSight will block all new expense entries until you achieve your target milestone:
                    <strong style="color: #ffffff;"><?= htmlspecialchars($discipline_goal['title'], ENT_QUOTES, 'UTF-8') ?></strong>.
                </p>

                <div style="display: flex; justify-content: space-between; font-size: 0.82rem; font-weight: 600; margin-bottom: 0.25rem;">
                    <span>Goal Progress: <?= $d_pct ?>%</span>
                    <span><?= htmlspecialchars($currency_symbol) ?><?= number_format($d_curr, 2) ?> / <?= htmlspecialchars($currency_symbol) ?><?= number_format($d_target, 2) ?></span>
                </div>
                <div class="progress-bar-bg">
                    <div class="progress-bar-fill safe" style="width: <?= $d_pct ?>%;"></div>
                </div>
            </div>

            <!-- Unlock Early Form (Requires Password) -->
            <form action="guardrails.php" method="POST" autocomplete="off" 
                  onsubmit="return confirm('Are you sure you want to break discipline mode early?');">
                <input type="hidden" name="action" value="unlock_discipline_early">
                <?php csrf_field(); ?>

                <div class="form-group">
                    <label for="unlock_password" class="form-label" style="font-size: 0.85rem;">
                        To turn OFF early, confirm your password:
                    </label>
                    <input type="password" id="unlock_password" name="unlock_password" class="form-control" 
                           placeholder="Enter account password" required>
                </div>

                <div style="text-align: right; margin-top: 1rem;">
                    <button type="submit" class="btn btn-secondary" style="font-size: 0.85rem; color: var(--expense);">
                        Unlock Early with Password
                    </button>
                </div>
            </form>

        <?php else: ?>
            <!-- Mode Inactive: Activation Form -->
            <p style="font-size: 0.9rem; color: var(--text-secondary); line-height: 1.6; margin-bottom: 1.25rem;">
                Need extra willpower to hit a critical savings milestone? Lock your account into <strong>Expense Freeze</strong>. FinSight will block new expense transactions until your chosen milestone reaches 100%!
            </p>

            <?php if (empty($active_goals)): ?>
                <div style="background-color: var(--bg-primary); padding: 1rem; border-radius: var(--radius-sm); border: 1px solid var(--border); text-align: center; color: var(--text-muted); font-size: 0.9rem;">
                    No active savings goals found. Create a goal in <a href="savings.php">Savings Goals</a> first.
                </div>
            <?php else: ?>
                <form action="guardrails.php" method="POST" autocomplete="off"
                      onsubmit="return confirm('Activate Expense Freeze? You will NOT be able to log any expenses until this goal reaches 100%, unless you enter your password to unlock early.');">
                    <input type="hidden" name="action" value="activate_discipline">
                    <?php csrf_field(); ?>

                    <div class="form-group">
                        <label for="discipline_goal_id" class="form-label">Select Goal to Anchor Freeze</label>
                        <select id="discipline_goal_id" name="discipline_goal_id" class="form-control" required>
                            <option value="">Select a Goal</option>
                            <?php foreach ($active_goals as $ag): ?>
                                <option value="<?= (int)$ag['id'] ?>">
                                    <?= htmlspecialchars($ag['title'], ENT_QUOTES, 'UTF-8') ?> 
                                    (<?= htmlspecialchars($currency_symbol) ?><?= number_format((float)$ag['current_amount'], 2) ?> / <?= htmlspecialchars($currency_symbol) ?><?= number_format((float)$ag['target_amount'], 2) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div style="text-align: right; margin-top: 1.25rem;">
                        <button type="submit" class="btn btn-primary" style="font-size: 0.85rem; background-color: var(--expense);">
                            Activate Expense Freeze
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- CARD 3: ADD ITEM TO IMPULSE-BUY COOLING-OFF QUEUE -->
    <div class="card">
        <h2 style="font-size: 1.2rem; font-weight: 700; color: #ffffff; margin-bottom: 0.5rem;">
            Cooling-Off Queue
        </h2>
        <p style="font-size: 0.88rem; color: var(--text-secondary); margin-bottom: 1.25rem;">
            Delay impulsive purchases. Add desired items here and wait for the cooldown timer to elapse before making a rational decision.
        </p>

        <form action="guardrails.php" method="POST" autocomplete="off">
            <input type="hidden" name="action" value="add_cooling_item">
            <?php csrf_field(); ?>

            <div class="form-group">
                <label for="item_name" class="form-label">Item / Purchase Name</label>
                <input type="text" id="item_name" name="item_name" class="form-control" 
                       placeholder="e.g. Wireless Headphones, Designer Jacket" maxlength="100" required>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                <div class="form-group">
                    <label for="amount" class="form-label">Price (<?= htmlspecialchars($currency_symbol) ?>)</label>
                    <input type="number" id="amount" name="amount" class="form-control" 
                           step="0.01" min="0.01" placeholder="99.00" required>
                </div>

                <div class="form-group">
                    <label for="category_id" class="form-label">Category</label>
                    <select id="category_id" name="category_id" class="form-control" required>
                        <option value="">Select Category</option>
                        <?php foreach ($expense_categories as $ec): ?>
                            <option value="<?= (int)$ec['id'] ?>">
                                <?= htmlspecialchars($ec['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="cooldown_duration" class="form-label">Cooling Period</label>
                <select id="cooldown_duration" name="cooldown_duration" class="form-control">
                    <option value="1_min">1 Minute (Quick Demo & Test)</option>
                    <option value="24_hours" selected>24 Hours (Standard)</option>
                    <option value="48_hours">48 Hours (Major Purchase)</option>
                </select>
            </div>

            <div style="text-align: right; margin-top: 1.25rem;">
                <button type="submit" class="btn btn-primary" style="font-size: 0.85rem;">
                    Put in Cooling Queue
                </button>
            </div>
        </form>
    </div>

</div>

<!-- ACTIVE WAITING QUEUE LIST -->
<div class="card" style="margin-bottom: 2rem;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
        <h2 style="font-size: 1.25rem; font-weight: 700; color: #ffffff;">
            Items in Cooling-Off (<?= count($waiting_items) ?> Waiting)
        </h2>
    </div>

    <?php if (empty($waiting_items)): ?>
        <div style="text-align: center; padding: 2.5rem 1rem; color: var(--text-muted);">
            <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom: 0.5rem; opacity: 0.5;">
                <circle cx="12" cy="12" r="10"></circle>
                <polyline points="12 6 12 12 16 14"></polyline>
            </svg>
            <p style="font-size: 1rem; font-weight: 600; color: var(--text-secondary);">No items currently in cooling-off</p>
            <p style="font-size: 0.85rem;">When you feel the urge to buy something non-essential, log it into the queue above first!</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Category</th>
                        <th style="text-align: right;">Amount</th>
                        <th>Cooldown Timer</th>
                        <th style="text-align: center; width: 340px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($waiting_items as $item): 
                        $sec_left = (int)$item['seconds_remaining'];
                        $is_unlocked = ($sec_left <= 0);
                    ?>
                        <tr>
                            <td style="font-weight: 600; color: #ffffff;">
                                <?= htmlspecialchars($item['item_name'], ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td>
                                <span style="display: inline-flex; align-items: center; gap: 0.5rem;">
                                    <?php if (!empty($item['color_code'])): ?>
                                        <span style="width: 8px; height: 8px; border-radius: 50%; background-color: <?= htmlspecialchars($item['color_code']) ?>;"></span>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($item['category_name']) ?>
                                </span>
                            </td>
                            <td style="text-align: right; font-weight: 700; color: var(--expense);">
                                <?= htmlspecialchars($currency_symbol) ?><?= number_format((float)$item['amount'], 2) ?>
                            </td>
                            <td>
                                <span class="countdown-timer <?= $is_unlocked ? 'unlocked' : '' ?>" 
                                      data-unlock="<?= strtotime($item['unlock_at']) ?>" 
                                      id="timer-<?= $item['id'] ?>"
                                      style="font-family: monospace; font-size: 0.95rem; font-weight: 700; color: <?= $is_unlocked ? 'var(--income)' : 'var(--warning)' ?>;">
                                    <?= $is_unlocked ? 'Cooldown Ended!' : 'Calculating...' ?>
                                </span>
                            </td>
                            <td style="text-align: center;">
                                <div style="display: flex; gap: 0.5rem; justify-content: center; align-items: center; flex-wrap: wrap;">
                                    <!-- Buy & Log Form -->
                                    <form action="guardrails.php" method="POST" style="display: inline;">
                                        <input type="hidden" name="action" value="buy_cooling_item">
                                        <input type="hidden" name="queue_id" value="<?= (int)$item['id'] ?>">
                                        <?php csrf_field(); ?>
                                        <button type="submit" class="btn btn-secondary action-btn-buy" id="btn-buy-<?= $item['id'] ?>"
                                                <?= !$is_unlocked ? 'disabled style="opacity: 0.45; cursor: not-allowed;"' : 'style="padding: 0.35rem 0.75rem; font-size: 0.8rem;"' ?>>
                                            Buy & Log
                                        </button>
                                    </form>

                                    <!-- Resist & Save Form -->
                                    <form action="guardrails.php" method="POST" style="display: inline-flex; gap: 0.35rem; align-items: center;">
                                        <input type="hidden" name="action" value="resist_cooling_item">
                                        <input type="hidden" name="queue_id" value="<?= (int)$item['id'] ?>">
                                        <?php csrf_field(); ?>
                                        <select name="target_goal_id" class="form-control action-select-goal" id="sel-goal-<?= $item['id'] ?>"
                                                <?= !$is_unlocked ? 'disabled style="opacity: 0.45; width: 130px; padding: 0.3rem;"' : 'style="width: 130px; padding: 0.3rem; font-size: 0.8rem;"' ?> required>
                                            <option value="">Select Goal</option>
                                            <?php foreach ($active_goals as $ag): ?>
                                                <option value="<?= (int)$ag['id'] ?>"><?= htmlspecialchars($ag['title'], ENT_QUOTES, 'UTF-8') ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-primary action-btn-resist" id="btn-resist-<?= $item['id'] ?>"
                                                <?= !$is_unlocked ? 'disabled style="opacity: 0.45; cursor: not-allowed; background-color: var(--income);"' : 'style="padding: 0.35rem 0.75rem; font-size: 0.8rem; background-color: var(--income);"' ?>>
                                            Resist & Save
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- LIVE COUNTDOWN TIMER SCRIPT -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    function updateTimers() {
        const now = Math.floor(Date.now() / 1000);
        const timers = document.querySelectorAll('.countdown-timer');

        timers.forEach(timer => {
            const unlockTimestamp = parseInt(timer.getAttribute('data-unlock'));
            const diff = unlockTimestamp - now;
            const itemId = timer.id.replace('timer-', '');
            const btnBuy = document.getElementById('btn-buy-' + itemId);
            const btnResist = document.getElementById('btn-resist-' + itemId);
            const selGoal = document.getElementById('sel-goal-' + itemId);

            if (diff <= 0) {
                timer.textContent = 'Unlocked (Make Decision)';
                timer.style.color = 'var(--income)';
                if (btnBuy && btnBuy.disabled) {
                    btnBuy.disabled = false;
                    btnBuy.style.opacity = '1';
                    btnBuy.style.cursor = 'pointer';
                }
                if (btnResist && btnResist.disabled) {
                    btnResist.disabled = false;
                    btnResist.style.opacity = '1';
                    btnResist.style.cursor = 'pointer';
                }
                if (selGoal && selGoal.disabled) {
                    selGoal.disabled = false;
                    selGoal.style.opacity = '1';
                }
            } else {
                const hours = Math.floor(diff / 3600);
                const minutes = Math.floor((diff % 3600) / 60);
                const seconds = diff % 60;
                
                let str = '';
                if (hours > 0) str += hours + 'h ';
                str += (minutes < 10 ? '0' : '') + minutes + 'm ';
                str += (seconds < 10 ? '0' : '') + seconds + 's';
                timer.textContent = '⏱ ' + str;
            }
        });
    }

    updateTimers();
    setInterval(updateTimers, 1000);
});
</script>

<?php require_once 'footer.php'; ?>
