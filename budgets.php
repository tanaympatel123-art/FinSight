<?php
// budgets.php — Category Budget Planning & Tracking for FinSight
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

// Selected filter month (defaults to current month YYYY-MM)
$selected_month = trim($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $selected_month)) {
    $selected_month = date('Y-m');
}

// -----------------------------------------------------------------------------
// CSRF VALIDATION: Validate token for all POST requests
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_error'] = "Security validation failed: invalid CSRF token.";
        header("Location: budgets.php?month=" . urlencode($selected_month));
        exit();
    }
}

// -----------------------------------------------------------------------------
// DELETE LOGIC: Delete a budget belonging to the logged-in user
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $budget_id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if ($budget_id) {
        try {
            $del_stmt = $pdo->prepare("DELETE FROM budgets WHERE id = :id AND user_id = :user_id");
            $del_stmt->execute([
                ':id'      => $budget_id,
                ':user_id' => $user_id
            ]);

            if ($del_stmt->rowCount() > 0) {
                $_SESSION['flash_success'] = "Budget limit removed successfully.";
            } else {
                $_SESSION['flash_error'] = "Budget could not be found or unauthorized.";
            }
        } catch (PDOException $e) {
            $_SESSION['flash_error'] = "Error removing budget limit.";
        }
    }
    header("Location: budgets.php?month=" . urlencode($selected_month));
    exit();
}

