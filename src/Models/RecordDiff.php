<?php

declare(strict_types=1);

namespace OnlyDNS\Models;

/**
 * Differences between two lists of record sets, as returned by
 * OnlyDNSClient::diffRecords().
 */
readonly class RecordDiff
{
    /**
     * @param array<DNSRecord> $added Record sets only in the second list.
     * @param array<DNSRecord> $removed Record sets only in the first list.
     * @param array<RecordSetChange> $changed Record sets in both lists whose TTL or values differ.
     */
    public function __construct(
        public array $added = [],
        public array $removed = [],
        public array $changed = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->added === [] && $this->removed === [] && $this->changed === [];
    }

    /**
     * @return array{added: array<array<string, mixed>>, removed: array<array<string, mixed>>, changed: array<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'added' => array_map(fn(DNSRecord $r) => $r->toArray(), $this->added),
            'removed' => array_map(fn(DNSRecord $r) => $r->toArray(), $this->removed),
            'changed' => array_map(fn(RecordSetChange $c) => $c->toArray(), $this->changed),
        ];
    }
}
