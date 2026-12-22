<?php

declare(strict_types=1);

namespace Confirmi\Application;

final class OrderNotFound extends \RuntimeException
{
    public function __construct(string $orderId)
    {
        parent::__construct(sprintf('Order "%s" was not found for this shop.', $orderId));
    }
}
