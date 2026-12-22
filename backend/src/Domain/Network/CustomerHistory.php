<?php

declare(strict_types=1);

namespace Confirmi\Domain\Network;

/**
 * What the shared network knows about one phone number, across every shop.
 */
final readonly class CustomerHistory
{
    public function __construct(
        public int $delivered = 0,
        public int $refused = 0,
        public int $shopsSeen = 0,
    ) {
    }

    public static function unknown(): self
    {
        return new self();
    }

    public function isNew(): bool
    {
        return 0 === $this->delivered + $this->refused;
    }

    public function refusalRate(): ?float
    {
        $total = $this->delivered + $this->refused;

        return 0 === $total ? null : $this->refused / $total;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'delivered' => $this->delivered,
            'refused' => $this->refused,
            'shopsSeen' => $this->shopsSeen,
            'refusalRate' => $this->refusalRate(),
        ];
    }
}
