<?php
// ==============================================================================
// db.example.php — Database Connection Template for FinSight
// Instructions: Copy this file to 'db.php' or configure environment variables.
// ==============================================================================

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
    die("Database Connection Error: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}
