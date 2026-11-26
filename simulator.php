<?php
// simulator.php — Read-Only "What-If?" Scenario Simulator for FinSight
require_once 'auth.php'; // Enforce authentication middleware
require_once 'db.php';   // PDO database connection

$user_id = $_SESSION['user_id'];
$currency_symbol = $_SESSION['currency_symbol'] ?? '$';

// -----------------------------------------------------------------------------
// STRICT CONSTRAINT: Purely read-only data fetching (NO INSERT, UPDATE, or DELETE)
// -----------------------------------------------------------------------------
$current_income  = 0.00;
$current_expense = 0.00;
$current_balance = 0.00;

try {
    $stmt = $pdo->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0.00) AS total_income,
            COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0.00) AS total_expense
        FROM transactions
        WHERE user_id = :user_id
    ");
    $stmt->execute([':user_id' => $user_id]);
    $totals = $stmt->fetch();

    $current_income  = (float)$totals['total_income'];
    $current_expense = (float)$totals['total_expense'];
    $current_balance = $current_income - $current_expense;
} catch (PDOException $e) {
    // Database error fallback
}

// Fetch top expense categories for optional scenario ideas
$top_expenses = [];
try {
    $cat_stmt = $pdo->prepare("
        SELECT c.name, COALESCE(SUM(t.amount), 0.00) AS spent
        FROM transactions t
        JOIN categories c ON t.category_id = c.id
        WHERE t.user_id = :user_id AND t.type = 'expense'
        GROUP BY c.id, c.name
        HAVING spent > 0
        ORDER BY spent DESC
        LIMIT 4
    ");
    $cat_stmt->execute([':user_id' => $user_id]);
    $top_expenses = $cat_stmt->fetchAll();
} catch (PDOException $e) {
    // Fallback
}

require_once 'header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">What-If? Scenario Simulator</h1>
        <p class="page-subtitle">Experiment with hypothetical financial decisions without altering your actual records</p>
    </div>
    <div>
        <span class="badge" style="background-color: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; padding: 0.5rem 1rem; font-size: 0.85rem;">
            Read-Only Sandbox Active
        </span>
    </div>
</div>

<!-- Informational Sandbox Notice -->
<div class="alert" style="background-color: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; display: flex; align-items: center; gap: 0.75rem;">
    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <circle cx="12" cy="12" r="10"></circle>
        <line x1="12" y1="16" x2="12" y2="12"></line>
        <line x1="12" y1="8" x2="12.01" y2="8"></line>
    </svg>
    <div>
        <strong>Safe Simulation Environment:</strong> Adjust any parameter below to preview how changes to your earnings or spending habits impact your future balance. No changes will be saved to your database.
    </div>
</div>

<!-- Comparison Summary Cards -->
<div class="metrics-grid">
    <div class="card">
        <div class="card-title">Current Monthly Surplus</div>
        <div class="card-value <?= ($current_income - $current_expense) >= 0 ? 'income' : 'expense' ?>" id="display-baseline-surplus">
            <?= ($current_income - $current_expense) >= 0 ? '+' : '-' ?><?= htmlspecialchars($currency_symbol) ?><?= number_format(abs($current_income - $current_expense), 2) ?>
        </div>
        <p style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.5rem;">Based on your actual records</p>
    </div>

    <div class="card">
        <div class="card-title">Projected Monthly Surplus</div>
        <div class="card-value income" id="display-projected-surplus">
            <?= htmlspecialchars($currency_symbol) ?>0.00
        </div>
        <p style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.5rem;">Hypothetical scenario monthly cash flow</p>
    </div>

    <div class="card" style="border: 2px solid var(--primary);">
        <div class="card-title" style="color: var(--primary);">Projected Future Balance</div>
        <div class="card-value income" id="display-future-balance">
            <?= htmlspecialchars($currency_symbol) ?>0.00
        </div>
        <p style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.5rem;" id="display-horizon-label">At the end of 6 months</p>
    </div>
</div>

<!-- 2-Column Grid: Simulator Controls & Dynamic Projection Chart -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">

    <!-- Left Column: Interactive Simulation Controls -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
            <h2 style="font-size: 1.2rem; font-weight: 700; color: var(--bg-dark);">Scenario Parameters</h2>
            <button type="button" class="btn btn-secondary" id="btn-reset-simulator" style="padding: 0.35rem 0.75rem; font-size: 0.8rem;">
                Reset to Baseline
            </button>
        </div>

        <!-- Baseline Figures -->
        <div style="background-color: var(--bg-primary); padding: 1rem; border-radius: var(--radius-sm); margin-bottom: 1.25rem; border: 1px solid var(--border);">
            <div style="font-size: 0.85rem; font-weight: 600; color: var(--text-muted); margin-bottom: 0.5rem; text-transform: uppercase;">
                Baseline Values (from records)
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Current Monthly Income</label>
                    <input type="number" id="base_income" class="form-control" style="padding: 0.5rem;" 
                           value="<?= number_format($current_income, 2, '.', '') ?>" step="0.01">
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Current Monthly Expenses</label>
                    <input type="number" id="base_expense" class="form-control" style="padding: 0.5rem;" 
                           value="<?= number_format($current_expense, 2, '.', '') ?>" step="0.01">
                </div>
            </div>
        </div>

        <!-- Adjustments -->
        <div class="form-group">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.4rem;">
                <label for="expense_cut" class="form-label" style="margin-bottom: 0;">
                    Cut Monthly Expenses by (<?= htmlspecialchars($currency_symbol) ?>):
                </label>
                <span id="label-expense-cut" style="font-weight: 700; color: var(--income); font-size: 0.95rem;">
                    <?= htmlspecialchars($currency_symbol) ?>0.00
                </span>
            </div>
            <input type="range" id="expense_cut_slider" min="0" max="<?= max(1000, ceil($current_expense)) ?>" step="10" value="0" style="width: 100%;">
            <input type="number" id="expense_cut" class="form-control" style="margin-top: 0.5rem;" placeholder="e.g. 200.00" value="0" step="10" min="0">
        </div>

        <div class="form-group">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.4rem;">
                <label for="income_boost" class="form-label" style="margin-bottom: 0;">
                    Increase Monthly Income by (<?= htmlspecialchars($currency_symbol) ?>):
                </label>
                <span id="label-income-boost" style="font-weight: 700; color: var(--income); font-size: 0.95rem;">
                    <?= htmlspecialchars($currency_symbol) ?>0.00
                </span>
            </div>
            <input type="range" id="income_boost_slider" min="0" max="<?= max(2000, ceil($current_income)) ?>" step="25" value="0" style="width: 100%;">
            <input type="number" id="income_boost" class="form-control" style="margin-top: 0.5rem;" placeholder="e.g. 300.00" value="0" step="25" min="0">
        </div>

        <div class="form-group">
            <label for="time_horizon" class="form-label">Simulation Time Horizon</label>
            <select id="time_horizon" class="form-control">
                <option value="1">1 Month</option>
                <option value="3">3 Months (1 Quarter)</option>
                <option value="6" selected>6 Months (Half Year)</option>
                <option value="12">12 Months (1 Full Year)</option>
                <option value="24">24 Months (2 Years)</option>
            </select>
        </div>

        <!-- Quick Presets -->
        <?php if (!empty($top_expenses)): ?>
            <div style="margin-top: 1.5rem; border-top: 1px solid var(--border); padding-top: 1rem;">
                <div style="font-size: 0.85rem; font-weight: 600; color: var(--text-muted); margin-bottom: 0.6rem;">
                    Quick Scenarios based on your expenses:
                </div>
                <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                    <?php foreach ($top_expenses as $cat): 
                        $twenty_pct = round((float)$cat['spent'] * 0.2, 0);
                    ?>
                        <button type="button" class="btn btn-secondary preset-btn" 
                                data-cut="<?= $twenty_pct ?>" 
                                style="padding: 0.35rem 0.65rem; font-size: 0.8rem;">
                            Cut <?= htmlspecialchars($cat['name']) ?> by 20% (-<?= htmlspecialchars($currency_symbol) ?><?= $twenty_pct ?>)
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Right Column: Trajectory Chart & Net Gains Breakdown -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
            <h2 style="font-size: 1.2rem; font-weight: 700; color: var(--bg-dark);">Projected Balance Trajectory</h2>
            <span style="font-size: 0.85rem; color: var(--text-muted);">Baseline vs. Scenario</span>
        </div>

        <div style="position: relative; height: 280px; width: 100%;">
            <canvas id="projectionChart"></canvas>
        </div>

        <!-- Summary Statistics Table -->
        <div style="margin-top: 1.5rem; border-top: 1px solid var(--border); padding-top: 1rem;">
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; text-align: center;">
                <div style="background-color: var(--bg-primary); padding: 0.75rem; border-radius: var(--radius-sm);">
                    <div style="font-size: 0.8rem; color: var(--text-muted); font-weight: 600;">Monthly Improvement</div>
                    <div style="font-size: 1.2rem; font-weight: 700; color: var(--income); margin-top: 0.25rem;" id="display-monthly-gain">
                        +<?= htmlspecialchars($currency_symbol) ?>0.00
                    </div>
                </div>
                <div style="background-color: var(--bg-primary); padding: 0.75rem; border-radius: var(--radius-sm);">
                    <div style="font-size: 0.8rem; color: var(--text-muted); font-weight: 600;">Cumulative Extra Savings</div>
                    <div style="font-size: 1.2rem; font-weight: 700; color: var(--income); margin-top: 0.25rem;" id="display-cumulative-extra">
                        +<?= htmlspecialchars($currency_symbol) ?>0.00
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<!-- Pure Frontend Simulator JavaScript Engine -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const currency = <?= json_encode($currency_symbol) ?>;
    
    // Initial Baseline values from database
    const initialBaseIncome = <?= (float)$current_income ?>;
    const initialBaseExpense = <?= (float)$current_expense ?>;
    const initialBaseBalance = <?= (float)$current_balance ?>;

    // Elements
    const inputBaseIncome   = document.getElementById('base_income');
    const inputBaseExpense  = document.getElementById('base_expense');
    const inputExpenseCut   = document.getElementById('expense_cut');
    const sliderExpenseCut  = document.getElementById('expense_cut_slider');
    const inputIncomeBoost  = document.getElementById('income_boost');
    const sliderIncomeBoost = document.getElementById('income_boost_slider');
    const selectHorizon     = document.getElementById('time_horizon');
    const btnReset          = document.getElementById('btn-reset-simulator');

    // Display elements
    const labelExpenseCut        = document.getElementById('label-expense-cut');
    const labelIncomeBoost       = document.getElementById('label-income-boost');
    const displayBaselineSurplus = document.getElementById('display-baseline-surplus');
    const displayProjectedSurplus= document.getElementById('display-projected-surplus');
    const displayFutureBalance   = document.getElementById('display-future-balance');
    const displayHorizonLabel    = document.getElementById('display-horizon-label');
    const displayMonthlyGain     = document.getElementById('display-monthly-gain');
    const displayCumulativeExtra = document.getElementById('display-cumulative-extra');

    let chartInstance = null;

    // Format currency helper
    function fmt(val) {
        const sign = val >= 0 ? '+' : '-';
        return `${sign}${currency}${Math.abs(val).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
    }

    // Sync input and slider pairs
    inputExpenseCut.addEventListener('input', () => {
        sliderExpenseCut.value = inputExpenseCut.value || 0;
        updateSimulation();
    });
    sliderExpenseCut.addEventListener('input', () => {
        inputExpenseCut.value = sliderExpenseCut.value;
        updateSimulation();
    });

    inputIncomeBoost.addEventListener('input', () => {
        sliderIncomeBoost.value = inputIncomeBoost.value || 0;
        updateSimulation();
    });
    sliderIncomeBoost.addEventListener('input', () => {
        inputIncomeBoost.value = sliderIncomeBoost.value;
        updateSimulation();
    });

    inputBaseIncome.addEventListener('input', updateSimulation);
    inputBaseExpense.addEventListener('input', updateSimulation);
    selectHorizon.addEventListener('change', updateSimulation);

    // Quick Presets
    document.querySelectorAll('.preset-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const cut = parseFloat(btn.getAttribute('data-cut')) || 0;
            inputExpenseCut.value = cut;
            sliderExpenseCut.value = cut;
            updateSimulation();
        });
    });

    // Reset button
    btnReset.addEventListener('click', () => {
        inputBaseIncome.value = initialBaseIncome.toFixed(2);
        inputBaseExpense.value = initialBaseExpense.toFixed(2);
        inputExpenseCut.value = 0;
        sliderExpenseCut.value = 0;
        inputIncomeBoost.value = 0;
        sliderIncomeBoost.value = 0;
        selectHorizon.value = "6";
        updateSimulation();
    });

    // Core Calculation & Chart Update
    function updateSimulation() {
        const bIncome   = Math.max(0, parseFloat(inputBaseIncome.value) || 0);
        const bExpense  = Math.max(0, parseFloat(inputBaseExpense.value) || 0);
        const expCut    = Math.max(0, parseFloat(inputExpenseCut.value) || 0);
        const incBoost  = Math.max(0, parseFloat(inputIncomeBoost.value) || 0);
        const months    = parseInt(selectHorizon.value) || 6;

        labelExpenseCut.textContent  = `${currency}${expCut.toFixed(2)}`;
        labelIncomeBoost.textContent = `${currency}${incBoost.toFixed(2)}`;
        displayHorizonLabel.textContent = `At the end of ${months} month${months > 1 ? 's' : ''}`;

        // Monthly figures
        const baselineMonthlySurplus  = bIncome - bExpense;
        const projectedMonthlyIncome  = bIncome + incBoost;
        const projectedMonthlyExpense = Math.max(0, bExpense - expCut);
        const projectedMonthlySurplus = projectedMonthlyIncome - projectedMonthlyExpense;

        const monthlyImprovement = projectedMonthlySurplus - baselineMonthlySurplus;
        const cumulativeExtra    = monthlyImprovement * months;
        const projectedFinalBalance = initialBaseBalance + (projectedMonthlySurplus * months);

        // Update UI summary cards
        displayBaselineSurplus.textContent = fmt(baselineMonthlySurplus);
        displayBaselineSurplus.className = `card-value ${baselineMonthlySurplus >= 0 ? 'income' : 'expense'}`;

        displayProjectedSurplus.textContent = fmt(projectedMonthlySurplus);
        displayProjectedSurplus.className = `card-value ${projectedMonthlySurplus >= 0 ? 'income' : 'expense'}`;

        displayFutureBalance.textContent = fmt(projectedFinalBalance);
        displayFutureBalance.className = `card-value ${projectedFinalBalance >= 0 ? 'income' : 'expense'}`;

        displayMonthlyGain.textContent = fmt(monthlyImprovement);
        displayCumulativeExtra.textContent = fmt(cumulativeExtra);

        // Generate Chart Data over time
        const chartLabels = ['Today'];
        const baselineData = [initialBaseBalance];
        const scenarioData = [initialBaseBalance];

        for (let m = 1; m <= months; m++) {
            chartLabels.push(`Month ${m}`);
            baselineData.push(initialBaseBalance + (baselineMonthlySurplus * m));
            scenarioData.push(initialBaseBalance + (projectedMonthlySurplus * m));
        }

        renderChart(chartLabels, baselineData, scenarioData);
    }

    function renderChart(labels, baselineData, scenarioData) {
        const ctx = document.getElementById('projectionChart').getContext('2d');
        if (!ctx) return;

        if (chartInstance) {
            chartInstance.destroy();
        }

        chartInstance = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Scenario Projection',
                        data: scenarioData,
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.3,
                        pointRadius: 4,
                        pointBackgroundColor: '#10b981'
                    },
                    {
                        label: 'Current Trajectory',
                        data: baselineData,
                        borderColor: '#64748b',
                        borderWidth: 2,
                        borderDash: [5, 5],
                        fill: false,
                        tension: 0.3,
                        pointRadius: 3,
                        pointBackgroundColor: '#64748b'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        ticks: {
                            callback: function(val) {
                                return currency + val.toLocaleString();
                            }
                        },
                        grid: {
                            color: '#f1f5f9'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                },
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            font: {
                                family: "'Inter', sans-serif",
                                size: 12
                            }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const val = context.parsed.y || 0;
                                return ` ${context.dataset.label}: ${currency}${val.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
                            }
                        }
                    }
                }
            }
        });
    }

    // Run initial calculation
    updateSimulation();
});
</script>

<?php require_once 'footer.php'; ?>
