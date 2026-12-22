<?php

declare(strict_types=1);

namespace Akked\Domain\Network;

enum DeliveryOutcome: string
{
    case Delivered = 'delivered';
    case Refused = 'refused';
}
