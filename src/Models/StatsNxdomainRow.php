<?php

declare(strict_types=1);

namespace OnlyDNS\Models;

readonly class StatsNxdomainRow
{
    public function __construct(
        public string $name,
        public int $queries,
    ) {
    }

    /**
     * @return array{name: string, queries: int}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'queries' => $this->queries,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: (string) ($data['name'] ?? ''),
            queries: (int) ($data['queries'] ?? 0),
        );
    }
}
