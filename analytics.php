<?php
// analytics.php — Visual Financial Analytics & Behavioral Insights for FinSight
require_once 'auth.php'; // Enforce authentication middleware
require_once 'db.php';   // PDO database connection

$user_id = $_SESSION['user_id'];
$currency_symbol = $_SESSION['currency_symbol'] ?? '$';

// -----------------------------------------------------------------------------
// 1. All-time Totals & Financial Health Ratios
// -----------------------------------------------------------------------------
$total_income  = 0.00;
$total_expense = 0.00;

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
} catch (PDOException $e) {
    // Fallback
}

$net_savings = $total_income - $total_expense;
$savings_rate = ($total_income > 0) ? max(0, round(($net_savings / $total_income) * 100, 1)) : 0;

// -----------------------------------------------------------------------------
// 2. Monthly Trend Data (Last 6 Months)
// -----------------------------------------------------------------------------
$trend_months  = [];
$trend_income  = [];
$trend_expense = [];

try {
    $trend_stmt = $pdo->prepare("
        SELECT 
            DATE_FORMAT(transaction_date, '%Y-%m') AS month_key,
            DATE_FORMAT(transaction_date, '%b %Y') AS month_name,
            COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0.00) AS m_income,
            COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0.00) AS m_expense
        FROM transactions
        WHERE user_id = :user_id 
          AND transaction_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY month_key, month_name
        ORDER BY month_key ASC
    ");
    $trend_stmt->execute([':user_id' => $user_id]);
    $trend_rows = $trend_stmt->fetchAll();

    foreach ($trend_rows as $row) {
        $trend_months[]  = $row['month_name'];
        $trend_income[]  = (float)$row['m_income'];
        $trend_expense[] = (float)$row['m_expense'];
    }
} catch (PDOException $e) {
    // Fallback
}

// -----------------------------------------------------------------------------
// 3. Category Expense Distribution
// -----------------------------------------------------------------------------
$cat_labels = [];
$cat_values = [];
$cat_colors = [];
$top_expense_category = null;

$default_colors = ['#f87171', '#fb923c', '#facc15', '#4ade80', '#2dd4bf', '#38bdf8', '#818cf8', '#c084fc', '#f472b6'];

