<?php
// db.php — Centralized PDO Database Connection for FinSight
// Supports cloud deployment environment variables with fallback to local XAMPP defaults.

$host    = getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? '127.0.0.1');
$port    = getenv('DB_PORT') ?: ($_ENV['DB_PORT'] ?? '3306');
$dbname  = getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? 'finsight_db');
$user    = getenv('DB_USER') ?: ($_ENV['DB_USER'] ?? 'root');
$pass    = getenv('DB_PASS') !== false ? getenv('DB_PASS') : ($_ENV['DB_PASS'] ?? '');
$db_ssl  = getenv('DB_SSL') ?: ($_ENV['DB_SSL'] ?? '');
$ssl_ca  = getenv('DB_SSL_CA') ?: ($_ENV['DB_SSL_CA'] ?? null);
$charset = 'utf8mb4';

$dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

// Enable SSL when DB_SSL=true (e.g. for TiDB Cloud, Aiven, PlanetScale, AWS RDS)
if (strtolower((string)$db_ssl) === 'true' || $db_ssl === '1') {
    $attrVerifyCert = defined('Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')
        ? constant('Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')
        : (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT') ? PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT : null);

    $attrSslCa = defined('Pdo\Mysql::ATTR_SSL_CA')
        ? constant('Pdo\Mysql::ATTR_SSL_CA')
        : (defined('PDO::MYSQL_ATTR_SSL_CA') ? PDO::MYSQL_ATTR_SSL_CA : null);

    if ($attrVerifyCert !== null) {
        $options[$attrVerifyCert] = false;
    }
    if ($attrSslCa !== null) {
        if (!empty($ssl_ca) && file_exists($ssl_ca)) {
            $options[$attrSslCa] = $ssl_ca;
        } elseif (file_exists('/etc/ssl/certs/ca-certificates.crt')) {
            $options[$attrSslCa] = '/etc/ssl/certs/ca-certificates.crt';
        } elseif (file_exists('/etc/pki/tls/certs/ca-bundle.crt')) {
            $options[$attrSslCa] = '/etc/pki/tls/certs/ca-bundle.crt';
        } else {
            $options[$attrSslCa] = true;
        }
    }
}

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    // If running in cloud (Vercel) without configured DB_HOST, display a clear, styled setup card
    $is_vercel = !empty(getenv('VERCEL')) || !empty($_ENV['VERCEL']);
    if ($is_vercel && ($host === '127.0.0.1' || $host === 'localhost')) {
        header("Content-Type: text/html; charset=UTF-8");
        die("<!DOCTYPE html>
        <html lang='en'>
        <head>
            <meta charset='UTF-8'>
            <title>FinSight — Database Setup Required</title>
            <link rel='stylesheet' href='/style.css'>
        </head>
        <body style='display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px;background:#0f172a;color:#f8fafc;font-family:sans-serif;'>
            <div style='max-width:560px;background:#1e293b;border:1px solid #334155;border-radius:12px;padding:32px;box-shadow:0 10px 25px rgba(0,0,0,0.4);text-align:center;'>
                <div style='width:52px;height:52px;background:rgba(16,185,129,0.15);color:#10b981;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px auto;font-size:24px;'>✓</div>
                <h2 style='color:#ffffff;margin-bottom:8px;font-size:1.5rem;'>FinSight PHP Engine is Running on Vercel!</h2>
                <p style='color:#94a3b8;font-size:0.95rem;line-height:1.5;margin-bottom:24px;'>
                    Your pages are executing properly. To load the login screen and user data, connect your cloud MySQL database (such as free TiDB Cloud, Aiven, or PlanetScale).
                </p>
                <div style='background:#0f172a;border:1px solid #334155;border-radius:8px;padding:16px;text-align:left;font-family:monospace;font-size:0.85rem;color:#38bdf8;margin-bottom:20px;'>
                    <div style='color:#64748b;margin-bottom:8px;'># In Vercel Project Settings &rarr; Environment Variables:</div>
                    DB_HOST = &lt;your-cloud-mysql-host&gt;<br>
                    DB_PORT = 4000 (or 3306)<br>
                    DB_NAME = finsight_db<br>
                    DB_USER = &lt;your-cloud-username&gt;<br>
                    DB_PASS = &lt;your-cloud-password&gt;<br>
                    DB_SSL  = true
                </div>
                <p style='font-size:0.85rem;color:#64748b;margin:0;'>
                    After adding the environment variables in Vercel, trigger a quick <strong>Redeploy</strong> in your Vercel dashboard.
                </p>
            </div>
        </body>
        </html>");
    }
    die("Database Connection Error: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}
