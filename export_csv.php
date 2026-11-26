<?php
// export_csv.php — Secure CSV Exporter for FinSight
require_once 'auth.php'; // Enforce authentication middleware (NO HTML headers/footers)
require_once 'db.php';   // PDO database connection

$user_id = $_SESSION['user_id'];
$currency_symbol = $_SESSION['currency_symbol'] ?? '$';

// Clean any preceding output buffer to avoid corrupting CSV headers
if (ob_get_level()) {
    ob_end_clean();
}

// Retrieve and validate date range parameters
$start_date = trim($_GET['start_date'] ?? date('Y-m-01'));
$end_date   = trim($_GET['end_date'] ?? date('Y-m-d'));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
    $start_date = '1970-01-01';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
    $end_date = '2099-12-31';
}
if ($start_date > $end_date) {
    $temp = $start_date;
    $start_date = $end_date;
    $end_date = $temp;
}

// -----------------------------------------------------------------------------
// Fetch transactions for the requested date range using prepared statements
// -----------------------------------------------------------------------------
try {
    $stmt = $pdo->prepare("
        SELECT t.id, t.transaction_date, t.type, 
               COALESCE(c.name, 'Uncategorized') AS category_name, 
               COALESCE(t.description, '') AS description, 
               t.amount, 
               t.created_at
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
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Error exporting report: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}

// -----------------------------------------------------------------------------
// HTTP Headers to force immediate CSV file download
// -----------------------------------------------------------------------------
$filename = "finsight_report_{$start_date}_to_{$end_date}.csv";

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

// Open standard PHP output stream
$output = fopen('php://output', 'w');

// Output UTF-8 Byte Order Mark (BOM) so Excel respects UTF-8 encoding
fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

// Write CSV Header Row
fputcsv($output, [
    'Transaction ID',
    'Date',
    'Type',
    'Category',
    'Description',
    'Amount (' . $currency_symbol . ')',
    'Created At'
]);

// -----------------------------------------------------------------------------
// Security Constraint: Formula / CSV Injection Defense
// If any cell value starts with '=', '+', '-', or '@', prepend a single quote (')
// -----------------------------------------------------------------------------
foreach ($transactions as $tx) {
    $clean_row = [];

    // Format fields
    $fields = [
        $tx['id'],
        $tx['transaction_date'],
        ucfirst($tx['type']),
        $tx['category_name'],
        $tx['description'],
        number_format((float)$tx['amount'], 2, '.', ''),
        $tx['created_at']
    ];

    foreach ($fields as $cell) {
        $cell_str = (string)$cell;
        // Check for CSV Injection dangerous starting characters
        if (strlen($cell_str) > 0 && in_array($cell_str[0], ['=', '+', '-', '@'], true)) {
            $cell_str = "'" . $cell_str;
        }
        $clean_row[] = $cell_str;
    }

    fputcsv($output, $clean_row);
}

fclose($output);
exit();
?>
