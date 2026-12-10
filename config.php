<?php
// Finds MySQL on MAMP or XAMPP automatically and creates the database.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function db() {
    $tries = [              // host, user, password, port
        ['127.0.0.1', 'root', 'root', 8889],  // MAMP default
        ['127.0.0.1', 'root', '',     3306],  // XAMPP default
        ['127.0.0.1', 'root', 'root', 3306],  // MAMP on port 3306
    ];
    // Use the server that matches the PHP you opened
    if (stripos(__DIR__, 'xampp') !== false) $tries = [$tries[1], $tries[0], $tries[2]];

    foreach ($tries as [$host, $user, $pass, $port]) {
        try {
            $c = new mysqli($host, $user, $pass, '', $port);
        } catch (mysqli_sql_exception $e) {
            continue;
        }
        $c->set_charset('utf8mb4');
        $c->query("CREATE DATABASE IF NOT EXISTS time_capsule CHARACTER SET utf8mb4");
        $c->select_db('time_capsule');
        foreach (array_filter(array_map('trim', explode(';', file_get_contents(__DIR__ . '/database.sql')))) as $sql) {
            $c->query($sql);
        }
        return $c;
    }
    throw new Exception('Cannot connect to MySQL. Start MySQL in MAMP or XAMPP.');
}
