<?php
// The password is not on GitHub: save it in db-password.txt next to this file (ask the team for it).
return [
    'host' => 'mysql-1aa7ee8c-teyvatteyvattravelservices-7afb.d.aivencloud.com',
    'port' => 17699,
    'database' => 'teyvat_travel',
    'username' => 'avnadmin',
    'password' => trim((string) @file_get_contents(__DIR__ . '/db-password.txt')),
    'ca' => __DIR__ . '/ca.pem',
];
