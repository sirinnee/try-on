<?php

declare(strict_types=1);

namespace Confirmi\Application;

use Confirmi\Domain\Network\DeliveryOutcome;
use Confirmi\Domain\Network\RefusalNetwork;
use Confirmi\Domain\Phone\TunisianPhoneNumber;

/**
 * After delivery, the seller marks the parcel as delivered or refused.
 * That one click is what feeds the shared network.
 */
final readonly class RecordDeliveryOutcome
{
    public function __construct(private RefusalNetwork $network)
    {
    }

    public function __invoke(string $phone, string $outcome, string $shopId): void
    {
        $number = TunisianPhoneNumber::tryFrom($phone) ?? throw new \InvalidArgumentException('Invalid Tunisian phone number.');
        $result = DeliveryOutcome::tryFrom($outcome) ?? throw new \InvalidArgumentException('Outcome must be "delivered" or "refused".');

        $this->network->record($number, $result, $shopId);
    }
}
