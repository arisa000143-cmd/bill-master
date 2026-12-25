<?php

declare(strict_types=1);

namespace BillMaster\Core;

use PDO;

final class Migrator
{
    public static function run(PDO $pdo, string $driver, string $migrationsDir): array
    {
        if ($driver === 'sqlite') {
            $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                migration VARCHAR(255) NOT NULL UNIQUE,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )');
        } else {
            $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                migration VARCHAR(255) NOT NULL UNIQUE,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        }

        $stmt = $pdo->query('SELECT migration FROM schema_migrations');
        $applied = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
        $appliedSet = array_flip($applied ?: []);

        $files = glob(rtrim($migrationsDir, '/') . '/*.sql') ?: [];
        sort($files);

        $newlyApplied = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (isset($appliedSet[$name])) {
                continue;
            }
            $sql = file_get_contents($file);
            if ($sql === false) {
                continue;
            }
            if ($driver === 'sqlite') {
                $sql = self::toSqlite($sql);
            }

            $statements = self::splitSql($sql);
            foreach ($statements as $statement) {
                $pdo->exec($statement);
            }

            $insert = $pdo->prepare('INSERT INTO schema_migrations (migration) VALUES (:migration)');
            $insert->execute(['migration' => $name]);
            $newlyApplied[] = $name;
        }

        return $newlyApplied;
    }

    private static function toSqlite(string $sql): string
    {
        // Strip SQL comments
        $lines = explode("\n", $sql);
        $clean = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*--/', $line)) {
                continue;
            }
            $clean[] = $line;
        }
        $sql = implode("\n", $clean);

        // Replace MySQL types & clauses with SQLite equivalents
        $sql = preg_replace('/BIGINT\s+UNSIGNED\s+AUTO_INCREMENT\s+PRIMARY\s+KEY/i', 'INTEGER PRIMARY KEY AUTOINCREMENT', $sql) ?? $sql;
        $sql = preg_replace('/INT\s+UNSIGNED\s+AUTO_INCREMENT\s+PRIMARY\s+KEY/i', 'INTEGER PRIMARY KEY AUTOINCREMENT', $sql) ?? $sql;
        $sql = preg_replace('/BIGINT\s+UNSIGNED/i', 'INTEGER', $sql) ?? $sql;
        $sql = preg_replace('/INT\s+UNSIGNED/i', 'INTEGER', $sql) ?? $sql;
        $sql = preg_replace('/TINYINT\s*\(\d+\)\s*UNSIGNED/i', 'INTEGER', $sql) ?? $sql;
        $sql = preg_replace('/TINYINT\s+UNSIGNED/i', 'INTEGER', $sql) ?? $sql;
        $sql = preg_replace('/TINYINT\s*\(\d+\)/i', 'INTEGER', $sql) ?? $sql;
        $sql = preg_replace('/ENUM\s*\([^)]+\)/i', 'TEXT', $sql) ?? $sql;
        $sql = preg_replace('/\bJSON\b/i', 'TEXT', $sql) ?? $sql;
        $sql = preg_replace('/ON\s+UPDATE\s+CURRENT_TIMESTAMP/i', '', $sql) ?? $sql;
        $sql = preg_replace('/ENGINE\s*=\s*InnoDB[^;]*/i', '', $sql) ?? $sql;

        // Remove MySQL inline INDEX / KEY / UNIQUE KEY definitions inside CREATE TABLE, keeping CONSTRAINT
        $sql = preg_replace('/,\s*(?:UNIQUE\s+)?KEY\s+[`"\w]+\s*\([^)]+\)/i', '', $sql) ?? $sql;
        $sql = preg_replace('/,\s*INDEX\s+[`"\w]+\s*\([^)]+\)/i', '', $sql) ?? $sql;

        return $sql;
    }

    /**
     * @return list<string>
     */
    private static function splitSql(string $sql): array
    {
        $parts = explode(';', $sql);
        $out = [];
        foreach ($parts as $part) {
            $trimmed = trim($part);
            if ($trimmed !== '') {
                $out[] = $trimmed;
            }
        }
        return $out;
    }
}
