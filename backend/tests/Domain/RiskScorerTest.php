<?php

declare(strict_types=1);

namespace Confirmi\Tests\Domain;

use Confirmi\Domain\Geo\Governorate;
use Confirmi\Domain\Network\CustomerHistory;
use Confirmi\Domain\Order\OrderItem;
use Confirmi\Domain\Order\ParsedOrder;
use Confirmi\Domain\Phone\TunisianPhoneNumber;
use Confirmi\Domain\Risk\RiskScorer;
use PHPUnit\Framework\TestCase;

final class RiskScorerTest extends TestCase
{
    public function testACompleteOrderFromAKnownGoodCustomerIsLowRisk(): void
    {
        $risk = (new RiskScorer())->assess($this->completeOrder(), new CustomerHistory(delivered: 3, refused: 0, shopsSeen: 2));

        self::assertSame(0, $risk->score);
        self::assertSame('low', $risk->level());
    }

    public function testRefusalsInTheNetworkRaiseTheRisk(): void
    {
        $risk = (new RiskScorer())->assess($this->completeOrder(), new CustomerHistory(delivered: 0, refused: 2, shopsSeen: 2));

        self::assertSame(40, $risk->score);
        self::assertSame('medium', $risk->level());
        self::assertContains('network_refusals', array_map(static fn ($r) => $r->code, $risk->reasons));
    }

    public function testAnOrderWithoutPhoneOrAddressFromASerialRefuserIsHighRisk(): void
    {
        $order = new ParsedOrder(null, null, null, null, [new OrderItem('Robe', 6)]);
        $risk = (new RiskScorer())->assess($order, CustomerHistory::unknown());

        self::assertSame(70, $risk->score);
        self::assertSame('high', $risk->level());
    }

    public function testTheScoreTopsOutAtOneHundred(): void
    {
        $risk = (new RiskScorer())->assess(
            new ParsedOrder(null, TunisianPhoneNumber::tryFrom('71234567'), null, null, [new OrderItem('Robe', 9)]),
            new CustomerHistory(delivered: 0, refused: 9, shopsSeen: 9),
        );

        self::assertSame(100, $risk->score);
    }

    private function completeOrder(): ParsedOrder
    {
        return new ParsedOrder(
            'Amira',
            TunisianPhoneNumber::tryFrom('98123456'),
            Governorate::Sfax,
            'route de Gremda km 4',
            [new OrderItem('Robe', 1, 'M', null, 79.0)],
        );
    }
}
