<?php
// dashboard.php — Central Financial Overview for FinSight
require_once 'auth.php'; // Enforce authentication middleware
require_once 'db.php';   // PDO database connection

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'User';
$currency_symbol = $_SESSION['currency_symbol'] ?? '$';

// -----------------------------------------------------------------------------
// 1. Calculate Total Income, Total Expenses, and Net Balance
// -----------------------------------------------------------------------------
$total_income  = 0.00;
$total_expense = 0.00;
$net_balance   = 0.00;

try {
    $totals_stmt = $pdo->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0.00) AS total_income,
            COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0.00) AS total_expense
        FROM transactions
        WHERE user_id = :user_id
    ");
    $totals_stmt->execute([':user_id' => $user_id]);
    $totals = $totals_stmt->fetch();

    $total_income  = (float)$totals['total_income'];
    $total_expense = (float)$totals['total_expense'];
    $net_balance   = $total_income - $total_expense;
} catch (PDOException $e) {
    // Database error fallback
}

// -----------------------------------------------------------------------------
// 2. Query to Group User's Expenses by Category for Chart.js
// -----------------------------------------------------------------------------
$expense_categories = [];
$chart_labels = [];
$chart_values = [];
$chart_colors = [];

// Fallback palette for categories without color codes
$default_palette = [
    '#ef4444', '#f97316', '#f59e0b', '#10b981', '#06b6d4', 
    '#3b82f6', '#6366f1', '#8b5cf6', '#ec4899', '#64748b'
];

