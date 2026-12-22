<?php

declare(strict_types=1);

namespace Confirmi\Domain\Order;

use Confirmi\Domain\Confirmation\ReplyIntent;
use Confirmi\Domain\Network\DeliveryOutcome;
use Confirmi\Domain\Phone\TunisianPhoneNumber;

/**
 * One order a shop received, with the analysis made when it came in and its status since.
 */
final class OrderRecord
{
    /**
     * @param array<string, mixed> $analysis the result of AnalyzeOrderMessage
     */
    public function __construct(
        public readonly string $id,
        public readonly string $shopId,
        public readonly string $message,
        public readonly array $analysis,
        public readonly ?TunisianPhoneNumber $phone,
        public readonly \DateTimeImmutable $createdAt,
        private OrderStatus $status = OrderStatus::Pending,
        private ?string $lastReply = null,
        private ?\DateTimeImmutable $updatedAt = null,
    ) {
    }

    public static function newId(): string
    {
        return bin2hex(random_bytes(8));
    }

    public function status(): OrderStatus
    {
        return $this->status;
    }

    public function lastReply(): ?string
    {
        return $this->lastReply;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt ?? $this->createdAt;
    }

    public function receiveReply(string $reply, ReplyIntent $intent, \DateTimeImmutable $now): void
    {
        $this->lastReply = $reply;
        $this->status = $this->status->afterReply($intent);
        $this->updatedAt = $now;
    }

    public function markDelivery(DeliveryOutcome $outcome, \DateTimeImmutable $now): void
    {
        $this->status = $this->status->afterDelivery($outcome);
        $this->updatedAt = $now;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'lastReply' => $this->lastReply,
            'createdAt' => $this->createdAt->format(\DATE_ATOM),
            'updatedAt' => $this->updatedAt()->format(\DATE_ATOM),
            'message' => $this->message,
            ...$this->analysis,
        ];
    }
}
