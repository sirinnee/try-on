<?php

declare(strict_types=1);

namespace Akked\Infrastructure\Persistence;

use Akked\Domain\Network\CustomerHistory;
use Akked\Domain\Network\DeliveryOutcome;
use Akked\Domain\Network\RefusalNetwork;
use Akked\Domain\Phone\TunisianPhoneNumber;

/** For tests. */
final class InMemoryRefusalNetwork implements RefusalNetwork
{
    /** @var array<string, list<array{outcome: DeliveryOutcome, shop: string}>> */
    private array $records = [];

    public function historyOf(TunisianPhoneNumber $phone): CustomerHistory
    {
        $records = $this->records[$phone->digits] ?? [];
        $delivered = count(array_filter($records, static fn (array $r): bool => DeliveryOutcome::Delivered === $r['outcome']));
        $shops = count(array_unique(array_column($records, 'shop')));

        return new CustomerHistory($delivered, count($records) - $delivered, $shops);
    }

    public function record(TunisianPhoneNumber $phone, DeliveryOutcome $outcome, string $shopId): void
    {
        $this->records[$phone->digits][] = ['outcome' => $outcome, 'shop' => $shopId];
    }
}