try {
    $cat_stmt = $pdo->prepare("
        SELECT c.id, c.name AS category_name, c.color_code, 
               COALESCE(SUM(t.amount), 0.00) AS category_total
        FROM transactions t
        JOIN categories c ON t.category_id = c.id
        WHERE t.user_id = :user_id AND t.type = 'expense'
        GROUP BY c.id, c.name, c.color_code
        HAVING category_total > 0
        ORDER BY category_total DESC
    ");
    $cat_stmt->execute([':user_id' => $user_id]);
    $expense_categories = $cat_stmt->fetchAll();

    foreach ($expense_categories as $idx => $row) {
        $chart_labels[] = $row['category_name'];
        $chart_values[] = (float)$row['category_total'];
        $color = (!empty($row['color_code']) && $row['color_code'] !== '#64748b') 
            ? $row['color_code'] 
            : ($default_palette[$idx % count($default_palette)]);
        $chart_colors[] = $color;
    }
} catch (PDOException $e) {
    // Database error fallback
}

// -----------------------------------------------------------------------------
// 3. Fetch Recent Transactions (Last 5 records)
// -----------------------------------------------------------------------------
$recent_transactions = [];
try {
    $recent_stmt = $pdo->prepare("
        SELECT t.id, t.amount, t.type, t.transaction_date, t.description, 
               c.name AS category_name, c.color_code
        FROM transactions t
        LEFT JOIN categories c ON t.category_id = c.id
        WHERE t.user_id = :user_id
        ORDER BY t.transaction_date DESC, t.id DESC
        LIMIT 5
    ");
    $recent_stmt->execute([':user_id' => $user_id]);
    $recent_transactions = $recent_stmt->fetchAll();
} catch (PDOException $e) {
    // Database error fallback
}

// -----------------------------------------------------------------------------
// 4. Fetch Savings Goals Snapshot
// -----------------------------------------------------------------------------
$savings_summary = ['total_target' => 0.00, 'total_saved' => 0.00, 'count' => 0];
try {
    $sav_stmt = $pdo->prepare("
        SELECT 
            COUNT(*) AS count,
            COALESCE(SUM(target_amount), 0.00) AS total_target,
            COALESCE(SUM(current_amount), 0.00) AS total_saved
        FROM savings_goals
        WHERE user_id = :user_id
    ");
    $sav_stmt->execute([':user_id' => $user_id]);
    $savings_summary = $sav_stmt->fetch();
} catch (PDOException $e) {
    // Fallback
}

// -----------------------------------------------------------------------------
// 5. Phase 9.5: Behavioral Guardrails, Health Score & Safe-to-Spend
// -----------------------------------------------------------------------------
$dash_guard = ['daily_spend_limit' => null, 'strict_daily_lock' => 0, 'discipline_goal_id' => null];
$freeze_active_goal = null;

try {
    $guard_stmt = $pdo->prepare("SELECT daily_spend_limit, strict_daily_lock, discipline_goal_id FROM users WHERE id = :uid_dash_guard LIMIT 1");
    $guard_stmt->execute([':uid_dash_guard' => $user_id]);
    $dash_guard_row = $guard_stmt->fetch();
    if ($dash_guard_row) {
        $dash_guard = $dash_guard_row;
    }

    if (!empty($dash_guard['discipline_goal_id'])) {
        $f_chk = $pdo->prepare("SELECT id, title, target_amount, current_amount, status FROM savings_goals WHERE id = :gid_f AND user_id = :uid_f LIMIT 1");
        $f_chk->execute([':gid_f' => $dash_guard['discipline_goal_id'], ':uid_f' => $user_id]);
        $freeze_active_goal = $f_chk->fetch();

        if ($freeze_active_goal && $freeze_active_goal['status'] === 'achieved') {
            $pdo->prepare("UPDATE users SET discipline_goal_id = NULL WHERE id = :uid_cl")->execute([':uid_cl' => $user_id]);
            $freeze_active_goal = null;
        }
    }
} catch (PDOException $e) {
    // Fallback
}

// Calculate Today's Spending & Safe-to-Spend
$today_spent_d = 0.00;
try {
    $tdy_s = $pdo->prepare("SELECT COALESCE(SUM(amount), 0.00) FROM transactions WHERE user_id = :uid_tdy_d AND type = 'expense' AND transaction_date = CURDATE()");
    $tdy_s->execute([':uid_tdy_d' => $user_id]);
    $today_spent_d = (float)$tdy_s->fetchColumn();
} catch (PDOException $e) {
    // Fallback
}

$daily_limit_d = $dash_guard['daily_spend_limit'] !== null ? (float)$dash_guard['daily_spend_limit'] : null;
$safe_to_spend = ($daily_limit_d !== null) ? ($daily_limit_d - $today_spent_d) : null;

// Calculate FinSight Health Score (0-100)
// Component A: Current Month Savings Rate (max 40 pts)
$score_savings = 30; // neutral default
try {
    $cm_s = $pdo->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0.00) AS inc,
            COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0.00) AS exp
        FROM transactions 
        WHERE user_id = :uid_cm AND DATE_FORMAT(transaction_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')
    ");
    $cm_s->execute([':uid_cm' => $user_id]);
    $cm_row = $cm_s->fetch();
    $cm_i = (float)$cm_row['inc'];
    $cm_e = (float)$cm_row['exp'];
    if ($cm_i > 0) {
        $cm_rate = ($cm_i - $cm_e) / $cm_i;
        $score_savings = max(0, min(40, round(($cm_rate / 0.20) * 40)));
    }
} catch (PDOException $e) {}

// Component B: Budget Limit Compliance (max 30 pts)
$score_budgets = 30;
try {
    $b_s = $pdo->prepare("
        SELECT b.monthly_limit,
               COALESCE((
                   SELECT SUM(t.amount) 
                   FROM transactions t 
                   WHERE t.user_id = b.user_id 
                     AND t.category_id = b.category_id 
                     AND t.type = 'expense'
                     AND DATE_FORMAT(t.transaction_date, '%Y-%m') = b.month_year
               ), 0.00) AS spent
        FROM budgets b 
        WHERE b.user_id = :uid_b_score AND b.month_year = DATE_FORMAT(CURDATE(), '%Y-%m')
    ");
    $b_s->execute([':uid_b_score' => $user_id]);
    $budgets_for_score = $b_s->fetchAll();
    if (!empty($budgets_for_score)) {
        $under_count = 0;
        foreach ($budgets_for_score as $b) {
            if ((float)$b['spent'] <= (float)$b['monthly_limit']) $under_count++;
        }
        $score_budgets = round(($under_count / count($budgets_for_score)) * 30);
    }
} catch (PDOException $e) {}

// Component C: 7-Day Limit Compliance & Streak (max 30 pts)
$score_daily = 30;
$streak = 0;
try {
    $streak_s = $pdo->prepare("
        SELECT transaction_date, SUM(amount) AS day_total
        FROM transactions
        WHERE user_id = :uid_streak AND type = 'expense' AND transaction_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        GROUP BY transaction_date
    ");
    $streak_s->execute([':uid_streak' => $user_id]);
    $day_spend_map = $streak_s->fetchAll(PDO::FETCH_KEY_PAIR);

    $days_under = 0;
    for ($i = 0; $i < 7; $i++) {
        $d_chk = date('Y-m-d', strtotime("-$i day"));
        $d_spent = isset($day_spend_map[$d_chk]) ? (float)$day_spend_map[$d_chk] : 0.00;
        $is_ok = ($daily_limit_d !== null) ? ($d_spent <= $daily_limit_d) : true;
        if ($is_ok) $days_under++;
    }
    $score_daily = round(($days_under / 7) * 30);

    // Streak calculation
    $broken = false;
    for ($i = 0; $i < 30; $i++) {
        $d_chk = date('Y-m-d', strtotime("-$i day"));
        $d_spent = isset($day_spend_map[$d_chk]) ? (float)$day_spend_map[$d_chk] : 0.00;
        $is_ok = ($daily_limit_d !== null) ? ($d_spent <= $daily_limit_d) : true;
        if ($is_ok && !$broken) {
            $streak++;
        } else {
            $broken = true;
        }
    }
} catch (PDOException $e) {}

$health_score = max(0, min(100, $score_savings + $score_budgets + $score_daily));
if ($health_score >= 80) {
    $score_label = 'Optimal';
    $score_color = 'var(--income)';
} elseif ($health_score >= 60) {
    $score_label = 'Healthy';
    $score_color = 'var(--primary)';
} elseif ($health_score >= 40) {
    $score_label = 'Moderate';
    $score_color = 'var(--warning)';
} else {
    $score_label = 'Needs Attention';
    $score_color = 'var(--expense)';
}

require_once 'header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Welcome back, <?= htmlspecialchars($user_name, ENT_QUOTES, 'UTF-8') ?>!</h1>
        <p class="page-subtitle">Here is a real-time summary of your financial status and cash flow</p>
    </div>
    <div style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
        <a href="transactions.php" class="btn btn-primary">+ Add Transaction</a>
        <a href="guardrails.php" class="btn btn-secondary">Smart Guardrails</a>
    </div>
</div>

<?php if ($freeze_active_goal): ?>
    <div class="alert" style="background-color: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.35); color: #ffffff; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 2rem;">
        <div>
            <strong style="color: var(--expense); font-size: 1rem;">🔒 SAVINGS DISCIPLINE MODE ACTIVE:</strong>
            <span style="color: var(--text-secondary); margin-left: 0.5rem;">
                All non-essential expenses are frozen until you reach 100% of 
                <strong style="color: #ffffff;"><?= htmlspecialchars($freeze_active_goal['title'], ENT_QUOTES, 'UTF-8') ?></strong>.
            </span>
        </div>
        <a href="guardrails.php" class="btn btn-secondary" style="font-size: 0.8rem; padding: 0.4rem 0.85rem; border-color: rgba(239, 68, 68, 0.4);">
            Manage Guardrails &rarr;
        </a>
    </div>
<?php endif; ?>

<!-- Behavioral Guardrail Compact Widgets -->
<?php
    $ring_radius = 32;
    $ring_circ = round(2 * M_PI * $ring_radius, 2);
    $ring_offset = round($ring_circ * (1 - ($health_score / 100)), 2);
?>
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 1.35rem; margin-bottom: 1.75rem;">
    <!-- Widget 1: FinSight Health Score -->
    <div class="card" style="border-left: 4px solid <?= $score_color ?>;">
        <div class="card-head-row">
            <span class="card-title" style="margin-bottom: 0;">FinSight Health Score</span>
            <span class="badge" style="background-color: rgba(255, 255, 255, 0.06); color: <?= $score_color ?>; border: 1px solid rgba(255,255,255,0.1);">
                <?= $score_label ?>
            </span>
        </div>
        <div class="health-gauge-row">
            <div class="health-ring">
                <svg viewBox="0 0 78 78">
                    <circle cx="39" cy="39" r="<?= $ring_radius ?>" fill="none" stroke="rgba(148,163,184,0.15)" stroke-width="7"></circle>
                    <circle cx="39" cy="39" r="<?= $ring_radius ?>" fill="none" stroke="<?= $score_color ?>" stroke-width="7" stroke-linecap="round"
                            stroke-dasharray="<?= $ring_circ ?>" stroke-dashoffset="<?= $ring_offset ?>"></circle>
                </svg>
                <div class="health-ring-val"><?= $health_score ?></div>
            </div>
            <div style="flex: 1;">
                <div style="font-size: 0.86rem; color: var(--text-secondary); margin-bottom: 0.4rem;">
                    Composite score from savings rate, budget compliance &amp; 7-day discipline.
                </div>
                <div style="display: inline-flex; align-items: center; gap: 0.4rem; background: var(--income-bg); border: 1px solid var(--income-border); padding: 0.25rem 0.65rem; border-radius: 9999px; font-size: 0.8rem;">
                    <span>🔥 Streak:</span>
                    <strong style="color: var(--income);"><?= $streak ?> day<?= $streak === 1 ? '' : 's' ?></strong>
                </div>
            </div>
        </div>
    </div>

    <!-- Widget 2: Safe-to-Spend Today -->
    <div class="card" style="border-left: 4px solid <?= ($safe_to_spend !== null && $safe_to_spend < 0) ? 'var(--expense)' : 'var(--income)' ?>;">
        <div class="card-head-row">
            <span class="card-title" style="margin-bottom: 0;">Safe-to-Spend Today</span>
            <a href="guardrails.php" style="font-size: 0.82rem; font-weight: 600;">Configure &rarr;</a>
        </div>
        <div style="font-size: 2.2rem; font-weight: 800; letter-spacing: -0.025em; font-variant-numeric: tabular-nums; color: <?= ($safe_to_spend !== null && $safe_to_spend < 0) ? 'var(--expense)' : 'var(--income)' ?>;">
            <?php if ($safe_to_spend !== null): ?>
                <?= $safe_to_spend >= 0 ? '+' : '-' ?><?= htmlspecialchars($currency_symbol) ?><?= number_format(abs($safe_to_spend), 2) ?>
            <?php else: ?>
                <span style="font-size: 1.45rem; color: var(--text-muted);">No Daily Limit Set</span>
            <?php endif; ?>
        </div>
        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 0.85rem; padding-top: 0.65rem; border-top: 1px solid var(--border); font-size: 0.85rem;">
            <span style="color: var(--text-secondary);">Spent Today:</span>
            <span style="font-weight: 700; color: #ffffff; font-variant-numeric: tabular-nums;">
                <?= htmlspecialchars($currency_symbol) ?><?= number_format($today_spent_d, 2) ?>
                <?php if ($daily_limit_d !== null): ?>
                    <span style="color: var(--text-muted); font-weight: 500;">/ <?= htmlspecialchars($currency_symbol) ?><?= number_format($daily_limit_d, 2) ?></span>
                <?php endif; ?>
            </span>
        </div>
    </div>
</div>

<!-- Financial Summary Cards -->
<div class="metrics-grid">
    <div class="card">
        <div class="card-head-row">
            <div class="card-title" style="margin-bottom: 0;">Total Income</div>
            <div class="metric-icon income">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline><polyline points="17 6 23 6 23 12"></polyline></svg>
            </div>
        </div>
        <div class="card-value income">
            +<?= htmlspecialchars($currency_symbol) ?><?= number_format($total_income, 2) ?>
        </div>
        <p style="font-size: 0.84rem; color: var(--text-muted); margin-top: 0.45rem;">All-time recorded earnings</p>
    </div>

    <div class="card">
        <div class="card-head-row">
            <div class="card-title" style="margin-bottom: 0;">Total Expenses</div>
            <div class="metric-icon expense">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 18 13.5 8.5 8.5 13.5 1 6"></polyline><polyline points="17 18 23 18 23 12"></polyline></svg>
            </div>
        </div>
        <div class="card-value expense">
            -<?= htmlspecialchars($currency_symbol) ?><?= number_format($total_expense, 2) ?>
        </div>
        <p style="font-size: 0.84rem; color: var(--text-muted); margin-top: 0.45rem;">All-time recorded spending</p>
    </div>

    <div class="card">
        <div class="card-head-row">
            <div class="card-title" style="margin-bottom: 0;">Net Available Balance</div>
            <div class="metric-icon primary">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"></rect><circle cx="12" cy="12" r="2"></circle><path d="M6 12h.01M18 12h.01"></path></svg>
            </div>
        </div>
        <div class="card-value <?= $net_balance >= 0 ? 'income' : 'expense' ?>">
            <?= $net_balance >= 0 ? '+' : '-' ?><?= htmlspecialchars($currency_symbol) ?><?= number_format(abs($net_balance), 2) ?>
        </div>
        <p style="font-size: 0.84rem; color: var(--text-muted); margin-top: 0.45rem;">
            <?= $net_balance >= 0 ? 'Healthy cash flow surplus' : 'Current cash flow deficit' ?>
        </p>
    </div>
</div>

<!-- 2-Column Dashboard Grid: Charts and Activity -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
    
    <!-- Left Column: Expense Distribution Pie Chart -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
            <h2 style="font-size: 1.2rem; font-weight: 700; color: var(--bg-dark);">Expense Distribution</h2>
            <span style="font-size: 0.85rem; color: var(--text-muted);">By Category</span>
        </div>

        <?php if (empty($chart_values)): ?>
            <div style="text-align: center; padding: 3rem 1rem; color: var(--text-muted);">
                <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom: 0.75rem; opacity: 0.5;">
                    <circle cx="12" cy="12" r="10"></circle>
                    <path d="M12 2a10 10 0 0 1 10 10h-10z"></path>
                </svg>
                <p style="font-weight: 600; color: var(--text-secondary); margin-bottom: 0.25rem;">No expense data yet</p>
                <p style="font-size: 0.9rem;">Add expense transactions to generate your category spending breakdown.</p>
                <a href="transactions.php" class="btn btn-primary" style="margin-top: 1rem; padding: 0.45rem 1rem; font-size: 0.85rem;">Record Expense</a>
            </div>
        <?php else: ?>
            <div style="position: relative; height: 280px; display: flex; justify-content: center; align-items: center;">
                <canvas id="expensePieChart"></canvas>
            </div>

            <!-- Category Breakdown Legend / Details -->
            <div style="margin-top: 1.5rem; border-top: 1px solid var(--border); padding-top: 1rem;">
                <div style="max-height: 160px; overflow-y: auto;">
                    <?php foreach ($expense_categories as $idx => $cat): 
                        $pct = $total_expense > 0 ? round(($cat['category_total'] / $total_expense) * 100, 1) : 0;
                    ?>
                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 0.35rem 0; font-size: 0.9rem;">
                            <div style="display: flex; align-items: center; gap: 0.5rem;">
                                <span style="width: 10px; height: 10px; border-radius: 50%; background-color: <?= htmlspecialchars($chart_colors[$idx]) ?>;"></span>
                                <span style="font-weight: 500;"><?= htmlspecialchars($cat['category_name']) ?></span>
                            </div>
                            <div style="font-weight: 600;">
                                <?= htmlspecialchars($currency_symbol) ?><?= number_format($cat['category_total'], 2) ?> 
                                <span style="font-size: 0.8rem; color: var(--text-muted); font-weight: normal;">(<?= $pct ?>%)</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Right Column: Recent Transactions & Financial Snapshot -->
    <div style="display: flex; flex-direction: column; gap: 1.5rem;">
        
        <!-- Recent Transactions Card -->
        <div class="card" style="flex: 1;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                <h2 style="font-size: 1.2rem; font-weight: 700; color: var(--bg-dark);">Recent Transactions</h2>
                <a href="transactions.php" style="font-size: 0.85rem; font-weight: 600;">View All &rarr;</a>
            </div>

            <?php if (empty($recent_transactions)): ?>
                <div style="text-align: center; padding: 2rem 1rem; color: var(--text-muted);">
                    <p style="font-weight: 500;">No transactions recorded yet.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table" style="font-size: 0.9rem;">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Category</th>
                                <th>Description</th>
                                <th style="text-align: right;">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_transactions as $tx): ?>
                                <tr>
                                    <td style="white-space: nowrap; color: var(--text-secondary);">
                                        <?= htmlspecialchars(date('M d', strtotime($tx['transaction_date']))) ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?= $tx['type'] === 'income' ? 'income' : 'expense' ?>">
                                            <?= htmlspecialchars($tx['category_name'] ?? ucfirst($tx['type'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?= !empty($tx['description']) ? htmlspecialchars(mb_strimwidth($tx['description'], 0, 24, '...')) : '<span style="color: var(--text-muted);">-</span>' ?>
                                    </td>
                                    <td style="text-align: right; font-weight: 700; color: <?= $tx['type'] === 'income' ? 'var(--income)' : 'var(--expense)' ?>;">
                                        <?= $tx['type'] === 'income' ? '+' : '-' ?><?= htmlspecialchars($currency_symbol) ?><?= number_format((float)$tx['amount'], 2) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Savings Snapshot Quick Widget -->
        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.75rem;">
                <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--bg-dark);">Savings Goals Snapshot</h3>
                <a href="savings.php" style="font-size: 0.85rem; font-weight: 600;">Manage Goals &rarr;</a>
            </div>
            <?php 
                $sav_total = (float)$savings_summary['total_target'];
                $sav_current = (float)$savings_summary['total_saved'];
                $sav_pct = $sav_total > 0 ? min(100, round(($sav_current / $sav_total) * 100, 1)) : 0;
            ?>
            <div style="display: flex; justify-content: space-between; font-size: 0.9rem; margin-bottom: 0.4rem;">
                <span style="color: var(--text-muted);">Total Saved so far:</span>
                <span style="font-weight: 700; color: var(--income);">
                    <?= htmlspecialchars($currency_symbol) ?><?= number_format($sav_current, 2) ?> / <?= htmlspecialchars($currency_symbol) ?><?= number_format($sav_total, 2) ?>
                </span>
            </div>
            <div class="progress-bar-bg">
                <div class="progress-bar-fill safe" style="width: <?= $sav_pct ?>%;"></div>
            </div>
            <div style="font-size: 0.8rem; color: var(--text-muted); text-align: right; margin-top: 0.25rem;">
                <?= $sav_pct ?>% of total targets reached (<?= (int)$savings_summary['count'] ?> goals)
            </div>
        </div>

    </div>
</div>

<?php if (!empty($chart_values)): ?>
<!-- Chart.js Script for Expense Distribution -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('expensePieChart');
    if (!ctx) return;

    const dataLabels = <?= json_encode($chart_labels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const dataValues = <?= json_encode($chart_values, JSON_NUMERIC_CHECK) ?>;
    const dataColors = <?= json_encode($chart_colors) ?>;
    const currency = <?= json_encode($currency_symbol) ?>;

    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: dataLabels,
            datasets: [{
                data: dataValues,
                backgroundColor: dataColors,
                borderWidth: 3,
                borderColor: '#111827',
                hoverOffset: 8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '64%',
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        color: '#cbd5e1',
                        boxWidth: 12,
                        padding: 14,
                        font: {
                            family: "'Plus Jakarta Sans', 'Inter', sans-serif",
                            size: 12,
                            weight: '600'
                        }
                    }
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            const label = context.label || '';
                            const value = context.parsed || 0;
                            const total = context.dataset.data.reduce((a, b) => a + b, 0);
                            const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                            return ` ${label}: ${currency}${value.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})} (${percentage}%)`;
                        }
                    }
                }
            }
        }
    });
});
</script>
<?php endif; ?>

<?php require_once 'footer.php'; ?>