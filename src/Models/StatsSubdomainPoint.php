<?php

declare(strict_types=1);

namespace OnlyDNS\Models;

readonly class StatsSubdomainPoint
{
    public function __construct(
        public string $time,
        public string $subdomain,
        public int $queries,
    ) {
    }

    /**
     * @return array{time: string, subdomain: string, queries: int}
     */
    public function toArray(): array
    {
        return [
            'time' => $this->time,
            'subdomain' => $this->subdomain,
            'queries' => $this->queries,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            time: (string) ($data['time'] ?? ''),
            subdomain: (string) ($data['subdomain'] ?? ''),
            queries: (int) ($data['queries'] ?? 0),
        );
    }
}
