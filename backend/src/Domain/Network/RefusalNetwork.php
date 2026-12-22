<?php

declare(strict_types=1);

namespace Confirmi\Domain\Network;

use Confirmi\Domain\Phone\TunisianPhoneNumber;

/**
 * The shared record of parcels delivered and refused, across all shops.
 * Each new shop makes the risk score better for every other shop:
 * this network is what a competitor cannot copy.
 *
 * Implementations must never store a phone number in clear text.
 */
interface RefusalNetwork
{
    public function historyOf(TunisianPhoneNumber $phone): CustomerHistory;

    public function record(TunisianPhoneNumber $phone, DeliveryOutcome $outcome, string $shopId): void;
}
