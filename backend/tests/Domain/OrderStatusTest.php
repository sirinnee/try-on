<?php

declare(strict_types=1);

namespace Confirmi\Tests\Domain;

use Confirmi\Domain\Confirmation\ReplyIntent;
use Confirmi\Domain\Network\DeliveryOutcome;
use Confirmi\Domain\Order\OrderStatus;
use PHPUnit\Framework\TestCase;

final class OrderStatusTest extends TestCase
{
    public function testRepliesMoveAnOpenOrder(): void
    {
        self::assertSame(OrderStatus::Confirmed, OrderStatus::Pending->afterReply(ReplyIntent::Confirmed));
        self::assertSame(OrderStatus::ChangeRequested, OrderStatus::Pending->afterReply(ReplyIntent::ChangeRequested));
        self::assertSame(OrderStatus::Confirmed, OrderStatus::ChangeRequested->afterReply(ReplyIntent::Confirmed));
        self::assertSame(OrderStatus::Cancelled, OrderStatus::Confirmed->afterReply(ReplyIntent::Cancelled));
        self::assertSame(OrderStatus::Pending, OrderStatus::Pending->afterReply(ReplyIntent::Unclear));
    }

    public function testAClosedOrderIgnoresReplies(): void
    {
        self::assertSame(OrderStatus::Delivered, OrderStatus::Delivered->afterReply(ReplyIntent::Cancelled));
        self::assertSame(OrderStatus::Cancelled, OrderStatus::Cancelled->afterReply(ReplyIntent::Confirmed));
    }

    public function testAnOpenOrderCanBeDeliveredOrRefused(): void
    {
        self::assertSame(OrderStatus::Delivered, OrderStatus::Confirmed->afterDelivery(DeliveryOutcome::Delivered));
        self::assertSame(OrderStatus::Refused, OrderStatus::Pending->afterDelivery(DeliveryOutcome::Refused));
    }

    public function testADeliveredOrderCannotBeRefusedLater(): void
    {
        $this->expectException(\DomainException::class);
        OrderStatus::Delivered->afterDelivery(DeliveryOutcome::Refused);
    }
}
