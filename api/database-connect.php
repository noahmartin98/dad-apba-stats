<?php
$host     = "gateway01.us-east-1.prod.aws.tidbcloud.com";
$port     = "4000";
$dbname   = "dad_apba_stats";
$username = "49EVDe1b1c8QVRU.root";
$password = "C0MC1qAbvKJWFthW";

$ssl_ca = file_exists('/etc/ssl/certs/ca-certificates.crt')
    ? '/etc/ssl/certs/ca-certificates.crt'
    : __DIR__ . '/isrgrootx1.pem';

$ssl_attr = defined('Pdo\Mysql::ATTR_SSL_CA')
    ? \Pdo\Mysql::ATTR_SSL_CA
    : PDO::MYSQL_ATTR_SSL_CA;

$dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    $ssl_attr                    => $ssl_ca,
];

try {
    $conn = new PDO($dsn, $username, $password, $options);
    $conn->exec("SET SESSION sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''));");
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}
?>