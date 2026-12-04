<?php
// Undoes tranche4-migrate.php: drops the columns and the index it added to the original tables.
// Run it only after the pre-Tranche 4 code is back in place; the current code needs these columns.
//   php database/scripts/tranche4-rollback.php                  shows what blocks it and what it would drop
//   php database/scripts/tranche4-rollback.php --confirm=<db>   drops them in that database (the name must match)
// It refuses while any Tranche 4 data exists, because dropping that data cannot be undone. Each step checks the
// schema first, so a run that stops part-way can be run again.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/tranche4-migrate.php';

/** Rows holding data only Tranche 4 has, by what they are. Empty means nothing would be lost. */
function tranche4Blockers(PDO $db): array
{
    $checks = [
        ['traveler accounts', 'customer_data', 'password_hash', 'SELECT COUNT(*) FROM customer_data WHERE password_hash IS NOT NULL'],
        ['bookings with add-ons', 'order_details', 'addons', "SELECT COUNT(*) FROM order_details WHERE addons <> ''"],
        ['bookings with passenger records', 'order_details', 'passengers', 'SELECT COUNT(*) FROM order_details WHERE passengers IS NOT NULL'],
        // The migration gave older bookings INV-000123; any other number was issued by the new booking flow.
        ['invoice numbers from the new booking flow', 'order_details', 'invoice_no',
            "SELECT COUNT(*) FROM order_details WHERE invoice_no <> CONCAT('INV-', LPAD(order_id, 6, '0'))"],
        ['package descriptions', 'packages', 'description', "SELECT COUNT(*) FROM packages WHERE description <> ''"],
        ['hidden packages (they would be offered again)', 'packages', 'is_active', 'SELECT COUNT(*) FROM packages WHERE is_active = 0'],
    ];
    $found = [];
    foreach ($checks as [$label, $table, $column, $sql]) {
        if (migrationHasColumn($db, $table, $column) && ($count = (int) $db->query($sql)->fetchColumn())) $found[$label] = $count;
    }
    return $found;
}

/** The migration's changes still present, as [label, SQL] in the order they are dropped. */
function tranche4RollbackSteps(PDO $db): array
{
    $steps = [];
    if (migrationHasIndex($db, 'customer_data', 'customer_data_email_idx')) {
        $steps[] = ['customer_data email index', 'ALTER TABLE customer_data DROP INDEX customer_data_email_idx'];
    }
    foreach (TRANCHE4_COLUMNS as [$table, $column]) {
        if (migrationHasColumn($db, $table, $column)) $steps[] = ["$table.$column", "ALTER TABLE $table DROP COLUMN $column"];
    }
    return $steps;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $step = 'connecting';
    try {
        require dirname(__DIR__) . '/connection.php';
        $database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
        echo "Database: $database\n";
        $blockers = tranche4Blockers($pdo);
        foreach ($blockers as $label => $count) echo "Blocked: $count $label\n";
        if ($blockers) {
            fwrite(STDERR, "Nothing was changed. Export or remove the Tranche 4 data above first.\n");
            exit(2);
        }
        $steps = tranche4RollbackSteps($pdo);
        if (!$steps) exit("Nothing to roll back.\n");
        $confirmed = in_array("--confirm=$database", $argv, true);
        foreach ($steps as [$label, $sql]) {
            $step = $label;
            if ($confirmed) $pdo->exec($sql);
            echo ($confirmed ? 'Dropped: ' : 'Would drop: ') . "$label\n";
        }
        echo $confirmed ? "Tranche 4 rollback complete.\n" : "Dry run only. To drop these, run again with --confirm=$database\n";
    } catch (Throwable $error) {
        fwrite(STDERR, "Rollback stopped at $step: " . $error->getMessage() . "\nRun it again to continue.\n");
        exit(1);
    }
}
