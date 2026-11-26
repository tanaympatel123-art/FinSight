<?php
// reports.php — Financial Reporting Engine for FinSight
require_once 'auth.php'; // Enforce authentication middleware
require_once 'db.php';   // PDO database connection

$user_id = $_SESSION['user_id'];
$currency_symbol = $_SESSION['currency_symbol'] ?? '$';

// Default date range: First day of current month to today
$default_start = date('Y-m-01');
$default_end   = date('Y-m-d');

$start_date = trim($_GET['start_date'] ?? $default_start);
$end_date   = trim($_GET['end_date'] ?? $default_end);

// Validate date inputs
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
    $start_date = $default_start;
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
    $end_date = $default_end;
}
if ($start_date > $end_date) {
    // Swap if inverted
    $temp = $start_date;
    $start_date = $end_date;
    $end_date = $temp;
}

// -----------------------------------------------------------------------------
// Fetch transactions within the selected date range for the logged-in user
// -----------------------------------------------------------------------------
$transactions = [];
$total_income  = 0.00;
$total_expense = 0.00;

try {
    $stmt = $pdo->prepare("
        SELECT t.id, t.amount, t.type, t.transaction_date, t.description, 
               c.name AS category_name, c.color_code
        FROM transactions t
        LEFT JOIN categories c ON t.category_id = c.id
        WHERE t.user_id = :user_id 
          AND t.transaction_date >= :start_date 
          AND t.transaction_date <= :end_date
        ORDER BY t.transaction_date DESC, t.id DESC
    ");
    $stmt->execute([
        ':user_id'    => $user_id,
        ':start_date' => $start_date,
        ':end_date'   => $end_date
    ]);
    $transactions = $stmt->fetchAll();

    foreach ($transactions as $tx) {
        if ($tx['type'] === 'income') {
            $total_income += (float)$tx['amount'];
        } else {
            $total_expense += (float)$tx['amount'];
        }
    }
} catch (PDOException $e) {
    // Database error fallback
}

$net_savings = $total_income - $total_expense;

require_once 'header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Financial Reports</h1>
        <p class="page-subtitle">Analyze historical performance, filter by date, and export financial summaries</p>
    </div>
    <div>
        <!-- Distinct CSV Export Button -->
        <a href="export_csv.php?start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>" 
           class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 0.5rem;">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                <polyline points="7 10 12 15 17 10"></polyline>
                <line x1="12" y1="15" x2="12" y2="3"></line>
            </svg>
            Download CSV Report
        </a>
    </div>
</div>

<!-- Date Range Selector Card -->
<div class="card" style="margin-bottom: 2rem;">
    <h2 style="font-size: 1.15rem; font-weight: 700; margin-bottom: 1rem; color: var(--bg-dark);">Select Report Period</h2>
    
    <form method="GET" action="reports.php" style="display: flex; flex-wrap: wrap; gap: 1rem; align-items: flex-end;">
        <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 180px;">
            <label for="start_date" class="form-label">Start Date</label>
            <input type="date" id="start_date" name="start_date" class="form-control" 
                   value="<?= htmlspecialchars($start_date, ENT_QUOTES, 'UTF-8') ?>" required>
        </div>

        <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 180px;">
            <label for="end_date" class="form-label">End Date</label>
            <input type="date" id="end_date" name="end_date" class="form-control" 
                   value="<?= htmlspecialchars($end_date, ENT_QUOTES, 'UTF-8') ?>" required>
        </div>

        <div style="display: flex; gap: 0.5rem;">
            <button type="submit" class="btn btn-primary">
                Filter Records
            </button>
            <a href="reports.php" class="btn btn-secondary">
                Reset
            </a>
        </div>
    </form>
</div>

<!-- Period Summary Metrics -->
<div class="metrics-grid">
    <div class="card">
        <div class="card-title">Period Income</div>
        <div class="card-value income">
            +<?= htmlspecialchars($currency_symbol) ?><?= number_format($total_income, 2) ?>
        </div>
        <p style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.5rem;">
            Total earnings in selected range
        </p>
    </div>

    <div class="card">
        <div class="card-title">Period Expenses</div>
        <div class="card-value expense">
            -<?= htmlspecialchars($currency_symbol) ?><?= number_format($total_expense, 2) ?>
        </div>
        <p style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.5rem;">
            Total spending in selected range
        </p>
    </div>

    <div class="card">
        <div class="card-title">Period Net Cash Flow</div>
        <div class="card-value <?= $net_savings >= 0 ? 'income' : 'expense' ?>">
            <?= $net_savings >= 0 ? '+' : '-' ?><?= htmlspecialchars($currency_symbol) ?><?= number_format(abs($net_savings), 2) ?>
        </div>
        <p style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.5rem;">
            <?= count($transactions) ?> transaction<?= count($transactions) === 1 ? '' : 's' ?> recorded
        </p>
    </div>
</div>

<!-- Detailed Transactions Table Card -->
<div class="card">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
        <div>
            <h2 style="font-size: 1.25rem; font-weight: 700; color: var(--bg-dark);">Filtered Transactions</h2>
            <span style="font-size: 0.85rem; color: var(--text-muted);">
                Showing <?= htmlspecialchars(date('M d, Y', strtotime($start_date))) ?> to <?= htmlspecialchars(date('M d, Y', strtotime($end_date))) ?>
            </span>
        </div>
        
        <?php if (!empty($transactions)): ?>
            <a href="export_csv.php?start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>" 
               class="btn btn-secondary" style="font-size: 0.85rem; padding: 0.4rem 0.85rem;">
                Export as CSV
            </a>
        <?php endif; ?>
    </div>

    <?php if (empty($transactions)): ?>
        <div style="text-align: center; padding: 3rem 1rem; color: var(--text-muted);">
            <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom: 1rem; opacity: 0.5;">
                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                <line x1="16" y1="2" x2="16" y2="6"></line>
                <line x1="8" y1="2" x2="8" y2="6"></line>
                <line x1="3" y1="10" x2="21" y2="10"></line>
            </svg>
            <p style="font-size: 1.1rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 0.25rem;">
                No transactions found for this period
            </p>
            <p style="font-size: 0.95rem;">
                Try expanding your date range or record new transactions on the Transactions page.
            </p>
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
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once 'footer.php'; ?>
