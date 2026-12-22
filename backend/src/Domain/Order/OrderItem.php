<?php

declare(strict_types=1);

namespace Confirmi\Domain\Order;

final readonly class OrderItem
{
    public function __construct(
        public string $name,
        public int $quantity = 1,
        public ?string $size = null,
        public ?string $color = null,
        public ?float $unitPrice = null,
    ) {
    }

    public function total(): ?float
    {
        return null === $this->unitPrice ? null : round($this->unitPrice * $this->quantity, 3);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'quantity' => $this->quantity,
            'size' => $this->size,
            'color' => $this->color,
            'unitPrice' => $this->unitPrice,
            'total' => $this->total(),
        ];
    }
}
