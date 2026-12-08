<?php

declare(strict_types=1);

namespace OnlyDNS\Models;

readonly class StatsSpikeRow
{
    public function __construct(
        public string $zone,
        public int $recentQueries,
        public int $baselineQueries,
        public float $ratio,
    ) {
    }

    /**
     * @return array{zone: string, recentQueries: int, baselineQueries: int, ratio: float}
     */
    public function toArray(): array
    {
        return [
            'zone' => $this->zone,
            'recentQueries' => $this->recentQueries,
            'baselineQueries' => $this->baselineQueries,
            'ratio' => $this->ratio,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            zone: (string) ($data['zone'] ?? ''),
            recentQueries: (int) ($data['recentQueries'] ?? $data['recent_queries'] ?? 0),
            baselineQueries: (int) ($data['baselineQueries'] ?? $data['baseline_queries'] ?? 0),
            ratio: (float) ($data['ratio'] ?? 0.0),
        );
    }
}
