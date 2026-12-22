<?php

declare(strict_types=1);

namespace Akked\Infrastructure\Persistence;

use Akked\Domain\Network\CustomerHistory;
use Akked\Domain\Network\DeliveryOutcome;
use Akked\Domain\Network\PhoneHasher;
use Akked\Domain\Network\RefusalNetwork;
use Akked\Domain\Phone\TunisianPhoneNumber;

/**
 * Stores delivery outcomes in PostgreSQL (production) or SQLite (local, zero setup).
 * Only keyed hashes of phone numbers are written, never the numbers themselves.
 */
final class PdoRefusalNetwork implements RefusalNetwork
{
    public function __construct(
        private readonly \PDO $pdo,
        private readonly PhoneHasher $hasher,
    ) {
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    }

    public static function fromDsn(string $dsn, PhoneHasher $hasher, ?string $user = null, ?string $password = null): self
    {
        if (str_starts_with($dsn, 'sqlite:')) {
            $file = substr($dsn, strlen('sqlite:'));
            if (':memory:' !== $file && !is_dir(dirname($file))) {
                mkdir(dirname($file), 0775, true);
            }
        }

        $network = new self(new \PDO($dsn, $user, $password), $hasher);
        $network->migrate();

        return $network;
    }

    public function migrate(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS delivery_outcomes (
                phone_hash CHAR(64) NOT NULL,
                shop_id VARCHAR(64) NOT NULL,
                outcome VARCHAR(16) NOT NULL,
                recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_delivery_outcomes_phone ON delivery_outcomes (phone_hash)');
    }

    public function historyOf(TunisianPhoneNumber $phone): CustomerHistory
    {
        $statement = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN outcome = 'delivered' THEN 1 ELSE 0 END), 0) AS delivered,
                COALESCE(SUM(CASE WHEN outcome = 'refused' THEN 1 ELSE 0 END), 0) AS refused,
                COUNT(DISTINCT shop_id) AS shops
             FROM delivery_outcomes WHERE phone_hash = :hash"
        );
        $statement->execute(['hash' => $this->hasher->hash($phone)]);
        /** @var array{delivered: int|string, refused: int|string, shops: int|string} $row */
        $row = $statement->fetch(\PDO::FETCH_ASSOC);

        return new CustomerHistory((int) $row['delivered'], (int) $row['refused'], (int) $row['shops']);
    }

    public function record(TunisianPhoneNumber $phone, DeliveryOutcome $outcome, string $shopId): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO delivery_outcomes (phone_hash, shop_id, outcome) VALUES (:hash, :shop, :outcome)'
        );
        $statement->execute([
            'hash' => $this->hasher->hash($phone),
            'shop' => $shopId,
            'outcome' => $outcome->value,
        ]);
    }
}
