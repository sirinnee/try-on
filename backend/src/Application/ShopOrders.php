<?php

declare(strict_types=1);

namespace Confirmi\Application;

use Confirmi\Domain\Confirmation\MessageLanguage;
use Confirmi\Domain\Confirmation\ReplyClassifier;
use Confirmi\Domain\Network\DeliveryOutcome;
use Confirmi\Domain\Network\RefusalNetwork;
use Confirmi\Domain\Order\CatalogProduct;
use Confirmi\Domain\Order\OrderRecord;
use Confirmi\Domain\Order\OrderRepository;
use Confirmi\Domain\Phone\TunisianPhoneNumber;

/**
 * A shop's day: orders come in, customers answer, parcels are delivered or refused.
 */
final readonly class ShopOrders
{
    public function __construct(
        private AnalyzeOrderMessage $analyze,
        private OrderRepository $orders,
        private ReplyClassifier $replies,
        private RefusalNetwork $network,
    ) {
    }

    /**
     * @param list<CatalogProduct> $catalog
     */
    public function receive(string $shopId, string $message, string $shopName, float $deliveryFee, array $catalog, MessageLanguage $language): OrderRecord
    {
        $analysis = ($this->analyze)($message, $shopName, $deliveryFee, $catalog, $language);
        $phone = is_string($analysis['order']['phone'] ?? null) ? TunisianPhoneNumber::tryFrom($analysis['order']['phone']) : null;

        $order = new OrderRecord(OrderRecord::newId(), $shopId, $message, $analysis, $phone, $this->now());
        $this->orders->save($order);

        return $order;
    }

    /** @return list<OrderRecord> */
    public function list(string $shopId): array
    {
        return $this->orders->listForShop($shopId);
    }

    /**
     * @throws OrderNotFound
     */
    public function reply(string $shopId, string $orderId, string $reply): OrderRecord
    {
        $order = $this->find($shopId, $orderId);
        $order->receiveReply($reply, $this->replies->classify($reply), $this->now());
        $this->orders->save($order);

        return $order;
    }

    /**
     * Marks the parcel delivered or refused, and shares the outcome with the network.
     *
     * @throws OrderNotFound
     * @throws \DomainException when the order is already closed
     */
    public function delivery(string $shopId, string $orderId, DeliveryOutcome $outcome): OrderRecord
    {
        $order = $this->find($shopId, $orderId);
        $order->markDelivery($outcome, $this->now());
        $this->orders->save($order);

        if (null !== $order->phone) {
            $this->network->record($order->phone, $outcome, $shopId);
        }

        return $order;
    }

    private function find(string $shopId, string $orderId): OrderRecord
    {
        return $this->orders->find($shopId, $orderId) ?? throw new OrderNotFound($orderId);
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable();
    }
}
