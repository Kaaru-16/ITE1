<?php
// Builds a local XAMPP copy of the Teyvat database for development and testing.
// Reads structure, nations and packages from the hosted database (read-only),
// writes everything else to the local MySQL server only.
//
// Usage (PowerShell):
//   $env:TEYVAT_LOCAL_DIRECTOR_PASSWORD = '<at least 12 characters>'
//   php database/scripts/local-copy.php [local_database_name]
// Then point the app at it:  $env:TEYVAT_DB_CONFIG = 'C:/xampp/teyvat-travel/local-db.php'
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$name = $argv[1] ?? 'teyvat_local';
if (!preg_match('/\A[a-z0-9_]{1,40}\z/', $name) || $name === 'teyvat_travel') {
    fwrite(STDERR, "Choose a local database name of lowercase letters, digits and underscores (not teyvat_travel).\n");
    exit(1);
}
require dirname(__DIR__, 2) . '/shared/passwords.php';
$password = getenv('TEYVAT_LOCAL_DIRECTOR_PASSWORD');
if ($password === false || mb_strlen($password) < 12 || !bcryptSafe($password)) {
    fwrite(STDERR, "Set TEYVAT_LOCAL_DIRECTOR_PASSWORD to 12-72 characters for the local Director account.\n");
    exit(1);
}

$localUser = getenv('TEYVAT_LOCAL_DB_USER') ?: 'root';
$localPassword = getenv('TEYVAT_LOCAL_DB_PASSWORD') ?: '';
$localConfigPath = getenv('TEYVAT_LOCAL_DB_CONFIG') ?: 'C:/xampp/teyvat-travel/local-db.php';

require dirname(__DIR__) . '/connection.php';           // hosted source, read only
require __DIR__ . '/tranche4-migrate.php';
$source = $pdo;

$local = new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4', $localUser, $localPassword, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$local->exec("DROP DATABASE IF EXISTS `$name`");
$local->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$local->exec("USE `$name`");
$local->exec("SET SESSION sql_mode = CONCAT(@@sql_mode, ',ANSI_QUOTES')");

$tables = ['nations', 'packages', 'users', 'customer_data', 'departures', 'order_details', 'order_payments'];
foreach ($tables as $table) {
    $ddl = $source->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
    $ddl = str_replace('utf8mb4_0900_ai_ci', 'utf8mb4_unicode_ci', $ddl);
    $local->exec(preg_replace('/\sAUTO_INCREMENT=\d+/', '', $ddl));
}
foreach (['create_booking_inquiry', 'assign_all_bookings'] as $procedure) {
    $body = $source->query("SHOW CREATE PROCEDURE `$procedure`")->fetch(PDO::FETCH_NUM)[2];
    $local->exec('CREATE ' . substr($body, strpos($body, 'PROCEDURE')));
}
foreach (['nations', 'packages'] as $table) {
    foreach ($source->query("SELECT * FROM `$table`")->fetchAll() as $row) {
        $columns = array_keys($row);
        $local->prepare("INSERT INTO `$table` (`" . implode('`, `', $columns) . '`) VALUES ('
            . implode(', ', array_fill(0, count($columns), '?')) . ')')->execute(array_values($row));
    }
}
$local->exec("SET SESSION sql_mode = REPLACE(@@sql_mode, 'ANSI_QUOTES', '')");
foreach (runTranche4Migration($local) as $step) echo "- $step\n";

$local->prepare("INSERT INTO users (display_name, email, password_hash, role, access_status, booking_access)
    VALUES ('Local Director', 'director@teyvat.test', ?, 'director', 'approved', 'review')")
    ->execute([hashPassword($password)]);

// Sample departures so the customer catalog has slots to book.
$insert = $local->prepare('INSERT INTO departures (package_id, tour_code, itinerary, start_date, end_date, departure_city,
    destination_city, category, carrier, price, downpayment, commission, capacity, published)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
$day = static fn(int $offset) => (new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))
    ->modify("+$offset days")->format('Y-m-d');
$offset = 14;
foreach ($local->query('SELECT package_id, package_name, package_price FROM packages ORDER BY package_id')->fetchAll() as $i => $package) {
    $code = strtoupper(substr($package['package_name'], 0, 3));
    foreach ([0, 21] as $later) {
        $start = $offset + $later;
        $insert->execute([$package['package_id'], "$code-" . str_replace('-', '', $day($start)),
            $package['package_name'] . ' highlights tour', $day($start), $day($start + 3), 'Manila',
            $package['package_name'] . ' City', $i % 2 ? 'Culture' : 'Adventure', 'Teyvat Air',
            $package['package_price'], round($package['package_price'] * 0.2, 2), round($package['package_price'] * 0.05, 2),
            12, ]);
    }
    $offset += 3;
}

$config = var_export(['host' => '127.0.0.1', 'port' => 3306, 'database' => $name,
    'username' => $localUser, 'password' => $localPassword, 'ca' => null], true);
file_put_contents($localConfigPath, "<?php\nreturn $config;\n");
echo "Local database `$name` ready. Config written to $localConfigPath\n";
echo "Director sign-in: director@teyvat.test (password from TEYVAT_LOCAL_DIRECTOR_PASSWORD)\n";
