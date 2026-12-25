<?php

declare(strict_types=1);

namespace BillMaster\Core;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $connection = null;
    private static string $driver = 'mysql';

    public static function connection(): PDO
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        Env::load();
        $driver = strtolower(Env::get('DB_CONNECTION', 'mysql') ?? 'mysql');
        self::$driver = $driver;

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        try {
            if ($driver === 'sqlite') {
                $dbPath = Env::get('DB_SQLITE_PATH', 'storage/bill_master.sqlite') ?? 'storage/bill_master.sqlite';
                if ($dbPath !== ':memory:' && !str_starts_with($dbPath, '/')) {
                    $dbPath = dirname(__DIR__, 2) . '/' . ltrim($dbPath, '/');
                }
                if ($dbPath !== ':memory:') {
                    $dir = dirname($dbPath);
                    if (!is_dir($dir)) {
                        mkdir($dir, 0775, true);
                    }
                }
                $pdo = new PDO('sqlite:' . $dbPath, null, null, $options);
                $pdo->exec('PRAGMA foreign_keys = ON;');
                $pdo->exec('PRAGMA journal_mode = WAL;');
                self::$connection = $pdo;
                return self::$connection;
            }

            $host = Env::get('DB_HOST', '127.0.0.1');
            $port = Env::get('DB_PORT', '3306');
            $dbName = Env::get('DB_DATABASE', 'bill_master');
            $username = Env::get('DB_USERNAME', 'bill_master_user');
            $password = Env::get('DB_PASSWORD', '');

            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $dbName);
            self::$connection = new PDO($dsn, $username, $password, $options);
            return self::$connection;
        } catch (PDOException $e) {
            throw new RuntimeException('Database connection failed: ' . $e->getMessage(), 0, $e);
        }
    }

    public static function setConnection(PDO $pdo, string $driver = 'sqlite'): void
    {
        self::$connection = $pdo;
        self::$driver = $driver;
    }

    public static function reset(): void
    {
        self::$connection = null;
    }

    public static function driver(): string
    {
        return self::$driver;
    }

    public static function beginTransaction(): void
    {
        $pdo = self::connection();
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }
    }

    public static function commit(): void
    {
        $pdo = self::connection();
        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
    }

    public static function rollBack(): void
    {
        $pdo = self::connection();
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}
