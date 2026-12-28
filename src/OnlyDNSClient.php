<?php

declare(strict_types=1);

namespace OnlyDNS;

use OnlyDNS\Exceptions\ApiException;
use OnlyDNS\Exceptions\AuthenticationException;
use OnlyDNS\Exceptions\NotFoundException;
use OnlyDNS\Exceptions\OnlyDNSException;
use OnlyDNS\Exceptions\ValidationException;
use OnlyDNS\Models\DNSHistoryPoint;
use OnlyDNS\Models\DNSRecord;
use OnlyDNS\Models\DNSRecordChange;
use OnlyDNS\Models\DNSSECStatus;
use OnlyDNS\Models\DomainTsigPermissions;
use OnlyDNS\Models\RecordAction;
use OnlyDNS\Models\RecordDiff;
use OnlyDNS\Models\RecordSetChange;
use OnlyDNS\Models\RecordType;
use OnlyDNS\Models\StatsCountryPoint;
use OnlyDNS\Models\StatsCountryRow;
use OnlyDNS\Models\StatsNxdomainRow;
use OnlyDNS\Models\StatsQtypeRow;
use OnlyDNS\Models\StatsRcodeRow;
use OnlyDNS\Models\StatsSpikeRow;
use OnlyDNS\Models\StatsStep;
use OnlyDNS\Models\StatsSubdomainPoint;
use OnlyDNS\Models\StatsSubdomainRow;
use OnlyDNS\Models\StatsTrafficPoint;
use OnlyDNS\Models\TsigAlgorithm;
use OnlyDNS\Models\TsigKey;

class OnlyDNSClient
{
    public const VERSION = '1.3.0';
    public const DEFAULT_BASE_URL = 'https://api.onlydns.com/v1';

    private readonly string $apiToken;
    private readonly string $baseUrl;
    private readonly float $timeout;

    public function __construct(
        ?string $apiToken = null,
        ?string $baseUrl = null,
        float $timeout = 30.0
    ) {
        $token = $apiToken
            ?? (getenv('ONLYDNS_API_TOKEN') ?: null)
            ?? ($_ENV['ONLYDNS_API_TOKEN'] ?? null);

        if (!$token) {
            throw new AuthenticationException(
                'API token is required. Pass apiToken or set the ONLYDNS_API_TOKEN environment variable.'
            );
        }

        $this->apiToken = (string) $token;
        $this->baseUrl = rtrim($baseUrl ?? self::DEFAULT_BASE_URL, '/');
        $this->timeout = $timeout;
    }

    /**
     * @param string $method
     * @param string $path
     * @param array<string, mixed> $params
     * @param mixed $body
     * @return mixed
     * @throws OnlyDNSException
     */
    protected function request(
        string $method,
        string $path,
        array $params = [],
        mixed $body = null
    ): mixed {
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        if (!empty($params)) {
            $filtered = array_filter($params, fn($v) => $v !== null);
            if (!empty($filtered)) {
                $url .= '?' . http_build_query($filtered);
            }
        }

        $headers = [
            'Authorization: Bearer ' . $this->apiToken,
            'Accept: application/json',
            'User-Agent: OnlyDNS-PHP-SDK/' . self::VERSION,
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, (int) ceil($this->timeout));

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $payload = is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $responseBody = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($responseBody === false && $httpCode === 0) {
            throw new OnlyDNSException("cURL network error: $curlError");
        }

        if ($httpCode === 204 || $responseBody === '' || $responseBody === false) {
            return null;
        }

        $decoded = null;
        if (is_string($responseBody) && $responseBody !== '') {
            $decoded = json_decode($responseBody, true);
        }

        if ($httpCode >= 400) {
            $title = '';
            $details = [];
            if (is_array($decoded)) {
                $title = (string) ($decoded['title'] ?? '');
                if (isset($decoded['description'])) {
                    if (is_array($decoded['description'])) {
                        $details = array_map('strval', $decoded['description']);
                    } else {
                        $details = [(string) $decoded['description']];
                    }
                }
            }

            $message = $title !== '' ? $title : "HTTP $httpCode error";
            return match ($httpCode) {
                400 => throw new ValidationException($message, $httpCode, $details),
                401 => throw new AuthenticationException($message ?: 'Access token is missing or invalid', $httpCode, $details),
                404 => throw new NotFoundException($message ?: 'Resource not found', $httpCode, $details),
                default => throw new ApiException($message, $httpCode, $details),
            };
        }

        return $decoded;
    }

    // -------------------------------------------------------------------------
    // Domains & DNS Records API
    // -------------------------------------------------------------------------

    /**
     * Create a new DNS domain.
     *
     * @param string $domain
     * @return void
     */
    public function createDomain(string $domain): void
    {
        $this->request('POST', '/dns', [], ['domain' => $domain]);
    }

