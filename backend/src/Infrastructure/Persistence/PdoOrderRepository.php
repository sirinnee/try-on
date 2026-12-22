<?php

declare(strict_types=1);

namespace Confirmi\Infrastructure\Persistence;

use Confirmi\Domain\Order\OrderRecord;
use Confirmi\Domain\Order\OrderRepository;
use Confirmi\Domain\Order\OrderStatus;
use Confirmi\Domain\Phone\TunisianPhoneNumber;

/**
 * A shop's own orders. Unlike the shared network, the phone number is kept here
 * in clear: it is the shop's own customer, and the shop needs it to confirm and deliver.
 */
final readonly class PdoOrderRepository implements OrderRepository
{
    public function __construct(private \PDO $pdo)
    {
    }

    public function save(OrderRecord $order): void
    {
        $exists = $this->pdo->prepare('SELECT 1 FROM orders WHERE id = :id');
        $exists->execute(['id' => $order->id]);

        $values = [
            'id' => $order->id,
            'shop' => $order->shopId,
            'status' => $order->status()->value,
            'reply' => $order->lastReply(),
            'updated' => $order->updatedAt()->format(\DATE_ATOM),
        ];

        if (false !== $exists->fetchColumn()) {
            $this->pdo->prepare('UPDATE orders SET status = :status, last_reply = :reply, updated_at = :updated WHERE id = :id AND shop_id = :shop')
                ->execute($values);

            return;
        }

        $this->pdo->prepare(
            'INSERT INTO orders (id, shop_id, message, analysis, phone, status, last_reply, created_at, updated_at)
             VALUES (:id, :shop, :message, :analysis, :phone, :status, :reply, :created, :updated)'
        )->execute($values + [
            'message' => $order->message,
            'analysis' => json_encode($order->analysis, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
            'phone' => $order->phone?->digits,
            'created' => $order->createdAt->format(\DATE_ATOM),
        ]);
    }

    public function find(string $shopId, string $id): ?OrderRecord
    {
        $statement = $this->pdo->prepare('SELECT * FROM orders WHERE id = :id AND shop_id = :shop');
        $statement->execute(['id' => $id, 'shop' => $shopId]);
        /** @var array<string, string|null>|false $row */
        $row = $statement->fetch(\PDO::FETCH_ASSOC);

        return false === $row ? null : $this->hydrate($row);
    }

    public function listForShop(string $shopId, int $limit = 100): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM orders WHERE shop_id = :shop ORDER BY created_at DESC LIMIT '.max(1, min(500, $limit)));
        $statement->execute(['shop' => $shopId]);

        /** @var list<array<string, string|null>> $rows */
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);

        return array_map(fn (array $row): OrderRecord => $this->hydrate($row), $rows);
    }

    /** @param array<string, string|null> $row */
    private function hydrate(array $row): OrderRecord
    {
        /** @var array<string, mixed> $analysis */
        $analysis = json_decode((string) $row['analysis'], true, 32, \JSON_THROW_ON_ERROR);

        return new OrderRecord(
            id: (string) $row['id'],
            shopId: (string) $row['shop_id'],
            message: (string) $row['message'],
            analysis: $analysis,
            phone: null === $row['phone'] ? null : TunisianPhoneNumber::tryFrom($row['phone']),
            createdAt: new \DateTimeImmutable((string) $row['created_at']),
            status: OrderStatus::from((string) $row['status']),
            lastReply: $row['last_reply'],
            updatedAt: new \DateTimeImmutable((string) $row['updated_at']),
        );
    }
}
