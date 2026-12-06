<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

$configPath = getenv("TEYVAT_DB_CONFIG");
if (!$configPath) {
    $configPath = getenv("TEYVAT_PUBLIC_DEPLOYMENT") === "1"
        ? dirname(__DIR__, 2) . "/teyvat-db.php"
        : __DIR__ . "/config/db.php";
}

// The settings ship with the project (database/config), so a copy runs as is.
if (!is_readable($configPath)) {
    throw new RuntimeException("The database settings file $configPath is missing on this computer.");
}

$config = require $configPath;
if (!empty($config["ca"]) && !is_readable($config["ca"])) {
    throw new RuntimeException("The database CA file {$config['ca']} is missing on this computer.");
}
$sslCa = defined("Pdo\\Mysql::ATTR_SSL_CA") ? Pdo\Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA;
$sslVerify = defined("Pdo\\Mysql::ATTR_SSL_VERIFY_SERVER_CERT")
    ? Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT
    : PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT;
$initCommand = defined("Pdo\\Mysql::ATTR_INIT_COMMAND") ? Pdo\Mysql::ATTR_INIT_COMMAND : PDO::MYSQL_ATTR_INIT_COMMAND;

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_TIMEOUT => 8,
    // Read stored times in Philippine time.
    $initCommand => "SET time_zone = '+08:00'",
];
// The hosted database needs TLS; a local copy can skip "ca".
if (!empty($config["ca"])) {
    $options[$sslCa] = $config["ca"];
    $options[$sslVerify] = true;
}

try {
    $pdo = new PDO(
        "mysql:host={$config['host']};port={$config['port']};dbname={$config['database']};charset=utf8mb4",
        $config["username"],
        $config["password"],
        $options
    );
} catch (PDOException $error) {
    // 2002: no answer from the server, so this network or the Aiven IP allowlist blocks it.
    if (!str_contains($error->getMessage(), "[2002]")) throw $error;
    throw new RuntimeException("This computer cannot reach the database server on port {$config['port']}. Its network or firewall blocks that port, or the database's allowed IP list does not include this computer.", 0, $error);
}
