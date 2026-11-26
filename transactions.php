<?php
// transactions.php — Transaction Management for FinSight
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
        header("Location: transactions.php");
        exit();
    }
}

// -----------------------------------------------------------------------------
// Auto-seed default system categories if categories table is currently empty
// -----------------------------------------------------------------------------
try {
    $cat_count = $pdo->query("SELECT COUNT(*) FROM categories WHERE user_id IS NULL")->fetchColumn();
    if ($cat_count == 0) {
        $default_categories = [
            // Income
            ['Salary', 'income', '#10b981', 'briefcase'],
            ['Freelance', 'income', '#059669', 'laptop'],
            ['Investments', 'income', '#34d399', 'trending-up'],
            ['Other Income', 'income', '#6ee7b7', 'plus-circle'],
            // Expense
            ['Food & Dining', 'expense', '#ef4444', 'coffee'],
            ['Rent & Housing', 'expense', '#dc2626', 'home'],
            ['Transportation', 'expense', '#f87171', 'truck'],
            ['Utilities', 'expense', '#b91c1c', 'zap'],
            ['Entertainment', 'expense', '#f59e0b', 'film'],
            ['Shopping', 'expense', '#ec4899', 'shopping-bag'],
            ['Healthcare', 'expense', '#06b6d4', 'activity'],
            ['Education', 'expense', '#8b5cf6', 'book'],
            ['Other Expense', 'expense', '#64748b', 'more-horizontal'],
        ];
        $seed_stmt = $pdo->prepare("INSERT INTO categories (user_id, name, type, color_code, icon) VALUES (NULL, ?, ?, ?, ?)");
        foreach ($default_categories as $cat) {
            $seed_stmt->execute($cat);
        }
    }
} catch (PDOException $e) {
    // Non-fatal if table already populated
}

// -----------------------------------------------------------------------------
// DELETE LOGIC: Securely delete transaction belonging to the logged-in user
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $delete_id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if ($delete_id) {
        try {
            $del_stmt = $pdo->prepare("DELETE FROM transactions WHERE id = :id AND user_id = :user_id");
            $del_stmt->execute([
                ':id' => $delete_id,
                ':user_id' => $user_id
            ]);

            if ($del_stmt->rowCount() > 0) {
                $_SESSION['flash_success'] = "Transaction deleted successfully.";
            } else {
                $_SESSION['flash_error'] = "Transaction could not be deleted or does not exist.";
            }
        } catch (PDOException $e) {
            $_SESSION['flash_error'] = "Error deleting transaction. Please try again.";
        }
    }
    header("Location: transactions.php");
    exit();
}

