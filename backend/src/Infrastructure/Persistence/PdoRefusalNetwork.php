<?php

declare(strict_types=1);

namespace Confirmi\Infrastructure\Persistence;

use Confirmi\Domain\Network\CustomerHistory;
use Confirmi\Domain\Network\DeliveryOutcome;
use Confirmi\Domain\Network\PhoneHasher;
use Confirmi\Domain\Network\RefusalNetwork;
use Confirmi\Domain\Phone\TunisianPhoneNumber;

/**
 * Stores delivery outcomes in PostgreSQL (production) or SQLite (local, zero setup).
 * The tables are created by Database::migrate().
 * Only keyed hashes of phone numbers are written, never the numbers themselves.
 */
final class PdoRefusalNetwork implements RefusalNetwork
{
    public function __construct(
        private readonly \PDO $pdo,
        private readonly PhoneHasher $hasher,
    ) {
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
