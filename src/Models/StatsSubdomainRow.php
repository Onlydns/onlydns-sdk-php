<?php

declare(strict_types=1);

namespace OnlyDNS\Models;

readonly class StatsSubdomainRow
{
    public function __construct(
        public string $subdomain,
        public int $queries,
        public int $nxdomain,
    ) {
    }

    /**
     * @return array{subdomain: string, queries: int, nxdomain: int}
     */
    public function toArray(): array
    {
        return [
            'subdomain' => $this->subdomain,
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
            subdomain: (string) ($data['subdomain'] ?? ''),
            queries: (int) ($data['queries'] ?? 0),
            nxdomain: (int) ($data['nxdomain'] ?? 0),
        );
    }
}