    /**
     * List all domain names in the account.
     *
     * @param int $offset
     * @param int $limit
     * @return array<string>
     */
    public function listDomains(int $offset = 0, int $limit = 200): array
    {
        $res = $this->request('GET', '/dns', [
            'offset' => $offset,
            'limit' => $limit,
        ]);

        return is_array($res) ? array_map('strval', $res) : [];
    }

    /**
     * Get all DNS records for a domain.
     *
     * @param string $domainName
     * @return array<DNSRecord>
     */
    public function getRecords(string $domainName): array
    {
        $encoded = rawurlencode($domainName);
        $res = $this->request('GET', "/dns/$encoded/records");

        if (!is_array($res)) {
            return [];
        }

        $records = [];
        foreach ($res as $item) {
            if (is_array($item)) {
                $records[] = DNSRecord::fromArray($item);
            }
        }
        return $records;
    }

    /**
     * Replace all DNS records on a domain (atomic bulk replace).
     *
     * @param string $domainName
     * @param array<DNSRecord|array<string, mixed>> $records
     * @return void
     */
    public function replaceRecords(string $domainName, array $records): void
    {
        $payload = array_map(function ($record) {
            if ($record instanceof DNSRecord) {
                return $record->toArray();
            }
            return (array) $record;
        }, $records);

        $encoded = rawurlencode($domainName);
        $this->request('PUT', "/dns/$encoded/records", [], $payload);
    }

    /**
     * Create, modify and delete individual record sets. All changes are applied, or
     * none; record sets that are not named are left alone. Requires the records:write scope.
     *
     * Throws NotFoundException when a record set to modify or delete does not exist, and
     * ApiException with status 409 when a record set to create already exists.
     *
     * @param string $domainName
     * @param array<DNSRecordChange|array<string, mixed>> $changes
     * @return void
     */
    public function patchRecords(string $domainName, array $changes): void
    {
        $payload = array_map(
            function ($change) use ($domainName) {
                $data = $change instanceof DNSRecordChange ? $change->toArray() : (array) $change;
                if (is_string($data['name'] ?? null)) {
                    $data['name'] = self::fullRecordName($data['name'], $domainName);
                }
                return $data;
            },
            array_values($changes)
        );

        $encoded = rawurlencode($domainName);
        $this->request('PATCH', "/dns/$encoded/records", [], $payload);
    }

    /**
     * Complete a relative name ("www", "@") to a full host name in the domain. Names that are empty,
     * or end with a dot but are outside the domain, are left for the API to refuse.
     */
    private static function fullRecordName(string $name, string $domainName): string
    {
        $domain = strtolower(rtrim(trim($domainName), '.'));
        $trimmed = strtolower(trim($name));
        $clean = rtrim($trimmed, '.');
        if ($trimmed === '@') {
            return "$domain.";
        }
        if ($clean === $domain || str_ends_with($clean, ".$domain")) {
            return "$clean.";
        }
        if ($trimmed === '' || str_ends_with($trimmed, '.')) {
            return $trimmed;
        }
        return "$clean.$domain.";
    }

    /**
     * @param array<DNSRecord> $records
     */
    private static function findRecordSet(array $records, string $domainName, string $name, string $type): ?DNSRecord
    {
        $fullName = self::fullRecordName($name, $domainName);
        foreach ($records as $record) {
            if (
                self::fullRecordName($record->name, $domainName) === $fullName &&
                strcasecmp($record->getTypeString(), $type) === 0
            ) {
                return $record;
            }
        }
        return null;
    }

    // -------------------------------------------------------------------------
    // Zone History
    // -------------------------------------------------------------------------

    /**
     * List the saved versions of a zone, newest first. A version is saved each
     * time the zone's SOA serial changes. How many versions and how many days
     * are available depends on the billing package.
     *
     * Throws ApiException with status 403 when the package includes no zone history.
     *
     * @param string $domainName
     * @param int|null $offset
     * @param int|null $limit Default 200, maximum 1000.
     * @return array<DNSHistoryPoint>
     */
    public function listHistory(string $domainName, ?int $offset = null, ?int $limit = null): array
    {
        $encoded = rawurlencode(strtolower(rtrim(trim($domainName), '.')));
        $res = $this->request('GET', "/dns/{$encoded}/history", ['offset' => $offset, 'limit' => $limit]);
        if (!is_array($res)) {
            return [];
        }

        return array_map(fn($item) => DNSHistoryPoint::fromArray(is_array($item) ? $item : []), $res);
    }

    /**
     * Get the records of a saved zone version, in the same form as getRecords(),
     * so the two can be compared with diffRecords().
     *
     * @param string $domainName
     * @param string $historyId
     * @return array<DNSRecord>
     */
    public function getHistoryRecords(string $domainName, string $historyId): array
    {
        $encoded = rawurlencode(strtolower(rtrim(trim($domainName), '.')));
        $id = rawurlencode($historyId);
        $res = $this->request('GET', "/dns/{$encoded}/history/{$id}/records");
        if (!is_array($res)) {
            return [];
        }

        $records = [];
        foreach ($res as $item) {
            if (is_array($item)) {
                $records[] = DNSRecord::fromArray($item);
            }
        }
        return $records;
    }

