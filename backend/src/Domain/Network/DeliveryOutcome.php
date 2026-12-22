<?php

declare(strict_types=1);

namespace Confirmi\Domain\Network;

enum DeliveryOutcome: string
{
    case Delivered = 'delivered';
    case Refused = 'refused';
}
