<?php

declare(strict_types=1);

namespace Confirmi\Domain\Order;

/**
 * A product the shop sells. Aliases are the other names customers use for it
 * ("robe", "rouba", "فستان").
 */
final readonly class CatalogProduct
{
    /**
     * @param list<string> $aliases
     */
    public function __construct(
        public string $name,
        public float $price,
        public array $aliases = [],
    ) {
    }

    /** @return list<string> */
    public function allNames(): array
    {
        return array_values(array_unique([$this->name, ...$this->aliases]));
    }
}
