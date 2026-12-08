<?php

declare(strict_types=1);

namespace OnlyDNS\Models;

readonly class StatsRcodeRow
{
    public function __construct(
        public int $rcode,
        public int $queries,
    ) {
    }

    /**
     * @return array{rcode: int, queries: int}
     */
    public function toArray(): array
    {
        return [
            'rcode' => $this->rcode,
            'queries' => $this->queries,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            rcode: (int) ($data['rcode'] ?? 0),
            queries: (int) ($data['queries'] ?? 0),
        );
    }
}