// -----------------------------------------------------------------------------
// INSERT / UPDATE LOGIC: Set or update category budget limit
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save') {
    $category_id   = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
    $monthly_limit = filter_input(INPUT_POST, 'monthly_limit', FILTER_VALIDATE_FLOAT);
    $month_year    = trim($_POST['month_year'] ?? '');

    if (!$category_id) {
        $error = "Please select a valid expense category.";
    } elseif ($monthly_limit === false || $monthly_limit <= 0) {
        $error = "Budget limit must be a positive number greater than zero.";
    } elseif (empty($month_year) || !preg_match('/^\d{4}-\d{2}$/', $month_year)) {
        $error = "Please provide a valid budget month in YYYY-MM format.";
    } else {
        try {
            // Verify category exists, is an expense category, and belongs to user or system
            $cat_check = $pdo->prepare("
                SELECT id FROM categories 
                WHERE id = :cat_id AND type = 'expense' AND (user_id IS NULL OR user_id = :user_id)
                LIMIT 1
            ");
            $cat_check->execute([
                ':cat_id'  => $category_id,
                ':user_id' => $user_id
            ]);

            if (!$cat_check->fetch()) {
                $error = "Selected category is invalid or not an expense category.";
            } else {
                // Upsert budget using ON DUPLICATE KEY UPDATE
                $upsert_stmt = $pdo->prepare("
                    INSERT INTO budgets (user_id, category_id, monthly_limit, month_year)
                    VALUES (:user_id, :category_id, :monthly_limit, :month_year)
                    ON DUPLICATE KEY UPDATE monthly_limit = VALUES(monthly_limit)
                ");
                $upsert_stmt->execute([
                    ':user_id'       => $user_id,
                    ':category_id'   => $category_id,
                    ':monthly_limit' => $monthly_limit,
                    ':month_year'    => $month_year
                ]);

                $_SESSION['flash_success'] = "Budget limit saved successfully for " . htmlspecialchars($month_year) . "!";
                header("Location: budgets.php?month=" . urlencode($month_year));
                exit();
            }
        } catch (PDOException $e) {
            $error = "Failed to save budget limit. Please try again.";
        }
    }
}

// -----------------------------------------------------------------------------
// DATA FETCHING: Expense categories for dropdown
// -----------------------------------------------------------------------------
$categories = [];
try {
    $cat_stmt = $pdo->prepare("
        SELECT id, name, color_code 
        FROM categories 
        WHERE type = 'expense' AND (user_id IS NULL OR user_id = :user_id)
        ORDER BY name ASC
    ");
    $cat_stmt->execute([':user_id' => $user_id]);
    $categories = $cat_stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Unable to load expense categories.";
}

// -----------------------------------------------------------------------------
// DATA FETCHING: Active budgets with actual spent calculation for selected month
// -----------------------------------------------------------------------------
$budgets = [];
$total_budgeted = 0.00;
$total_spent_in_budgeted = 0.00;

try {
    $b_stmt = $pdo->prepare("
        SELECT b.id, b.category_id, b.monthly_limit, b.month_year,
               c.name AS category_name, c.color_code,
               COALESCE((
                   SELECT SUM(t.amount) 
                   FROM transactions t 
                   WHERE t.user_id = b.user_id 
                     AND t.category_id = b.category_id 
                     AND t.type = 'expense'
                     AND DATE_FORMAT(t.transaction_date, '%Y-%m') = b.month_year
               ), 0.00) AS spent_amount
        FROM budgets b
        JOIN categories c ON b.category_id = c.id
        WHERE b.user_id = :user_id AND b.month_year = :month_year
        ORDER BY c.name ASC
    ");
    $b_stmt->execute([
        ':user_id'    => $user_id,
        ':month_year' => $selected_month
    ]);
    $budgets = $b_stmt->fetchAll();

    foreach ($budgets as $b) {
        $total_budgeted += (float)$b['monthly_limit'];
        $total_spent_in_budgeted += (float)$b['spent_amount'];
    }
} catch (PDOException $e) {
    $error = "Unable to load active budgets.";
}

require_once 'header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Budgets</h1>
        <p class="page-subtitle">Set monthly category spending targets and monitor your limits</p>
    </div>
    
    <!-- Month Filter Selector -->
    <div>
        <form method="GET" action="budgets.php" style="display: flex; align-items: center; gap: 0.5rem;">
            <label for="month-filter" class="form-label" style="margin-bottom: 0; font-weight: 600;">Month:</label>
            <input type="month" id="month-filter" name="month" class="form-control" style="width: auto; padding: 0.45rem 0.75rem;" 
                   value="<?= htmlspecialchars($selected_month, ENT_QUOTES, 'UTF-8') ?>" onchange="this.form.submit()">
        </form>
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

<!-- Summary Metrics Cards -->
<div class="metrics-grid">
    <div class="card">
        <div class="card-title">Total Budgeted (<?= htmlspecialchars($selected_month) ?>)</div>
        <div class="card-value"><?= htmlspecialchars($currency_symbol) ?><?= number_format($total_budgeted, 2) ?></div>
    </div>
    <div class="card">
        <div class="card-title">Actual Spent in Budget</div>
        <div class="card-value <?= $total_spent_in_budgeted > $total_budgeted && $total_budgeted > 0 ? 'expense' : 'income' ?>">
            <?= htmlspecialchars($currency_symbol) ?><?= number_format($total_spent_in_budgeted, 2) ?>
        </div>
    </div>
    <div class="card">
        <div class="card-title">Remaining Limit</div>
        <?php $remaining_overall = $total_budgeted - $total_spent_in_budgeted; ?>
        <div class="card-value <?= $remaining_overall >= 0 ? 'income' : 'expense' ?>">
            <?= $remaining_overall >= 0 ? '+' : '-' ?><?= htmlspecialchars($currency_symbol) ?><?= number_format(abs($remaining_overall), 2) ?>
        </div>
    </div>
</div>

<!-- Set / Update Budget Form Card -->
<div class="card" style="margin-bottom: 2rem;">
    <h2 style="font-size: 1.25rem; font-weight: 700; margin-bottom: 1.25rem; color: var(--bg-dark);">Set Monthly Category Budget</h2>

    <form action="budgets.php?month=<?= urlencode($selected_month) ?>" method="POST" autocomplete="off">
        <input type="hidden" name="action" value="save">
        <?php csrf_field(); ?>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label for="category_id" class="form-label">Expense Category</label>
                <select id="category_id" name="category_id" class="form-control" required>
                    <option value="">Select Category</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>">
                            <?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="monthly_limit" class="form-label">Monthly Limit (<?= htmlspecialchars($currency_symbol) ?>)</label>
                <input type="number" id="monthly_limit" name="monthly_limit" class="form-control" 
                       step="0.01" min="0.01" placeholder="e.g. 350.00" required>
            </div>

            <div class="form-group">
                <label for="month_year" class="form-label">Budget Month</label>
                <input type="month" id="month_year" name="month_year" class="form-control" 
                       value="<?= htmlspecialchars($selected_month, ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
        </div>

        <div style="text-align: right; margin-top: 1rem;">
            <button type="submit" class="btn btn-primary">Save Budget Limit</button>
        </div>
    </form>
</div>

<!-- Active Budgets Table Card -->
<div class="card">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
        <h2 style="font-size: 1.25rem; font-weight: 700; color: var(--bg-dark);">
            Active Budgets for <?= htmlspecialchars(date('F Y', strtotime($selected_month . '-01')), ENT_QUOTES, 'UTF-8') ?>
        </h2>
        <span style="color: var(--text-muted); font-size: 0.9rem; font-weight: 500;">
            <?= count($budgets) ?> budget<?= count($budgets) === 1 ? '' : 's' ?> configured
        </span>
    </div>

    <?php if (empty($budgets)): ?>
        <div style="text-align: center; padding: 3rem 1rem; color: var(--text-muted);">
            <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom: 1rem; opacity: 0.5;">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="8" x2="12" y2="12"></line>
                <line x1="12" y1="16" x2="12.01" y2="16"></line>
            </svg>
            <p style="font-size: 1.1rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 0.25rem;">No budgets configured for this month</p>
            <p style="font-size: 0.95rem;">Select an expense category and assign a spending limit using the form above.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Category</th>
                        <th style="text-align: right;">Limit</th>
                        <th style="text-align: right;">Spent</th>
                        <th style="text-align: right;">Remaining</th>
                        <th style="width: 25%;">Usage Progress</th>
                        <th>Status</th>
                        <th style="text-align: center; width: 90px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($budgets as $b): 
                        $limit = (float)$b['monthly_limit'];
                        $spent = (float)$b['spent_amount'];
                        $remaining = $limit - $spent;
                        $pct = $limit > 0 ? round(($spent / $limit) * 100, 1) : 0;
                        
                        // Status determination
                        if ($pct >= 100) {
                            $status_class = 'badge-expense';
                            $status_text = 'Exceeded';
                            $bar_class = 'danger';
                        } elseif ($pct >= 80) {
                            $status_class = 'badge-warning';
                            $status_text = 'Warning (80%+)';
                            $bar_class = 'warning';
                        } else {
                            $status_class = 'badge-income';
                            $status_text = 'On Track';
                            $bar_class = 'safe';
                        }
                    ?>
                        <tr>
                            <td>
                                <span style="display: inline-flex; align-items: center; gap: 0.5rem; font-weight: 600;">
                                    <?php if (!empty($b['color_code'])): ?>
                                        <span style="width: 10px; height: 10px; border-radius: 50%; background-color: <?= htmlspecialchars($b['color_code'], ENT_QUOTES, 'UTF-8') ?>;"></span>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($b['category_name'], ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td style="text-align: right; font-weight: 600;">
                                <?= htmlspecialchars($currency_symbol) ?><?= number_format($limit, 2) ?>
                            </td>
                            <td style="text-align: right; font-weight: 600; color: <?= $pct >= 100 ? 'var(--expense)' : 'var(--text-primary)' ?>;">
                                <?= htmlspecialchars($currency_symbol) ?><?= number_format($spent, 2) ?>
                            </td>
                            <td style="text-align: right; font-weight: 700; color: <?= $remaining >= 0 ? 'var(--income)' : 'var(--expense)' ?>;">
                                <?= $remaining >= 0 ? '+' : '-' ?><?= htmlspecialchars($currency_symbol) ?><?= number_format(abs($remaining), 2) ?>
                            </td>
                            <td>
                                <div style="display: flex; justify-content: space-between; font-size: 0.8rem; margin-bottom: 0.25rem; font-weight: 600;">
                                    <span><?= $pct ?>%</span>
                                    <span><?= htmlspecialchars($currency_symbol) ?><?= number_format($spent, 2) ?> / <?= htmlspecialchars($currency_symbol) ?><?= number_format($limit, 2) ?></span>
                                </div>
                                <div class="progress-bar-bg">
                                    <div class="progress-bar-fill <?= $bar_class ?>" style="width: <?= min(100, $pct) ?>%;"></div>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= $status_class ?>"><?= $status_text ?></span>
                            </td>
                            <td style="text-align: center;">
                                <form action="budgets.php?month=<?= urlencode($selected_month) ?>" method="POST" style="display: inline;"
                                      onsubmit="return confirm('Remove budget limit for <?= htmlspecialchars($b['category_name'], ENT_QUOTES, 'UTF-8') ?>?');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                                    <?php csrf_field(); ?>
                                    <button type="submit" class="btn btn-danger" style="padding: 0.35rem 0.75rem; font-size: 0.8rem;">
                                        Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once 'footer.php'; ?>
