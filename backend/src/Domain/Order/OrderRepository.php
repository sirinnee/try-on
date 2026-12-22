<?php

declare(strict_types=1);

namespace Confirmi\Domain\Order;

interface OrderRepository
{
    public function save(OrderRecord $order): void;

    public function find(string $shopId, string $id): ?OrderRecord;

    /** @return list<OrderRecord> newest first */
    public function listForShop(string $shopId, int $limit = 100): array;
}
