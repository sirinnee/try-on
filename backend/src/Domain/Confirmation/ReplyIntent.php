<?php

declare(strict_types=1);

namespace Confirmi\Domain\Confirmation;

enum ReplyIntent: string
{
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case ChangeRequested = 'change_requested';
    case Unclear = 'unclear';
}
