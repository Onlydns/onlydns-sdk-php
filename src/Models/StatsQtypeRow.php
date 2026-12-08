<?php

declare(strict_types=1);

namespace OnlyDNS\Models;

readonly class StatsQtypeRow
{
    public function __construct(
        public int $qtype,
        public int $queries,
    ) {
    }

    /**
     * @return array{qtype: int, queries: int}
     */
    public function toArray(): array
    {
        return [
            'qtype' => $this->qtype,
            'queries' => $this->queries,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            qtype: (int) ($data['qtype'] ?? 0),
            queries: (int) ($data['queries'] ?? 0),
        );
    }
}