    /**
     * Replace the zone's current records with those of a saved version.
     * The restore is itself saved as a new version, so it can be undone.
     * Never blocked by the daily change limit. Requires the records:write scope.
     *
     * Throws ApiException with status 403 (outside the package limits, suspended
     * account or missing scope) or 409 (the version has no records).
     *
     * @param string $domainName
     * @param string $historyId
     * @return void
     */
    public function restoreHistory(string $domainName, string $historyId): void
    {
        $encoded = rawurlencode(strtolower(rtrim(trim($domainName), '.')));
        $id = rawurlencode($historyId);
        $this->request('POST', "/dns/{$encoded}/history/{$id}/restore");
    }

    /**
     * Compare two lists of record sets, for example the current records and a
     * history version, to show what a restore would change.
     *
     * Record sets are matched by name (case and trailing dot ignored) and type.
     * A set is changed when its TTL or its values differ (value order ignored).
     * Results are sorted by name and type.
     *
     * @param array<DNSRecord|array<string, mixed>> $before
     * @param array<DNSRecord|array<string, mixed>> $after
     * @return RecordDiff
     */
    public static function diffRecords(array $before, array $after): RecordDiff
    {
        $index = function (array $list): array {
            $sets = [];
            foreach ($list as $r) {
                $record = $r instanceof DNSRecord ? $r : DNSRecord::fromArray((array) $r);
                $sets[self::recordSetKey($record)] = $record;
            }
            return $sets;
        };
        $a = $index($before);
        $b = $index($after);

        $added = [];
        $changed = [];
        foreach ($b as $key => $record) {
            if (!isset($a[$key])) {
                $added[$key] = $record;
            } elseif (!self::sameRecordSet($a[$key], $record)) {
                $changed[$key] = new RecordSetChange($a[$key], $record);
            }
        }
        $removed = array_diff_key($a, $b);

        ksort($added, SORT_STRING);
        ksort($removed, SORT_STRING);
        ksort($changed, SORT_STRING);

        return new RecordDiff(array_values($added), array_values($removed), array_values($changed));
    }

    private static function recordSetKey(DNSRecord $record): string
    {
        return rtrim(strtolower(trim($record->name)), '.') . '. ' . strtoupper(trim($record->getTypeString()));
    }

    private static function sameRecordSet(DNSRecord $a, DNSRecord $b): bool
    {
        if ($a->ttl !== $b->ttl) {
            return false;
        }
        $va = array_map('strval', array_values($a->records));
        $vb = array_map('strval', array_values($b->records));
        sort($va, SORT_STRING);
        sort($vb, SORT_STRING);
        return $va === $vb;
    }

    // -------------------------------------------------------------------------
    // High-Level Atomic Record Helpers
    // -------------------------------------------------------------------------

    /**
     * Add or merge DNS record(s) on a domain.
     *
     * @param string $domainName
     * @param string $name Hostname (e.g. '@', 'www', 'api')
     * @param RecordType|string $type
     * @param string|array<string> $records Value or list of values
     * @param int $ttl
     * @return array<DNSRecord> Updated records list
     */
    public function addRecord(
        string $domainName,
        string $name,
        RecordType|string $type,
        string|array $records,
        int $ttl = 300
    ): array {
        $typeStr = strtoupper($type instanceof RecordType ? $type->value : (string) $type);
        $values = is_array($records) ? array_values($records) : [(string) $records];

        $currentRecords = $this->getRecords($domainName);
        $record = self::findRecordSet($currentRecords, $domainName, $name, $typeStr);

        if ($record === null) {
            $record = new DNSRecord(
                name: self::fullRecordName($name, $domainName),
                type: RecordType::tryFrom($typeStr) ?? $typeStr,
                ttl: $ttl,
                records: $values
            );
            $this->patchRecords($domainName, [
                new DNSRecordChange(RecordAction::CREATE, $record->name, $record->type, $record->ttl, $values),
            ]);
            $currentRecords[] = $record;
            return $currentRecords;
        }

        foreach ($values as $val) {
            if (!in_array($val, $record->records, true)) {
                $record->records[] = $val;
            }
        }
        $record->ttl = $ttl;
        $this->patchRecords($domainName, [
            new DNSRecordChange(RecordAction::MODIFY, $record->name, $record->type, $ttl, $record->records),
        ]);
        return $currentRecords;
    }

