<?php

declare(strict_types=1);

namespace Confirmi\Infrastructure\Persistence;

/**
 * Opens the database (SQLite by default, PostgreSQL in production) and creates
 * the tables if they are missing. The SQL is written to work on both.
 */
final class Database
{
    public static function connect(string $dsn, ?string $user = null, ?string $password = null): \PDO
    {
        if (str_starts_with($dsn, 'sqlite:')) {
            $file = substr($dsn, strlen('sqlite:'));
            if (':memory:' !== $file && !is_dir(dirname($file))) {
                mkdir(dirname($file), 0775, true);
            }
        }

        $pdo = new \PDO($dsn, '' === $user ? null : $user, '' === $password ? null : $password);
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        self::migrate($pdo);

        return $pdo;
    }

    public static function migrate(\PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS delivery_outcomes (
                phone_hash CHAR(64) NOT NULL,
                shop_id VARCHAR(64) NOT NULL,
                outcome VARCHAR(16) NOT NULL,
                recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_delivery_outcomes_phone ON delivery_outcomes (phone_hash)');

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS orders (
                id VARCHAR(32) PRIMARY KEY,
                shop_id VARCHAR(64) NOT NULL,
                message TEXT NOT NULL,
                analysis TEXT NOT NULL,
                phone VARCHAR(8),
                status VARCHAR(32) NOT NULL,
                last_reply TEXT,
                created_at VARCHAR(32) NOT NULL,
                updated_at VARCHAR(32) NOT NULL
            )'
        );
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_orders_shop ON orders (shop_id, created_at)');
    }
}
