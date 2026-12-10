<?php

declare(strict_types=1);

namespace OnlyDNS\Models;

/**
 * A saved version of a zone, taken each time the zone's SOA serial changes.
 */
readonly class DNSHistoryPoint
{
    /**
     * @param string $historyId Version id (UUID).
     * @param int $serial SOA serial of the zone at that version.
     * @param string $createdAt When the version was saved (ISO 8601, UTC).
     */
    public function __construct(
        public string $historyId,
        public int $serial,
        public string $createdAt,
    ) {
    }

    /**
     * @return array{historyId: string, serial: int, createdAt: string}
     */
    public function toArray(): array
    {
        return [
            'historyId' => $this->historyId,
            'serial' => $this->serial,
            'createdAt' => $this->createdAt,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            historyId: (string) ($data['historyId'] ?? ''),
            serial: (int) ($data['serial'] ?? 0),
            createdAt: (string) ($data['createdAt'] ?? ''),
        );
    }
}