    /**
     * Remove matching DNS record(s) or a specific record value from a domain.
     *
     * @param string $domainName
     * @param string $name Hostname
     * @param RecordType|string|null $type Optional type filter
     * @param string|null $value Optional specific value to remove
     * @return array<DNSRecord> Updated records list
     */
    public function removeRecord(
        string $domainName,
        string $name,
        RecordType|string|null $type = null,
        ?string $value = null
    ): array {
        $typeStr = $type !== null
            ? strtoupper($type instanceof RecordType ? $type->value : (string) $type)
            : null;
        $fullName = self::fullRecordName($name, $domainName);

        $updated = [];
        $changes = [];
        foreach ($this->getRecords($domainName) as $record) {
            $nameMatches = self::fullRecordName($record->name, $domainName) === $fullName;
            $typeMatches = $typeStr === null || strcasecmp($record->getTypeString(), $typeStr) === 0;
            if (!$nameMatches || !$typeMatches || ($value !== null && !in_array($value, $record->records, true))) {
                $updated[] = $record;
                continue;
            }

            $remaining = $value === null
                ? []
                : array_values(array_filter($record->records, fn($v) => $v !== $value));
            if ($remaining === []) {
                $changes[] = new DNSRecordChange(RecordAction::DELETE, $record->name, $record->type);
                continue;
            }
            $record->records = $remaining;
            $changes[] = new DNSRecordChange(RecordAction::MODIFY, $record->name, $record->type, records: $remaining);
            $updated[] = $record;
        }

        if ($changes !== []) {
            $this->patchRecords($domainName, $changes);
        }
        return $updated;
    }

    /**
     * Overwrite values and TTL for a specific hostname + type combination.
     *
     * @param string $domainName
     * @param string $name
     * @param RecordType|string $type
     * @param string|array<string> $records
     * @param int|null $ttl
     * @return array<DNSRecord> Updated records list
     */
    public function updateRecord(
        string $domainName,
        string $name,
        RecordType|string $type,
        string|array $records,
        ?int $ttl = null
    ): array {
        $typeStr = strtoupper($type instanceof RecordType ? $type->value : (string) $type);
        $values = is_array($records) ? array_values($records) : [(string) $records];

        $currentRecords = $this->getRecords($domainName);
        $record = self::findRecordSet($currentRecords, $domainName, $name, $typeStr);

        if ($record === null) {
            $record = new DNSRecord(
                name: self::fullRecordName($name, $domainName),
                type: RecordType::tryFrom($typeStr) ?? $typeStr,
                ttl: $ttl ?? 300,
                records: $values
            );
            $this->patchRecords($domainName, [
                new DNSRecordChange(RecordAction::CREATE, $record->name, $record->type, $record->ttl, $values),
            ]);
            $currentRecords[] = $record;
            return $currentRecords;
        }

        $record->records = $values;
        $record->ttl = $ttl ?? $record->ttl;
        $this->patchRecords($domainName, [
            new DNSRecordChange(RecordAction::MODIFY, $record->name, $record->type, $ttl, $values),
        ]);
        return $currentRecords;
    }

    /**
     * Filter records on a domain without changing zone data.
     *
     * @param string $domainName
     * @param string|null $name
     * @param RecordType|string|null $type
     * @param string|null $value
     * @return array<DNSRecord>
     */
    public function findRecords(
        string $domainName,
        ?string $name = null,
        RecordType|string|null $type = null,
        ?string $value = null
    ): array {
        $typeStr = $type !== null
            ? strtoupper($type instanceof RecordType ? $type->value : (string) $type)
            : null;
        $nameLower = $name !== null ? strtolower(trim($name)) : null;
        $valLower = $value !== null ? strtolower(trim($value)) : null;

        $records = $this->getRecords($domainName);
        $filtered = [];

        foreach ($records as $record) {
            if ($nameLower !== null && !str_contains(strtolower($record->name), $nameLower)) {
                continue;
            }
            if ($typeStr !== null && strcasecmp($record->getTypeString(), $typeStr) !== 0) {
                continue;
            }
            if ($valLower !== null) {
                $matched = false;
                foreach ($record->records as $v) {
                    if (str_contains(strtolower($v), $valLower)) {
                        $matched = true;
                        break;
                    }
                }
                if (!$matched) {
                    continue;
                }
            }
            $filtered[] = $record;
        }

        return $filtered;
    }

    // -------------------------------------------------------------------------
    // TSIG Key Management API
    // -------------------------------------------------------------------------

    /**
     * Get all DNS TSIG keys for the account.
     *
     * @return array<TsigKey>
     */
    public function getTsigKeys(): array
    {
        $res = $this->request('GET', '/dns/tsig');
        if (is_array($res) && isset($res['tsigKeys']) && is_array($res['tsigKeys'])) {
            return array_map(fn($k) => TsigKey::fromArray($k), $res['tsigKeys']);
        }
        return [];
    }

    /**
     * Create a new TSIG key for the account.
     *
     * @param TsigAlgorithm|string|null $algorithm
     * @return TsigKey
     */
    public function createTsigKey(TsigAlgorithm|string|null $algorithm = null): TsigKey
    {
        $body = [];
        if ($algorithm !== null) {
            $body['algorithm'] = $algorithm instanceof TsigAlgorithm ? $algorithm->value : (string) $algorithm;
        }

        $res = $this->request('POST', '/dns/tsig', [], !empty($body) ? $body : null);
        return TsigKey::fromArray((array) $res);
    }

