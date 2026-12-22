<?php

declare(strict_types=1);

namespace Akked\Tests\Application;

use Akked\Application\AnalyzeOrderMessage;
use Akked\Application\OrderNotFound;
use Akked\Application\ShopOrders;
use Akked\Domain\Confirmation\ConfirmationMessageBuilder;
use Akked\Domain\Confirmation\MessageLanguage;
use Akked\Domain\Confirmation\ReplyClassifier;
use Akked\Domain\Network\DeliveryOutcome;
use Akked\Domain\Network\PhoneHasher;
use Akked\Domain\Order\CatalogProduct;
use Akked\Domain\Order\OrderStatus;
use Akked\Domain\Order\RuleBasedOrderParser;
use Akked\Domain\Phone\TunisianPhoneNumber;
use Akked\Domain\Risk\RiskScorer;
use Akked\Infrastructure\Persistence\Database;
use Akked\Infrastructure\Persistence\PdoOrderRepository;
use Akked\Infrastructure\Persistence\PdoRefusalNetwork;
use PHPUnit\Framework\TestCase;

final class ShopOrdersTest extends TestCase
{
    private ShopOrders $orders;
    private PdoRefusalNetwork $network;

    protected function setUp(): void
    {
        $pdo = Database::connect('sqlite::memory:');
        $this->network = new PdoRefusalNetwork($pdo, new PhoneHasher('test-secret-at-least-16'));
        $this->orders = new ShopOrders(
            new AnalyzeOrderMessage(new RuleBasedOrderParser(), $this->network, new RiskScorer(), new ConfirmationMessageBuilder()),
            new PdoOrderRepository($pdo),
            new ReplyClassifier(),
            $this->network,
        );
    }

    public function testAnOrderGoesFromMessageToDelivery(): void
    {
        $order = $this->receive('amira-style');
        self::assertSame(OrderStatus::Pending, $order->status());

        $order = $this->orders->reply('amira-style', $order->id, 'ey behi');
        self::assertSame(OrderStatus::Confirmed, $order->status());
        self::assertSame('ey behi', $order->lastReply());

        $order = $this->orders->delivery('amira-style', $order->id, DeliveryOutcome::Delivered);
        self::assertSame(OrderStatus::Delivered, $order->status());

        $phone = TunisianPhoneNumber::tryFrom('98123456');
        self::assertNotNull($phone);
        self::assertSame(1, $this->network->historyOf($phone)->delivered);

        $listed = $this->orders->list('amira-style');
        self::assertCount(1, $listed);
        self::assertSame('delivered', $listed[0]->toArray()['status']);
        self::assertSame('Amira', $listed[0]->toArray()['order']['customerName']);
    }

    public function testAnUnclearReplyKeepsTheOrderPending(): void
    {
        $order = $this->orders->reply('amira-style', $this->receive('amira-style')->id, 'wa9tech tousel?');

        self::assertSame(OrderStatus::Pending, $order->status());
    }

    public function testACancelledOrderCannotBeDelivered(): void
    {
        $order = $this->orders->reply('amira-style', $this->receive('amira-style')->id, 'ma nhebch');
        self::assertSame(OrderStatus::Cancelled, $order->status());

        $this->expectException(\DomainException::class);
        $this->orders->delivery('amira-style', $order->id, DeliveryOutcome::Refused);
    }

    public function testAShopCannotSeeAnotherShopsOrders(): void
    {
        $order = $this->receive('amira-style');

        self::assertSame([], $this->orders->list('other-shop'));
        $this->expectException(OrderNotFound::class);
        $this->orders->reply('other-shop', $order->id, 'ey');
    }

    private function receive(string $shopId): \Akked\Domain\Order\OrderRecord
    {
        return $this->orders->receive(
            $shopId,
            "nheb robe, esmi Amira\nadresse: route de Gremda km 4, Sfax\n98 123 456",
            'Amira Style',
            7.0,
            [new CatalogProduct('Robe longue', 79.0, ['robe'])],
            MessageLanguage::DarijaLatin,
        );
    }
}
