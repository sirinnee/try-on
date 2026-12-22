<?php

declare(strict_types=1);

namespace Confirmi\Domain\Risk;

/**
 * One explainable piece of the score: the seller always sees why an order is risky.
 */
final readonly class RiskReason
{
    public function __construct(
        public string $code,
        public int $points,
        public string $label,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['code' => $this->code, 'points' => $this->points, 'label' => $this->label];
    }
}
