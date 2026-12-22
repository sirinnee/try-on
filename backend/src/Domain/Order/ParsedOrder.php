<?php

declare(strict_types=1);

namespace Confirmi\Domain\Order;

use Confirmi\Domain\Geo\Governorate;
use Confirmi\Domain\Phone\TunisianPhoneNumber;

/**
 * What we understood from a customer's message. Every field may be missing:
 * the seller sees what is missing before anything is shipped.
 */
final readonly class ParsedOrder
{
    /**
     * @param list<OrderItem> $items
     */
    public function __construct(
        public ?string $customerName,
        public ?TunisianPhoneNumber $phone,
        public ?Governorate $governorate,
        public ?string $address,
        public array $items,
        public ?string $notes = null,
    ) {
    }

    /** @return list<string> */
    public function missingFields(): array
    {
        $missing = [];
        if (null === $this->customerName) {
            $missing[] = 'customerName';
        }
        if (null === $this->phone) {
            $missing[] = 'phone';
        }
        if (null === $this->governorate) {
            $missing[] = 'governorate';
        }
        if (null === $this->address) {
            $missing[] = 'address';
        }
        if ([] === $this->items) {
            $missing[] = 'items';
        }

        return $missing;
    }

    public function itemsTotal(): ?float
    {
        $total = 0.0;
        foreach ($this->items as $item) {
            $line = $item->total();
            if (null === $line) {
                return null;
            }
            $total += $line;
        }

        return [] === $this->items ? null : round($total, 3);
    }

    public function totalQuantity(): int
    {
        return array_sum(array_map(static fn (OrderItem $i): int => $i->quantity, $this->items));
    }

    /**
     * Keeps this order's fields and fills the gaps from another reading of the same message.
     */
    public function completedWith(self $other): self
    {
        return new self(
            $this->customerName ?? $other->customerName,
            $this->phone ?? $other->phone,
            $this->governorate ?? $other->governorate,
            $this->address ?? $other->address,
            [] !== $this->items ? $this->items : $other->items,
            $this->notes ?? $other->notes,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'customerName' => $this->customerName,
            'phone' => $this->phone?->display(),
            'phoneIsMobile' => $this->phone?->isMobile(),
            'governorate' => $this->governorate?->value,
            'address' => $this->address,
            'items' => array_map(static fn (OrderItem $i): array => $i->toArray(), $this->items),
            'itemsTotal' => $this->itemsTotal(),
            'notes' => $this->notes,
            'missingFields' => $this->missingFields(),
        ];
    }
}
