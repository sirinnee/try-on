<?php

declare(strict_types=1);

namespace Akked\Domain\Order;

interface OrderParser
{
    /**
     * @param list<CatalogProduct> $catalog
     */
    public function parse(string $message, array $catalog = []): ParsedOrder;

    /** A short name shown to the seller, such as "rules" or "llm+rules". */
    public function name(): string;
}
