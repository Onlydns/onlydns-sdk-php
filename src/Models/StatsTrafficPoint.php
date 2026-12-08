<?php

declare(strict_types=1);

namespace OnlyDNS\Models;

readonly class StatsTrafficPoint
{
    public function __construct(
        public string $time,
        public int $queries,
        public int $noerror,
        public int $nxdomain,
        public int $otherRcode,
        public int $responseBytes,
    ) {
    }

    /**
     * @return array{time: string, queries: int, noerror: int, nxdomain: int, otherRcode: int, responseBytes: int}
     */
    public function toArray(): array
    {
        return [
            'time' => $this->time,
            'queries' => $this->queries,
            'noerror' => $this->noerror,
            'nxdomain' => $this->nxdomain,
            'otherRcode' => $this->otherRcode,
            'responseBytes' => $this->responseBytes,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            time: (string) ($data['time'] ?? ''),
            queries: (int) ($data['queries'] ?? 0),
            noerror: (int) ($data['noerror'] ?? 0),
            nxdomain: (int) ($data['nxdomain'] ?? 0),
            otherRcode: (int) ($data['otherRcode'] ?? $data['other_rcode'] ?? 0),
            responseBytes: (int) ($data['responseBytes'] ?? $data['response_bytes'] ?? 0),
        );
    }
}
