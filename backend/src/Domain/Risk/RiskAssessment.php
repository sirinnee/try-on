<?php

declare(strict_types=1);

namespace Confirmi\Domain\Risk;

final readonly class RiskAssessment
{
    /**
     * @param list<RiskReason> $reasons
     */
    public function __construct(
        public int $score,
        public array $reasons,
    ) {
    }

    public function level(): string
    {
        return match (true) {
            $this->score >= 60 => 'high',
            $this->score >= 30 => 'medium',
            default => 'low',
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'score' => $this->score,
            'level' => $this->level(),
            'reasons' => array_map(static fn (RiskReason $r): array => $r->toArray(), $this->reasons),
        ];
    }
}
