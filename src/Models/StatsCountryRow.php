<?php

declare(strict_types=1);

namespace OnlyDNS\Models;

readonly class StatsCountryRow
{
    public function __construct(
        public string $country,
        public int $queries,
        public int $nxdomain,
    ) {
    }

    /**
     * @return array{country: string, queries: int, nxdomain: int}
     */
    public function toArray(): array
    {
        return [
            'country' => $this->country,
            'queries' => $this->queries,
            'nxdomain' => $this->nxdomain,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            country: (string) ($data['country'] ?? ''),
            queries: (int) ($data['queries'] ?? 0),
            nxdomain: (int) ($data['nxdomain'] ?? 0),
        );
    }
}