    /**
     * Get details for a specific TSIG key by name.
     *
     * @param string $keyName
     * @return TsigKey
     */
    public function getTsigKey(string $keyName): TsigKey
    {
        $encoded = rawurlencode($keyName);
        $res = $this->request('GET', "/dns/tsig/$encoded");
        return TsigKey::fromArray((array) $res);
    }

    /**
     * Get TSIG keys and permissions for a domain.
     *
     * @param string $domainName
     * @return array<string, DomainTsigPermissions>
     */
    public function getDomainTsig(string $domainName): array
    {
        $encoded = rawurlencode($domainName);
        $res = $this->request('GET', "/dns/$encoded/tsig");
        if (!is_array($res)) {
            return [];
        }
        $result = [];
        foreach ($res as $k => $v) {
            if (is_array($v)) {
                $result[(string) $k] = DomainTsigPermissions::fromArray($v);
            }
        }
        return $result;
    }

    /**
     * Delete all TSIG keys from a domain.
     *
     * @param string $domainName
     * @return void
     */
    public function deleteDomainTsig(string $domainName): void
    {
        $encoded = rawurlencode($domainName);
        $this->request('DELETE', "/dns/$encoded/tsig");
    }

    /**
     * Update TSIG key permissions on a domain.
     *
     * @param string $domainName
     * @param string $keyName
     * @param bool $allowAxfr
     * @param bool $allowDnsUpdate
     * @param array<string>|null $subdomains Optional list of restricted subdomains
     * @return void
     */
    public function updateDomainTsig(
        string $domainName,
        string $keyName,
        bool $allowAxfr,
        bool $allowDnsUpdate,
        ?array $subdomains = null
    ): void {
        $encodedDomain = rawurlencode($domainName);
        $encodedKey = rawurlencode($keyName);
        $body = [
            'allowAxfr' => $allowAxfr,
            'allowDnsUpdate' => $allowDnsUpdate,
        ];
        if ($subdomains !== null) {
            $body['subdomains'] = $subdomains;
        }
        $this->request('PATCH', "/dns/$encodedDomain/tsig/$encodedKey", [], $body);
    }

    // -------------------------------------------------------------------------
    // DNSSEC Management API
    // -------------------------------------------------------------------------

    /**
     * Get DNSSEC status and DS keys for a domain.
     *
     * @param string $domainName
     * @return DNSSECStatus
     */
    public function getDnssecStatus(string $domainName): DNSSECStatus
    {
        $encoded = rawurlencode($domainName);
        $res = $this->request('GET', "/dns/$encoded/dnssec");
        return DNSSECStatus::fromArray(is_array($res) ? $res : []);
    }

    /**
     * Enable DNSSEC for a domain.
     *
     * @param string $domainName
     * @return void
     */
    public function enableDnssec(string $domainName): void
    {
        $encoded = rawurlencode($domainName);
        $this->request('POST', "/dns/$encoded/dnssec");
    }

    /**
     * Disable DNSSEC for a domain.
     *
     * @param string $domainName
     * @return void
     */
    public function disableDnssec(string $domainName): void
    {
        $encoded = rawurlencode($domainName);
        $this->request('DELETE', "/dns/$encoded/dnssec");
    }

    // -------------------------------------------------------------------------
    // Portal User Management API
    // -------------------------------------------------------------------------

    /**
     * List all portal users for the authenticated account.
     *
     * @return array<array<string, mixed>>
     */
    public function listUsers(): array
    {
        $res = $this->request('GET', '/users');
        return is_array($res) ? $res : [];
    }

    /**
     * Get details for a specific portal user.
     *
     * @param string $userId
     * @return array<string, mixed>
     */
    public function getUser(string $userId): array
    {
        $encoded = rawurlencode($userId);
        $res = $this->request('GET', "/users/$encoded");
        return is_array($res) ? $res : [];
    }

    /**
     * Invite / create a new portal user with specific scopes and zone restrictions.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function createUser(array $data): array
    {
        $res = $this->request('POST', '/users', [], $data);
        return is_array($res) ? $res : [];
    }

    /**
     * Update an existing portal user's assigned scopes, zone restrictions, or permissions.
     *
     * @param string $userId
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function updateUser(string $userId, array $data): array
    {
        $encoded = rawurlencode($userId);
        $res = $this->request('PATCH', "/users/$encoded", [], $data);
        return is_array($res) ? $res : [];
    }

    /**
     * Deactivate a portal user.
     *
     * @param string $userId
     * @return void
     */
    public function deleteUser(string $userId): void
    {
        $encoded = rawurlencode($userId);
        $this->request('DELETE', "/users/$encoded");
    }

    // -------------------------------------------------------------------------
    // API Token Management API
    // -------------------------------------------------------------------------

    /**
     * List all API access tokens for the authenticated account.
     *
     * @return array<array<string, mixed>>
     */
    public function listTokens(): array
    {
        $res = $this->request('GET', '/tokens');
        return is_array($res) ? $res : [];
    }

