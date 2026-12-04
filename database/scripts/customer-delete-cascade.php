<?php
// Lets a customer row be deleted (or its id changed) by hand, e.g. in DBeaver: their bookings and those bookings'
// payments go with it. The site itself never deletes these rows.
//   php database/scripts/customer-delete-cascade.php                         shows the current rules
//   php database/scripts/customer-delete-cascade.php --confirm=<db>          switches them to CASCADE (the name must match)
//   php database/scripts/customer-delete-cascade.php --undo --confirm=<db>   puts back the default (deletes blocked)
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/connection.php';

const CASCADE_KEYS = [ // table => [constraint, column, parent table, parent column]
    'order_details' => ['fk_order_details_customer', 'customer_id', 'customer_data', 'customer_id'],
    'order_payments' => ['payment_order_fk', 'order_id', 'order_details', 'order_id'],
];

function printRules(PDO $db): void
{
    $rule = $db->prepare('SELECT UPDATE_RULE, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = ?');
    foreach (CASCADE_KEYS as $table => [$name, , $parent]) {
        $rule->execute([$name]);
        [$update, $delete] = $rule->fetch(PDO::FETCH_NUM) ?: ['missing', 'missing'];
        echo "- $table.$name -> $parent: on update $update, on delete $delete\n";
    }
}

$database = $pdo->query('SELECT DATABASE()')->fetchColumn();
$options = getopt('', ['confirm:', 'undo']);
echo "Database: $database\n";
if (($options['confirm'] ?? null) !== $database) {
    printRules($pdo);
    exit("Nothing changed. Add --confirm=$database to apply.\n");
}

$action = isset($options['undo']) ? '' : ' ON UPDATE CASCADE ON DELETE CASCADE';
foreach (CASCADE_KEYS as $table => [$name, $column, $parent, $parentColumn]) {
    // Two statements: a key cannot be dropped and re-added under the same name in one ALTER TABLE.
    $pdo->exec("ALTER TABLE $table DROP FOREIGN KEY $name");
    $pdo->exec("ALTER TABLE $table ADD CONSTRAINT $name FOREIGN KEY ($column) REFERENCES $parent ($parentColumn)$action");
}
printRules($pdo);
