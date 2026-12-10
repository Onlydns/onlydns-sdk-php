<?php

declare(strict_types=1);

namespace OnlyDNS\Models;

/**
 * A record set present in both lists whose TTL or values differ.
 */
readonly class RecordSetChange
{
    public function __construct(
        public DNSRecord $before,
        public DNSRecord $after,
    ) {
    }

    /**
     * @return array{before: array<string, mixed>, after: array<string, mixed>}
     */
    public function toArray(): array
    {
        return ['before' => $this->before->toArray(), 'after' => $this->after->toArray()];
    }
}
