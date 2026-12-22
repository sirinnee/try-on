<?php

declare(strict_types=1);

namespace Confirmi\Domain\Order;

use Confirmi\Domain\Confirmation\ReplyIntent;
use Confirmi\Domain\Network\DeliveryOutcome;

/**
 * Where an order stands, from the customer's first message to the door.
 *
 *   pending ──reply──▶ confirmed ──delivery──▶ delivered | refused
 *      │                  ▲
 *      ├──reply──▶ change_requested ──reply──┘
 *      └──reply──▶ cancelled
 */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case ChangeRequested = 'change_requested';
    case Cancelled = 'cancelled';
    case Delivered = 'delivered';
    case Refused = 'refused';

    public function isClosed(): bool
    {
        return in_array($this, [self::Cancelled, self::Delivered, self::Refused], true);
    }

    /** The status after the customer answers. An unclear answer changes nothing. */
    public function afterReply(ReplyIntent $intent): self
    {
        if ($this->isClosed() || self::Confirmed === $this && ReplyIntent::Confirmed === $intent) {
            return $this;
        }

        return match ($intent) {
            ReplyIntent::Confirmed => self::Confirmed,
            ReplyIntent::Cancelled => self::Cancelled,
            ReplyIntent::ChangeRequested => self::ChangeRequested,
            ReplyIntent::Unclear => $this,
        };
    }

    /**
     * The status once the parcel reached the door. A seller may ship without a
     * confirmation, so any open order can be delivered or refused.
     *
     * @throws \DomainException when the order was cancelled or already delivered
     */
    public function afterDelivery(DeliveryOutcome $outcome): self
    {
        if ($this->isClosed()) {
            throw new \DomainException(sprintf('An order that is "%s" cannot be marked as %s.', $this->value, $outcome->value));
        }

        return DeliveryOutcome::Delivered === $outcome ? self::Delivered : self::Refused;
    }
}
