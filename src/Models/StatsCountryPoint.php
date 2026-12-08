<?php

declare(strict_types=1);

namespace OnlyDNS\Models;

readonly class StatsCountryPoint
{
    public function __construct(
        public string $time,
        public string $country,
        public int $queries,
    ) {
    }

    /**
     * @return array{time: string, country: string, queries: int}
     */
    public function toArray(): array
    {
        return [
            'time' => $this->time,
            'country' => $this->country,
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
            country: (string) ($data['country'] ?? ''),
            queries: (int) ($data['queries'] ?? 0),
        );
    }
}