// -----------------------------------------------------------------------------
// INSERT LOGIC: Handle new transaction submission
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $amount           = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);
    $type             = trim($_POST['type'] ?? '');
    $category_id      = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
    $transaction_date = trim($_POST['transaction_date'] ?? '');
    $description      = trim($_POST['description'] ?? '');

    // Validation
    if ($amount === false || $amount <= 0) {
        $error = "Amount must be a positive number greater than zero.";
    } elseif (!in_array($type, ['income', 'expense'], true)) {
        $error = "Invalid transaction type selected.";
    } elseif (!$category_id) {
        $error = "Please select a valid category.";
    } elseif (empty($transaction_date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $transaction_date)) {
        $error = "Please select a valid transaction date (YYYY-MM-DD).";
    } else {
        try {
            // Verify category exists and belongs to system or the user
            $cat_check = $pdo->prepare("
                SELECT id FROM categories 
                WHERE id = :cat_id AND (user_id IS NULL OR user_id = :user_id)
                LIMIT 1
            ");
            $cat_check->execute([
                ':cat_id'  => $category_id,
                ':user_id' => $user_id
            ]);

            if (!$cat_check->fetch()) {
                $error = "Selected category does not exist or is unauthorized.";
            } else {
                // Fetch user guardrail settings
                $u_guard_stmt = $pdo->prepare("SELECT daily_spend_limit, strict_daily_lock, discipline_goal_id FROM users WHERE id = :uid_guard LIMIT 1");
                $u_guard_stmt->execute([':uid_guard' => $user_id]);
                $user_guard = $u_guard_stmt->fetch() ?: ['daily_spend_limit' => null, 'strict_daily_lock' => 0, 'discipline_goal_id' => null];

                $emergency_override = isset($_POST['emergency_override']);
                $warning_flash = null;

                // GUARDRAIL CHECK 1: Savings Discipline Mode (Expense Freeze)
                if ($type === 'expense' && !empty($user_guard['discipline_goal_id'])) {
                    $disc_stmt = $pdo->prepare("SELECT id, title, status FROM savings_goals WHERE id = :gid_disc AND user_id = :uid_disc LIMIT 1");
                    $disc_stmt->execute([':gid_disc' => $user_guard['discipline_goal_id'], ':uid_disc' => $user_id]);
                    $freeze_goal = $disc_stmt->fetch();

                    if ($freeze_goal && $freeze_goal['status'] === 'in_progress') {
                        $error = "EXPENSE BLOCKED (Discipline Mode Active): You have locked expenses until your savings goal '" . htmlspecialchars($freeze_goal['title'], ENT_QUOTES, 'UTF-8') . "' is achieved. Unlock early in the Guardrails Hub if necessary.";
                    } elseif ($freeze_goal && $freeze_goal['status'] === 'achieved') {
                        $auto_unl = $pdo->prepare("UPDATE users SET discipline_goal_id = NULL WHERE id = :uid_unl");
                        $auto_unl->execute([':uid_unl' => $user_id]);
                    }
                }

                // GUARDRAIL CHECK 2: Daily Spend Limit Check
                if (empty($error) && $type === 'expense' && $user_guard['daily_spend_limit'] !== null && $transaction_date === date('Y-m-d')) {
                    $daily_limit_val = (float)$user_guard['daily_spend_limit'];
                    $tdy_stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0.00) FROM transactions WHERE user_id = :uid_tdy AND type = 'expense' AND transaction_date = CURDATE()");
                    $tdy_stmt->execute([':uid_tdy' => $user_id]);
                    $current_today_spent = (float)$tdy_stmt->fetchColumn();

                    $projected_today_spent = $current_today_spent + $amount;

                    if ($projected_today_spent > $daily_limit_val) {
                        if ($user_guard['strict_daily_lock'] == 1) {
                            if (!$emergency_override) {
                                $error = "STRICT DAILY LIMIT EXCEEDED: Today's spending with this transaction would be " . htmlspecialchars($currency_symbol) . number_format($projected_today_spent, 2) . ", exceeding your daily limit of " . htmlspecialchars($currency_symbol) . number_format($daily_limit_val, 2) . ". To proceed, check 'Emergency Override' below.";
                            } else {
                                $warning_flash = "Emergency Override used: Transaction recorded exceeding your strict daily limit of " . htmlspecialchars($currency_symbol) . number_format($daily_limit_val, 2) . ".";
                            }
                        } else {
                            $warning_flash = "Warning: Transaction recorded, but you have exceeded your daily spend limit (" . htmlspecialchars($currency_symbol) . number_format($daily_limit_val, 2) . ") for today.";
                        }
                    }
                }

                if (empty($error)) {
                    // Prepared statement insert
                    $ins_stmt = $pdo->prepare("
                        INSERT INTO transactions (user_id, category_id, amount, type, transaction_date, description)
                        VALUES (:user_id, :category_id, :amount, :type, :transaction_date, :description)
                    ");
                    $ins_stmt->execute([
                        ':user_id'          => $user_id,
                        ':category_id'      => $category_id,
                        ':amount'           => $amount,
                        ':type'             => $type,
                        ':transaction_date' => $transaction_date,
                        ':description'      => !empty($description) ? $description : null
                    ]);

                    $_SESSION['flash_success'] = $warning_flash ?? "Transaction recorded successfully!";
                    header("Location: transactions.php");
                    exit();
                }
            }
        } catch (PDOException $e) {
            $error = "Failed to record transaction. Please try again.";
        }
    }
}

