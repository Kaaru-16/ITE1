<?php
// Tranche 4 schema update. It only adds columns to the original tables; it creates no tables:
//   customer_data.password_hash    a traveler account is a customer row with a password
//   order_details.invoice_no, created_at, addons (chosen add-on codes), passengers (JSON list of the booking's travelers)
//   packages.description, is_active
// An earlier version kept accounts, invoice lines and passengers in tables of their own; those are dropped once empty.
// Run from the command line: php database/scripts/tranche4-migrate.php
// Every step checks the current schema first, so the script is safe to run more than once.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function migrationHasTable(PDO $db, string $table): bool
{
    $query = $db->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $query->execute([$table]);
    return (bool) $query->fetchColumn();
}

function migrationHasColumn(PDO $db, string $table, string $column): bool
{
    $query = $db->prepare('SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $query->execute([$table, $column]);
    return (bool) $query->fetchColumn();
}

function migrationHasIndex(PDO $db, string $table, string $index): bool
{
    $query = $db->prepare('SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
    $query->execute([$table, $index]);
    return (bool) $query->fetchColumn();
}

function migrationHasConstraint(PDO $db, string $table, string $name): bool
{
    $query = $db->prepare('SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?');
    $query->execute([$table, $name]);
    return (bool) $query->fetchColumn();
}

/** The columns Tranche 4 adds, in order; tranche4-rollback.php drops the same list. */
const TRANCHE4_COLUMNS = [
    ['customer_data', 'password_hash', 'VARCHAR(255) NULL'],
    ['order_details', 'invoice_no', 'VARCHAR(24) NULL, ADD UNIQUE KEY order_details_invoice_uq (invoice_no)'],
    ['order_details', 'created_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP'],
    ['order_details', 'addons', "VARCHAR(100) NOT NULL DEFAULT ''"],
    ['order_details', 'passengers', 'JSON NULL'],
    ['packages', 'description', "VARCHAR(500) NOT NULL DEFAULT ''"],
    ['packages', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1'],
];

function runTranche4Migration(PDO $db): array
{
    $steps = [];
    foreach (TRANCHE4_COLUMNS as [$table, $column, $definition]) {
        if (!migrationHasColumn($db, $table, $column)) {
            $db->exec("ALTER TABLE $table ADD $column $definition");
            $steps[] = "$table.$column added";
        }
    }
    if (!migrationHasIndex($db, 'customer_data', 'customer_data_email_idx')) {
        $db->exec('ALTER TABLE customer_data ADD KEY customer_data_email_idx (customer_email)');
        $steps[] = 'customer_data email index added';
    }
    $backfilled = $db->exec("UPDATE order_details SET invoice_no = CONCAT('INV-', LPAD(order_id, 6, '0'))
        WHERE invoice_no IS NULL");
    if ($backfilled) {
        $steps[] = "invoice numbers assigned to $backfilled existing bookings";
    }

    $separate = array_values(array_filter(['customer_accounts', 'invoice_items', 'passengers'],
        static fn(string $table): bool => migrationHasTable($db, $table)));
    foreach ($separate as $table) {
        if ($db->query("SELECT COUNT(*) FROM $table")->fetchColumn()) {
            throw new RuntimeException("$table still holds rows. Move them into the original tables, then run this again.");
        }
    }
    if (migrationHasConstraint($db, 'customer_data', 'customer_data_account_fk')) {
        $db->exec('ALTER TABLE customer_data DROP FOREIGN KEY customer_data_account_fk');
    }
    if (migrationHasColumn($db, 'customer_data', 'account_id')) {
        $db->exec('ALTER TABLE customer_data DROP COLUMN account_id');
        $steps[] = 'customer_data.account_id removed';
    }
    foreach ($separate as $table) {
        $db->exec("DROP TABLE $table");
        $steps[] = "separate $table table removed";
    }
    return $steps;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        require dirname(__DIR__) . '/connection.php';
        foreach (runTranche4Migration($pdo) as $step) {
            echo "- $step\n";
        }
        echo "Tranche 4 schema update complete.\n";
    } catch (Throwable $error) {
        fwrite(STDERR, 'Migration failed: ' . $error->getMessage() . PHP_EOL);
        exit(1);
    }
}