try {
    $cat_stmt = $pdo->prepare("
        SELECT c.name, c.color_code, COALESCE(SUM(t.amount), 0.00) AS cat_total
        FROM transactions t
        JOIN categories c ON t.category_id = c.id
        WHERE t.user_id = :user_id AND t.type = 'expense'
        GROUP BY c.id, c.name, c.color_code
        HAVING cat_total > 0
        ORDER BY cat_total DESC
    ");
    $cat_stmt->execute([':user_id' => $user_id]);
    $cat_rows = $cat_stmt->fetchAll();

    foreach ($cat_rows as $i => $row) {
        $cat_labels[] = $row['name'];
        $cat_values[] = (float)$row['cat_total'];
        $cat_colors[] = (!empty($row['color_code']) && $row['color_code'] !== '#64748b') 
            ? $row['color_code'] 
            : $default_colors[$i % count($default_colors)];
    }

    if (!empty($cat_rows)) {
        $top_expense_category = $cat_rows[0];
    }
} catch (PDOException $e) {
    // Fallback
}

require_once 'header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Analytics & Insights</h1>
        <p class="page-subtitle">Understand your financial habits, cash flow trends, and spending patterns</p>
    </div>
</div>

<!-- Summary Metrics Cards -->
<div class="metrics-grid">
    <div class="card">
        <div class="card-title">All-Time Savings Rate</div>
        <div class="card-value income">
            <?= $savings_rate ?>%
        </div>
        <p style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.5rem;">
            <?= $savings_rate >= 20 ? 'Excellent! Above 20% benchmark' : 'Target at least 20% savings rate' ?>
        </p>
    </div>

    <div class="card">
        <div class="card-title">Top Expense Category</div>
        <div class="card-value" style="font-size: 1.5rem; color: var(--expense);">
            <?= $top_expense_category ? htmlspecialchars($top_expense_category['name'], ENT_QUOTES, 'UTF-8') : 'None yet' ?>
        </div>
        <p style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.5rem;">
            <?php if ($top_expense_category): ?>
                <?= htmlspecialchars($currency_symbol) ?><?= number_format((float)$top_expense_category['cat_total'], 2) ?> total spent
            <?php else: ?>
                No expense entries recorded
            <?php endif; ?>
        </p>
    </div>

    <div class="card">
        <div class="card-title">Cumulative Net Savings</div>
        <div class="card-value <?= $net_savings >= 0 ? 'income' : 'expense' ?>">
            <?= $net_savings >= 0 ? '+' : '-' ?><?= htmlspecialchars($currency_symbol) ?><?= number_format(abs($net_savings), 2) ?>
        </div>
        <p style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.5rem;">
            <?= $net_savings >= 0 ? 'Surplus across all recorded periods' : 'Deficit across all recorded periods' ?>
        </p>
    </div>
</div>

<!-- 2-Column Chart Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">

    <!-- 1. Monthly Income vs. Expense Bar Chart -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
            <h2 style="font-size: 1.2rem; font-weight: 700; color: #ffffff;">Income vs. Expenses</h2>
            <span style="font-size: 0.85rem; color: var(--text-muted);">Last 6 Months</span>
        </div>

        <?php if (empty($trend_months)): ?>
            <div style="text-align: center; padding: 3rem 1rem; color: var(--text-muted);">
                <p style="font-weight: 600;">No historical data available</p>
                <p style="font-size: 0.9rem;">Record transactions across multiple dates to unlock trend charts.</p>
            </div>
        <?php else: ?>
            <div style="position: relative; height: 290px; width: 100%;">
                <canvas id="monthlyTrendChart"></canvas>
            </div>
        <?php endif; ?>
    </div>

    <!-- 2. Expense Category Donut Breakdown -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
            <h2 style="font-size: 1.2rem; font-weight: 700; color: #ffffff;">Category Distribution</h2>
            <span style="font-size: 0.85rem; color: var(--text-muted);">All Expenses</span>
        </div>

        <?php if (empty($cat_values)): ?>
            <div style="text-align: center; padding: 3rem 1rem; color: var(--text-muted);">
                <p style="font-weight: 600;">No expenses to visualize</p>
                <p style="font-size: 0.9rem;">Categorized spending will populate this chart automatically.</p>
            </div>
        <?php else: ?>
            <div style="position: relative; height: 290px; width: 100%;">
                <canvas id="categoryDonutChart"></canvas>
            </div>
        <?php endif; ?>
    </div>

</div>

<!-- Smart Financial Behavioral Insights Card -->
<div class="card" style="margin-bottom: 2rem;">
    <h2 style="font-size: 1.2rem; font-weight: 700; color: #ffffff; margin-bottom: 1rem;">
        Intelligent Financial Insights
    </h2>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1rem;">
        <div style="background-color: var(--bg-primary); padding: 1rem; border-radius: var(--radius-sm); border-left: 4px solid var(--primary);">
            <div style="font-weight: 700; color: #ffffff; margin-bottom: 0.25rem;">50/30/20 Budgeting Rule</div>
            <p style="font-size: 0.88rem; color: var(--text-secondary);">
                Aim to allocate 50% of your net income to Needs (Rent, Utilities), 30% to Wants (Dining, Shopping), and 20% directly to Savings Goals.
            </p>
        </div>

        <div style="background-color: var(--bg-primary); padding: 1rem; border-radius: var(--radius-sm); border-left: 4px solid var(--income);">
            <div style="font-weight: 700; color: #ffffff; margin-bottom: 0.25rem;">Emergency Cushion Target</div>
            <p style="font-size: 0.88rem; color: var(--text-secondary);">
                Set a Savings Goal with at least 3 months of baseline expenses (approx. <?= htmlspecialchars($currency_symbol) ?><?= number_format($total_expense > 0 ? ($total_expense / max(1, count($trend_months))) * 3 : 1500, 2) ?>) to stay resilient against unexpected shocks.
            </p>
        </div>

        <div style="background-color: var(--bg-primary); padding: 1rem; border-radius: var(--radius-sm); border-left: 4px solid var(--warning);">
            <div style="font-weight: 700; color: #ffffff; margin-bottom: 0.25rem;">What-If Decision Modeling</div>
            <p style="font-size: 0.88rem; color: var(--text-secondary);">
                Before committing to a new subscription or recurring expense, test the scenario in the 
                <a href="simulator.php" style="font-weight: 600;">What-If Simulator</a> to preview the 12-month net effect.
            </p>
        </div>
    </div>
</div>

<!-- Chart.js Render Scripts -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const currency = <?= json_encode($currency_symbol) ?>;

    // 1. Monthly Trends Chart
    <?php if (!empty($trend_months)): ?>
    const ctxTrend = document.getElementById('monthlyTrendChart');
    if (ctxTrend) {
        new Chart(ctxTrend, {
            type: 'bar',
            data: {
                labels: <?= json_encode($trend_months) ?>,
                datasets: [
                    {
                        label: 'Income',
                        data: <?= json_encode($trend_income) ?>,
                        backgroundColor: 'rgba(52, 211, 153, 0.85)',
                        borderRadius: 6
                    },
                    {
                        label: 'Expenses',
                        data: <?= json_encode($trend_expense) ?>,
                        backgroundColor: 'rgba(248, 113, 113, 0.85)',
                        borderRadius: 6
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        ticks: {
                            callback: val => currency + val.toLocaleString()
                        },
                        grid: { color: 'rgba(255, 255, 255, 0.05)' }
                    },
                    x: {
                        grid: { display: false }
                    }
                },
                plugins: {
                    legend: {
                        position: 'top',
                        labels: { color: '#94a3b8' }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(ctx) {
                                return ` ${ctx.dataset.label}: ${currency}${ctx.parsed.y.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
                            }
                        }
                    }
                }
            }
        });
    }
    <?php endif; ?>

    // 2. Category Donut Chart
    <?php if (!empty($cat_values)): ?>
    const ctxDonut = document.getElementById('categoryDonutChart');
    if (ctxDonut) {
        new Chart(ctxDonut, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($cat_labels) ?>,
                datasets: [{
                    data: <?= json_encode($cat_values) ?>,
                    backgroundColor: <?= json_encode($cat_colors) ?>,
                    borderWidth: 0,
                    hoverOffset: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#94a3b8',
                            boxWidth: 12,
                            padding: 10,
                            font: { size: 11 }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(ctx) {
                                const total = ctx.dataset.data.reduce((a, b) => a + b, 0);
                                const pct = total > 0 ? ((ctx.parsed / total) * 100).toFixed(1) : 0;
                                return ` ${ctx.label}: ${currency}${ctx.parsed.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})} (${pct}%)`;
                            }
                        }
                    }
                }
            }
        });
    }
    <?php endif; ?>
});
</script>

<?php require_once 'footer.php'; ?>
