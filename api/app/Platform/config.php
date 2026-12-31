<?php

use App\Modules\Kernel\Users\Users\UsersModel;

// An UPDATE answers how many rows it found, as SQLite does, not how many it changed: code that reads 0 as "no such row"
// (a report's progress written twice in one second) would otherwise take an unchanged row for a missing one.
$mysqlOptions = extension_loaded('pdo_mysql') ? [PDO::MYSQL_ATTR_FOUND_ROWS => true] : [];

return [
    'auth.providers.users' => [
        'driver' => 'eloquent',
        'model' => UsersModel::class,
    ],

    'database.default' => 'main_'.env('DB_DRIVER', 'mysql'),

    // Where the logs live. Code reads config('database.logs'), never env(): with a cached configuration env() is empty.
    'database.logs' => 'logs_'.env('DB_DRIVER', 'mysql'),

    'queue.failed.database' => 'logs_'.env('DB_DRIVER', 'mysql'),

    'queue.connections.database.connection' => 'logs_'.env('DB_DRIVER', 'mysql'),

    'cache.stores.database.connection' => 'logs_'.env('DB_DRIVER', 'sqlite'),

    'database.connections.main_sqlite' => [
        'driver' => 'sqlite',
        'database' => env('DB_DATABASE', base_path('database/main_database.sqlite')),
        'prefix' => '',
        'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
        // Concurrent writers (php -S workers, the queue) wait for the lock instead of failing at once with 'database is locked':
        // a busy timeout, and transactions that take the write lock up front (a read-then-write one cannot wait for it).
        // Laravel applies transaction_mode on PHP 8.4+ only, which the servers and CI run.
        'busy_timeout' => (int) env('DB_BUSY_TIMEOUT', 5000),
        'transaction_mode' => env('DB_SQLITE_TRANSACTION_MODE', 'IMMEDIATE'),
    ],

    'database.connections.main_testing' => [
        'driver' => 'sqlite',
        //             'database' => ':memory:',
        'database' => env('DB_DATABASE', base_path('database/main_testing_database.sqlite')),
        'prefix' => '',
    ],

    'database.connections.main_mysql' => [
        'driver' => 'mysql',
        'host' => env('DB_HOST', '127.0.0.1'),
        'port' => env('DB_PORT', '3306'),
        'database' => env('DB_DATABASE'),
        'username' => env('DB_USERNAME'),
        'password' => env('DB_PASSWORD'),
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'prefix' => '',
        'strict' => true,
        'engine' => null,
        // A save reads what is committed, each time it reads. On MySQL's own default (REPEATABLE READ) a save's first
        // plain read fixes what its later ones see: after validating, it would wait its turn for a locked record and
        // then still add up the figures from before its turn, so two saves at once could both take the last goods.
        'isolation_level' => 'READ COMMITTED',
        'options' => $mysqlOptions,
    ],

    'database.connections.logs_mysql' => [
        'driver' => 'mysql',
        'host' => env('LOGS_DB_HOST', '127.0.0.1'),
        'port' => env('LOGS_DB_PORT', '3306'),
        'database' => env('LOGS_DB_DATABASE'),
        'username' => env('LOGS_DB_USERNAME'),
        'password' => env('LOGS_DB_PASSWORD'),
        'options' => $mysqlOptions,
    ],

    'database.connections.logs_sqlite' => [
        'driver' => 'sqlite',
        'database' => env('LOGS_DB_DATABASE', base_path('database/logs_database.sqlite')),
        'prefix' => '',
        'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
        // Concurrent writers (php -S workers, the queue) wait for the lock instead of failing at once with 'database is locked':
        // a busy timeout, and transactions that take the write lock up front (a read-then-write one cannot wait for it).
        // Laravel applies transaction_mode on PHP 8.4+ only, which the servers and CI run.
        'busy_timeout' => (int) env('DB_BUSY_TIMEOUT', 5000),
        'transaction_mode' => env('DB_SQLITE_TRANSACTION_MODE', 'IMMEDIATE'),
    ],

    //    'database.connections.logs_testing' => [
    //        'driver' => 'sqlite',
    // //            'database' => ':memory:',
    //        'database' => env('LOGS_DB_DATABASE', base_path('database/logs_testing_database.sqlite')),
    //        'prefix' => '',
    //    ],

];