    /**
     * Get metadata for a specific API token.
     *
     * @param string $tokenId
     * @return array<string, mixed>
     */
    public function getToken(string $tokenId): array
    {
        $encoded = rawurlencode($tokenId);
        $res = $this->request('GET', "/tokens/$encoded");
        return is_array($res) ? $res : [];
    }

    /**
     * Provision a new API access token with scopes, allowed networks, and optional expiration.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function createToken(array $data = []): array
    {
        $res = $this->request('POST', '/tokens', [], $data);
        return is_array($res) ? $res : [];
    }

    /**
     * Revoke / deactivate an API access token.
     *
     * @param string $tokenId
     * @return void
     */
    public function deleteToken(string $tokenId): void
    {
        $encoded = rawurlencode($tokenId);
        $this->request('DELETE', "/tokens/$encoded");
    }

    // -------------------------------------------------------------------------
    // Account & Custom OIDC SSO API
    // -------------------------------------------------------------------------

    /**
     * Retrieve account metadata, contact details, and billing package feature entitlements.
     *
     * @return array<string, mixed>
     */
    public function getAccount(): array
    {
        $res = $this->request('GET', '/account');
        return is_array($res) ? $res : [];
    }

    /**
     * Retrieve account billing status, balances, and suspension details.
     *
     * @return array<string, mixed>
     */
    public function getAccountBilling(): array
    {
        $res = $this->request('GET', '/account/billing');
        return is_array($res) ? $res : [];
    }

    /**
     * Retrieve real-time account resource usage and plan feature limits.
     *
     * @return array<string, mixed>
     */
    public function getAccountMetrics(): array
    {
        $res = $this->request('GET', '/account/metrics');
        return is_array($res) ? $res : [];
    }

    /**
     * Retrieve custom OIDC Single Sign-On configuration, enforcement policy, and non-compliant users.
     *
     * @return array<string, mixed>
     */
    public function getAccountOidc(): array
    {
        $res = $this->request('GET', '/account/oidc');
        return is_array($res) ? $res : [];
    }

    /**
     * Create or update custom OIDC Single Sign-On configuration and enforcement settings.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function saveAccountOidc(array $data): array
    {
        $res = $this->request('POST', '/account/oidc', [], $data);
        return is_array($res) ? $res : [];
    }

    /**
     * Remove custom OIDC Single Sign-On configuration from the account.
     *
     * @return array<string, mixed>
     */
    public function deleteAccountOidc(): array
    {
        $res = $this->request('DELETE', '/account/oidc');
        return is_array($res) ? $res : [];
    }

    /**
     * Test OIDC discovery URL reachability and retrieve identity provider endpoint metadata.
     *
     * @param string|array<string, mixed>|null $optionsOrUrl
     * @param string|null $clientId
     * @param string|null $clientSecret
     * @return array<string, mixed>
     */
    public function testAccountOidc($optionsOrUrl = null, ?string $clientId = null, ?string $clientSecret = null): array
    {
        $body = null;
        if (is_array($optionsOrUrl)) {
            $body = $optionsOrUrl;
        } elseif (is_string($optionsOrUrl)) {
            $body = ['discoveryUrl' => $optionsOrUrl];
            if ($clientId !== null) {
                $body['clientId'] = $clientId;
            }
            if ($clientSecret !== null) {
                $body['clientSecret'] = $clientSecret;
            }
        } elseif ($clientId !== null || $clientSecret !== null) {
            $body = [];
            if ($clientId !== null) {
                $body['clientId'] = $clientId;
            }
            if ($clientSecret !== null) {
                $body['clientSecret'] = $clientSecret;
            }
        }
        $res = $this->request('POST', '/account/oidc/test', [], $body);
        return is_array($res) ? $res : [];
    }

    // -------------------------------------------------------------------------
    // DNS Statistics & Traffic Spikes API
    // -------------------------------------------------------------------------

    /**
     * Retrieve traffic time series for a zone, split by response code bucket.
     *
     * @param string $domainName
     * @param string|null $from
     * @param string|null $to
     * @param StatsStep|string|null $step
     * @param bool|null $includeReferrals
     * @return array<StatsTrafficPoint>
     */
    public function getStatsTraffic(
        string $domainName,
        ?string $from = null,
        ?string $to = null,
        StatsStep|string|null $step = null,
        ?bool $includeReferrals = null
    ): array {
        $clean = strtolower(rtrim(trim($domainName), '.'));
        $encoded = rawurlencode($clean);
        $params = [];
        if ($from !== null) {
            $params['from'] = $from;
        }
        if ($to !== null) {
            $params['to'] = $to;
        }
        if ($step !== null) {
            $params['step'] = $step instanceof StatsStep ? $step->value : (string) $step;
        }
        if ($includeReferrals !== null) {
            $params['includeReferrals'] = $includeReferrals ? 'true' : 'false';
        }

        $res = $this->request('GET', "/dns/{$encoded}/stats/traffic", $params);
        if (!is_array($res)) {
            return [];
        }

        return array_map(fn($item) => StatsTrafficPoint::fromArray(is_array($item) ? $item : []), $res);
    }