// -----------------------------------------------------------------------------
// DATA FETCHING: Categories for dropdown
// -----------------------------------------------------------------------------
$categories = [];
try {
    $cat_stmt = $pdo->prepare("
        SELECT id, name, type, color_code 
        FROM categories 
        WHERE user_id IS NULL OR user_id = :user_id 
        ORDER BY type ASC, name ASC
    ");
    $cat_stmt->execute([':user_id' => $user_id]);
    $categories = $cat_stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Unable to load categories.";
}

// -----------------------------------------------------------------------------
// DATA FETCHING: User's transaction history (ordered by date descending)
// -----------------------------------------------------------------------------
$transactions = [];
$total_income = 0.00;
$total_expense = 0.00;

try {
    $tx_stmt = $pdo->prepare("
        SELECT t.id, t.amount, t.type, t.transaction_date, t.description, 
               c.name AS category_name, c.color_code
        FROM transactions t
        LEFT JOIN categories c ON t.category_id = c.id
        WHERE t.user_id = :user_id
        ORDER BY t.transaction_date DESC, t.id DESC
    ");
    $tx_stmt->execute([':user_id' => $user_id]);
    $transactions = $tx_stmt->fetchAll();

    foreach ($transactions as $tx) {
        if ($tx['type'] === 'income') {
            $total_income += (float)$tx['amount'];
        } else {
            $total_expense += (float)$tx['amount'];
        }
    }
} catch (PDOException $e) {
    $error = "Unable to load transactions.";
}

$net_balance = $total_income - $total_expense;

require_once 'header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Transactions</h1>
        <p class="page-subtitle">Record, manage, and monitor your cash flow</p>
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
        <div class="card-title">Total Income</div>
        <div class="card-value income">+<?= htmlspecialchars($currency_symbol) ?><?= number_format($total_income, 2) ?></div>
    </div>
    <div class="card">
        <div class="card-title">Total Expenses</div>
        <div class="card-value expense">-<?= htmlspecialchars($currency_symbol) ?><?= number_format($total_expense, 2) ?></div>
    </div>
    <div class="card">
        <div class="card-title">Net Balance</div>
        <div class="card-value <?= $net_balance >= 0 ? 'income' : 'expense' ?>">
            <?= $net_balance >= 0 ? '+' : '-' ?><?= htmlspecialchars($currency_symbol) ?><?= number_format(abs($net_balance), 2) ?>
        </div>
    </div>
</div>

<!-- Add Transaction Form Card -->
<div class="card" style="margin-bottom: 2rem;">
    <h2 style="font-size: 1.25rem; font-weight: 700; margin-bottom: 1.25rem; color: var(--bg-dark);">Add New Transaction</h2>
    
    <form action="transactions.php" method="POST" autocomplete="off">
        <input type="hidden" name="action" value="add">
        <?php csrf_field(); ?>
        
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label for="amount" class="form-label">Amount (<?= htmlspecialchars($currency_symbol) ?>)</label>
                <input type="number" id="amount" name="amount" class="form-control" 
                       step="0.01" min="0.01" placeholder="0.00" required>
            </div>

            <div class="form-group">
                <label for="type" class="form-label">Type</label>
                <select id="type" name="type" class="form-control" required onchange="filterCategoriesByType()">
                    <option value="expense" selected>Expense</option>
                    <option value="income">Income</option>
                </select>
            </div>

            <div class="form-group">
                <label for="category_id" class="form-label">Category</label>
                <select id="category_id" name="category_id" class="form-control" required>
                    <option value="">Select a Category</option>
                    <?php 
                    $income_cats = array_filter($categories, fn($c) => $c['type'] === 'income');
                    $expense_cats = array_filter($categories, fn($c) => $c['type'] === 'expense');
                    ?>
                    <optgroup label="Expense Categories" id="expense-optgroup">
                        <?php foreach ($expense_cats as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>" data-type="expense">
                                <?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                    <optgroup label="Income Categories" id="income-optgroup">
                        <?php foreach ($income_cats as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>" data-type="income">
                                <?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>
            </div>

            <div class="form-group">
                <label for="transaction_date" class="form-label">Date</label>
                <input type="date" id="transaction_date" name="transaction_date" class="form-control" 
                       value="<?= date('Y-m-d') ?>" required>
            </div>
        </div>

        <div class="form-group">
            <label for="description" class="form-label">Description (Optional)</label>
            <input type="text" id="description" name="description" class="form-control" 
                   placeholder="e.g. Groceries, Weekly paycheck, Electric bill" maxlength="255">
        </div>

        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 1.25rem; flex-wrap: wrap; gap: 0.75rem;">
            <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.88rem; color: var(--text-secondary); cursor: pointer;">
                <input type="checkbox" name="emergency_override" value="1" style="width: 16px; height: 16px; accent-color: var(--warning);">
                Emergency Override (proceed even if strict daily spend limit is reached)
            </label>
            <button type="submit" class="btn btn-primary">Save Transaction</button>
        </div>
    </form>
</div>

<!-- Transaction History Table Card -->
<div class="card">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
        <h2 style="font-size: 1.25rem; font-weight: 700; color: var(--bg-dark);">Transaction History</h2>
        <span style="color: var(--text-muted); font-size: 0.9rem; font-weight: 500;">
            Total: <?= count($transactions) ?> record<?= count($transactions) === 1 ? '' : 's' ?>
        </span>
    </div>

    <?php if (empty($transactions)): ?>
        <div style="text-align: center; padding: 3rem 1rem; color: var(--text-muted);">
            <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom: 1rem; opacity: 0.5;">
                <rect x="2" y="5" width="20" height="14" rx="2"></rect>
                <line x1="2" y1="10" x2="22" y2="10"></line>
            </svg>
            <p style="font-size: 1.1rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 0.25rem;">No transactions yet</p>
            <p style="font-size: 0.95rem;">Use the form above to record your first income or expense entry.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Category</th>
                        <th>Description</th>
                        <th style="text-align: right;">Amount</th>
                        <th style="text-align: center; width: 100px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $tx): ?>
                        <tr>
                            <td style="white-space: nowrap; font-weight: 500;">
                                <?= htmlspecialchars(date('M d, Y', strtotime($tx['transaction_date'])), ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td>
                                <span class="badge badge-<?= $tx['type'] === 'income' ? 'income' : 'expense' ?>">
                                    <?= htmlspecialchars(ucfirst($tx['type']), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td>
                                <span style="display: inline-flex; align-items: center; gap: 0.5rem; font-weight: 500;">
                                    <?php if (!empty($tx['color_code'])): ?>
                                        <span style="width: 10px; height: 10px; border-radius: 50%; background-color: <?= htmlspecialchars($tx['color_code'], ENT_QUOTES, 'UTF-8') ?>;"></span>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($tx['category_name'] ?? 'Uncategorized', ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td>
                                <?= !empty($tx['description']) ? htmlspecialchars($tx['description'], ENT_QUOTES, 'UTF-8') : '<span style="color: var(--text-muted); font-style: italic;">No description</span>' ?>
                            </td>
                            <td style="text-align: right; font-weight: 700; white-space: nowrap; color: <?= $tx['type'] === 'income' ? 'var(--income)' : 'var(--expense)' ?>;">
                                <?= $tx['type'] === 'income' ? '+' : '-' ?><?= htmlspecialchars($currency_symbol) ?><?= number_format((float)$tx['amount'], 2) ?>
                            </td>
                            <td style="text-align: center;">
                                <form action="transactions.php" method="POST" style="display: inline;" 
                                      onsubmit="return confirm('Are you sure you want to delete this transaction? This action cannot be undone.');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$tx['id'] ?>">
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

<script>
// Filter category dropdown options based on selected Type (Income/Expense)
function filterCategoriesByType() {
    const selectedType = document.getElementById('type').value;
    const catSelect = document.getElementById('category_id');
    const options = catSelect.querySelectorAll('option[data-type]');
    
    let firstValidOptionSelected = false;
    options.forEach(opt => {
        if (opt.getAttribute('data-type') === selectedType) {
            opt.style.display = '';
            opt.disabled = false;
            if (!firstValidOptionSelected) {
                catSelect.value = opt.value;
                firstValidOptionSelected = true;
            }
        } else {
            opt.style.display = 'none';
            opt.disabled = true;
        }
    });

    const expenseGroup = document.getElementById('expense-optgroup');
    const incomeGroup = document.getElementById('income-optgroup');
    if (expenseGroup) expenseGroup.style.display = selectedType === 'expense' ? '' : 'none';
    if (incomeGroup) incomeGroup.style.display = selectedType === 'income' ? '' : 'none';
}

document.addEventListener('DOMContentLoaded', filterCategoriesByType);
</script>

<?php require_once 'footer.php'; ?>
