<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use BillMaster\Core\Database;
use BillMaster\Core\Env;
use BillMaster\Core\Migrator;

Env::load();
$pdo = Database::connection();
$driver = Database::driver();
$applied = Migrator::run($pdo, $driver, __DIR__ . '/migrations');

if ($applied === []) {
    echo "No new migrations to apply.\n";
} else {
    foreach ($applied as $m) {
        echo "Applied migration: {$m}\n";
    }
}