    /**
     * Retrieve query distribution by DNS query type (RR type) for a zone.
     *
     * @param string $domainName
     * @param string|null $from
     * @param string|null $to
     * @param bool|null $includeReferrals
     * @return array<StatsQtypeRow>
     */
    public function getStatsQtypes(
        string $domainName,
        ?string $from = null,
        ?string $to = null,
        ?bool $includeReferrals = null
    ): array {
        $clean = strtolower(rtrim(trim($domainName), '.'));
        $encoded = rawurlencode($clean);
        $params = [];
        if ($from !== null) {
            $params['from'] = $from;
        }
        if ($to !== null) {
            $params['to'] = $to;
        }
        if ($includeReferrals !== null) {
            $params['includeReferrals'] = $includeReferrals ? 'true' : 'false';
        }

        $res = $this->request('GET', "/dns/{$encoded}/stats/qtypes", $params);
        if (!is_array($res)) {
            return [];
        }

        return array_map(fn($item) => StatsQtypeRow::fromArray(is_array($item) ? $item : []), $res);
    }

    /**
     * Retrieve query distribution by DNS response code (RCODE) for a zone.
     *
     * @param string $domainName
     * @param string|null $from
     * @param string|null $to
     * @param bool|null $includeReferrals
     * @return array<StatsRcodeRow>
     */
    public function getStatsRcodes(
        string $domainName,
        ?string $from = null,
        ?string $to = null,
        ?bool $includeReferrals = null
    ): array {
        $clean = strtolower(rtrim(trim($domainName), '.'));
        $encoded = rawurlencode($clean);
        $params = [];
        if ($from !== null) {
            $params['from'] = $from;
        }
        if ($to !== null) {
            $params['to'] = $to;
        }
        if ($includeReferrals !== null) {
            $params['includeReferrals'] = $includeReferrals ? 'true' : 'false';
        }

        $res = $this->request('GET', "/dns/{$encoded}/stats/rcodes", $params);
        if (!is_array($res)) {
            return [];
        }

        return array_map(fn($item) => StatsRcodeRow::fromArray(is_array($item) ? $item : []), $res);
    }

    /**
     * Retrieve top queried subdomains with NXDOMAIN counts for a zone.
     *
     * @param string $domainName
     * @param string|null $from
     * @param string|null $to
     * @param int|null $limit
     * @param bool|null $includeReferrals
     * @return array<StatsSubdomainRow>
     */
    public function getStatsSubdomains(
        string $domainName,
        ?string $from = null,
        ?string $to = null,
        ?int $limit = null,
        ?bool $includeReferrals = null
    ): array {
        $clean = strtolower(rtrim(trim($domainName), '.'));
        $encoded = rawurlencode($clean);
        $params = [];
        if ($from !== null) {
            $params['from'] = $from;
        }
        if ($to !== null) {
            $params['to'] = $to;
        }
        if ($limit !== null) {
            $params['limit'] = $limit;
        }
        if ($includeReferrals !== null) {
            $params['includeReferrals'] = $includeReferrals ? 'true' : 'false';
        }

        $res = $this->request('GET', "/dns/{$encoded}/stats/subdomains", $params);
        if (!is_array($res)) {
            return [];
        }

        return array_map(fn($item) => StatsSubdomainRow::fromArray(is_array($item) ? $item : []), $res);
    }

    /**
     * Retrieve traffic time series for selected subdomains of a zone.
     *
     * @param string $domainName
     * @param array<string>|string $subdomains
     * @param string|null $from
     * @param string|null $to
     * @param StatsStep|string|null $step
     * @param bool|null $includeReferrals
     * @return array<StatsSubdomainPoint>
     */
    public function getStatsSubdomainSeries(
        string $domainName,
        array|string $subdomains,
        ?string $from = null,
        ?string $to = null,
        StatsStep|string|null $step = null,
        ?bool $includeReferrals = null
    ): array {
        $clean = strtolower(rtrim(trim($domainName), '.'));
        $encoded = rawurlencode($clean);
        $subStr = is_array($subdomains) ? implode(',', $subdomains) : (string) $subdomains;
        $params = ['subdomains' => $subStr];
        if ($from !== null) {
            $params['from'] = $from;
        }
        if ($to !== null) {
            $params['to'] = $to;
        }
        if ($step !== null) {
            $params['step'] = $step instanceof StatsStep ? $step->value : (string) $step;
        }
        if ($includeReferrals !== null) {
            $params['includeReferrals'] = $includeReferrals ? 'true' : 'false';
        }

        $res = $this->request('GET', "/dns/{$encoded}/stats/subdomains/series", $params);
        if (!is_array($res)) {
            return [];
        }

        return array_map(fn($item) => StatsSubdomainPoint::fromArray(is_array($item) ? $item : []), $res);
    }

