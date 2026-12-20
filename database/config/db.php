<?php
// The password is in db-password.txt next to this file.
return [
    'host' => 'mysql-1aa7ee8c-teyvatteyvattravelservices-7afb.d.aivencloud.com',
    'port' => 17699,
    'database' => 'teyvat_travel',
    'username' => 'avnadmin',
    'password' => trim((string) @file_get_contents(__DIR__ . '/db-password.txt')),
    'ca' => __DIR__ . '/ca.pem',
];
