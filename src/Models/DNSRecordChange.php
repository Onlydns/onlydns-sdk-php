<?php

declare(strict_types=1);

namespace OnlyDNS\Models;

/**
 * One change to the record set with this name and type, for OnlyDNSClient::patchRecords().
 */
readonly class DNSRecordChange
{
    /**
     * @param RecordAction $action
     * @param string $name Relative ("www", "@" for the domain itself) or full ("www.example.com.")
     * @param RecordType|string $type
     * @param int|null $ttl Required for create, optional for modify (null keeps the TTL), not allowed for delete
     * @param array<string>|null $records All values of the record set. Required for create, optional for
     *                                    modify (null keeps the values), not allowed for delete
     */
    public function __construct(
        public RecordAction $action,
        public string $name,
        public RecordType|string $type,
        public ?int $ttl = null,
        public ?array $records = null
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'action' => $this->action->value,
            'name' => $this->name,
            'type' => $this->type instanceof RecordType ? $this->type->value : $this->type,
        ];
        if ($this->ttl !== null) {
            $data['ttl'] = $this->ttl;
        }
        if ($this->records !== null) {
            $data['records'] = array_values($this->records);
        }
        return $data;
    }
}
