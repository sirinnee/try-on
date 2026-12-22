<?php

declare(strict_types=1);

namespace Confirmi\Tests\Application;

use Confirmi\Application\AnalyzeOrderMessage;
use Confirmi\Application\OrderNotFound;
use Confirmi\Application\ShopOrders;
use Confirmi\Domain\Confirmation\ConfirmationMessageBuilder;
use Confirmi\Domain\Confirmation\MessageLanguage;
use Confirmi\Domain\Confirmation\ReplyClassifier;
use Confirmi\Domain\Network\DeliveryOutcome;
use Confirmi\Domain\Network\PhoneHasher;
use Confirmi\Domain\Order\CatalogProduct;
use Confirmi\Domain\Order\OrderStatus;
use Confirmi\Domain\Order\RuleBasedOrderParser;
use Confirmi\Domain\Phone\TunisianPhoneNumber;
use Confirmi\Domain\Risk\RiskScorer;
use Confirmi\Domain\Shop\Shop;
use Confirmi\Infrastructure\Persistence\Database;
use Confirmi\Infrastructure\Persistence\PdoOrderRepository;
use Confirmi\Infrastructure\Persistence\PdoRefusalNetwork;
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

    private function receive(string $shopId): \Confirmi\Domain\Order\OrderRecord
    {
        return $this->orders->receive(
            new Shop($shopId, $shopId.'@example.com', 'unused-hash', 'Amira Style', 7.0, [new CatalogProduct('Robe longue', 79.0, ['robe'])]),
            "nheb robe, esmi Amira\nadresse: route de Gremda km 4, Sfax\n98 123 456",
            MessageLanguage::DarijaLatin,
        );
    }
}