    /**
     * Retrieve top queried non-existent domain names for a zone.
     *
     * @param string $domainName
     * @param string|null $from
     * @param string|null $to
     * @param int|null $limit
     * @return array<StatsNxdomainRow>
     */
    public function getStatsNxdomain(
        string $domainName,
        ?string $from = null,
        ?string $to = null,
        ?int $limit = null
    ): array {
        $clean = strtolower(rtrim(trim($domainName), '.'));
        $encoded = rawurlencode($clean);
        $params = [];
        if ($from !== null) {
            $params['from'] = $from;
        }
        if ($to !== null) {
            $params['to'] = $to;
        }
        if ($limit !== null) {
            $params['limit'] = $limit;
        }

        $res = $this->request('GET', "/dns/{$encoded}/stats/nxdomain", $params);
        if (!is_array($res)) {
            return [];
        }

        return array_map(fn($item) => StatsNxdomainRow::fromArray(is_array($item) ? $item : []), $res);
    }

    /**
     * Retrieve query distribution by client/resolver country for a zone.
     *
     * @param string $domainName
     * @param string|null $from
     * @param string|null $to
     * @param int|null $limit
     * @param bool|null $includeReferrals
     * @return array<StatsCountryRow>
     */
    public function getStatsCountries(
        string $domainName,
        ?string $from = null,
        ?string $to = null,
        ?int $limit = null,
        ?bool $includeReferrals = null
    ): array {
        $clean = strtolower(rtrim(trim($domainName), '.'));
        $encoded = rawurlencode($clean);
        $params = [];
        if ($from !== null) {
            $params['from'] = $from;
        }
        if ($to !== null) {
            $params['to'] = $to;
        }
        if ($limit !== null) {
            $params['limit'] = $limit;
        }
        if ($includeReferrals !== null) {
            $params['includeReferrals'] = $includeReferrals ? 'true' : 'false';
        }

        $res = $this->request('GET', "/dns/{$encoded}/stats/countries", $params);
        if (!is_array($res)) {
            return [];
        }

        return array_map(fn($item) => StatsCountryRow::fromArray(is_array($item) ? $item : []), $res);
    }

    /**
     * Retrieve traffic time series for top countries for a zone.
     *
     * @param string $domainName
     * @param string|null $from
     * @param string|null $to
     * @param StatsStep|string|null $step
     * @param int|null $top
     * @param bool|null $includeReferrals
     * @return array<StatsCountryPoint>
     */
    public function getStatsCountrySeries(
        string $domainName,
        ?string $from = null,
        ?string $to = null,
        StatsStep|string|null $step = null,
        ?int $top = null,
        ?bool $includeReferrals = null
    ): array {
        $clean = strtolower(rtrim(trim($domainName), '.'));
        $encoded = rawurlencode($clean);
        $params = [];
        if ($from !== null) {
            $params['from'] = $from;
        }
        if ($to !== null) {
            $params['to'] = $to;
        }
        if ($step !== null) {
            $params['step'] = $step instanceof StatsStep ? $step->value : (string) $step;
        }
        if ($top !== null) {
            $params['top'] = $top;
        }
        if ($includeReferrals !== null) {
            $params['includeReferrals'] = $includeReferrals ? 'true' : 'false';
        }

        $res = $this->request('GET', "/dns/{$encoded}/stats/countries/series", $params);
        if (!is_array($res)) {
            return [];
        }

        return array_map(fn($item) => StatsCountryPoint::fromArray(is_array($item) ? $item : []), $res);
    }

    /**
     * Retrieve zones exhibiting unusual traffic surges across all zones in the account.
     *
     * @return array<StatsSpikeRow>
     */
    public function getTrafficSpikes(): array
    {
        $res = $this->request('GET', '/dns/spikeStats');
        if (!is_array($res)) {
            return [];
        }

        return array_map(fn($item) => StatsSpikeRow::fromArray(is_array($item) ? $item : []), $res);
    }

    // -------------------------------------------------------------------------
    // Authentication & Login API
    // -------------------------------------------------------------------------

    /**
     * Authenticate user credentials and receive a short-lived signed JWT API token.
     *
     * @param string $username
     * @param string $password
     * @param string|null $baseUrl
     * @return array<string, mixed>
     */
    public static function login(string $username, string $password, ?string $baseUrl = null): array
    {
        $url = rtrim($baseUrl ?? self::DEFAULT_BASE_URL, '/') . '/auth/login';
        $payload = json_encode(['username' => $username, 'password' => $password], JSON_THROW_ON_ERROR);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json',
            'User-Agent: OnlyDNS-PHP-SDK/' . self::VERSION,
        ]);

        $responseBody = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !is_string($responseBody)) {
            throw new AuthenticationException('Login failed: Invalid credentials or disabled user account');
        }

        return (array) json_decode($responseBody, true);
    }
}
