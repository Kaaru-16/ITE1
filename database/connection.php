<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

// TEYVAT_DB_CONFIG points tests at another database (such as the local copy).
$configPath = getenv("TEYVAT_DB_CONFIG") ?: __DIR__ . "/config/db.php";

// The settings ship with the project (database/config); only the password file is added on each computer.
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
    // 1045 with no password: config/db-password.txt is missing on this computer.
    if ($config["password"] === "" && str_contains($error->getMessage(), "[1045]")) {
        throw new RuntimeException("The database password is missing on this computer. Save it in database/config/db-password.txt.", 0, $error);
    }
    // 2002: no answer from the server, so this network or the Aiven IP allowlist blocks it.
    if (!str_contains($error->getMessage(), "[2002]")) throw $error;
    throw new RuntimeException("This computer cannot reach the database server on port {$config['port']}. Its network or firewall blocks that port, or the database's allowed IP list does not include this computer.", 0, $error);
}