# OnlyDNS PHP SDK

Official PHP SDK for [OnlyDNS](https://www.onlydns.com) to programmatically manage authoritative Anycast DNS zones, records, 1-click DNSSEC, and RFC 2136 TSIG keys. Learn more in the [OnlyDNS Technical How-To Guides](https://www.onlydns.com/howto/).

```bash
composer require onlydns/onlydns-sdk
```

**Authentication Environment Variable:** `ONLYDNS_API_TOKEN`.

## Features

- **PHP 8.2+ Native**: Strongly typed properties, Enums (`RecordType`, `TsigAlgorithm`, `StatsStep`), readonly classes, and strict types.
- **High-Level Atomic Helpers**: Simplify record updates via `addRecord()`, `removeRecord()`, `updateRecord()`, and `findRecords()`.
- **Zero Heavy Dependencies**: Uses standard PHP extensions (`ext-curl` and `ext-json`) with no framework coupling.
- **Environment Auto-Configuration**: Automatically resolves bearer tokens from `ONLYDNS_API_TOKEN`.

## Installation

```bash
composer require onlydns/onlydns-sdk
```

## Quick Start

```php
<?php

use OnlyDNS\OnlyDNSClient;
use OnlyDNS\Models\RecordType;

// Initialize client (falls back to getenv('ONLYDNS_API_TOKEN'))
$client = new OnlyDNSClient(apiToken: 'your_api_bearer_token');

// 1. List Domains
$domains = $client->listDomains();
print_r($domains);

// 2. Fetch DNS Records
$records = $client->getRecords('example.com');
foreach ($records as $record) {
    echo "{$record->name} ({$record->getTypeString()}): " . implode(', ', $record->records) . PHP_EOL;
}

// 3. High-Level Helper: Add an A Record
$client->addRecord(
    domainName: 'example.com',
    name: 'api',
    type: RecordType::A,
    records: ['192.0.2.1'],
    ttl: 300
);

// 4. High-Level Helper: Update / Upsert CNAME
$client->updateRecord(
    domainName: 'example.com',
    name: 'www',
    type: RecordType::CNAME,
    records: ['example.com'],
    ttl: 600
);

// 5. High-Level Helper: Remove Record or Specific Value
$client->removeRecord(
    domainName: 'example.com',
    name: 'api',
    type: RecordType::A,
    value: '192.0.2.1'
);
```

## TSIG Key Management

```php
use OnlyDNS\OnlyDNSClient;
use OnlyDNS\Models\TsigAlgorithm;

$client = new OnlyDNSClient();

// List TSIG keys
$keys = $client->getTsigKeys();

// Create new TSIG key
$newKey = $client->createTsigKey(algorithm: TsigAlgorithm::HMAC_SHA256);
echo "Created TSIG key: {$newKey->name}" . PHP_EOL;

// Get TSIG keys configured on a domain
$domainTsig = $client->getDomainTsig('example.com');

// Update Domain TSIG permissions (with optional subdomain restrictions)
$client->updateDomainTsig(
    domainName: 'example.com',
    keyName: $newKey->name,
    allowAxfr: true,
    allowDnsUpdate: true,
    subdomains: ['_acme-challenge', 'dyn']
);

// Delete all TSIG keys on a domain
$client->deleteDomainTsig('example.com');
```

## DNSSEC & Domain Creation

```php
// Create a new domain
$client->createDomain('my-new-domain.com');

// Get DNSSEC status & DS keys
$dnssec = $client->getDnssecStatus('my-new-domain.com');
echo "DNSSEC Enabled: " . ($dnssec->enabled ? 'yes' : 'no') . PHP_EOL;
foreach ($dnssec->keys as $key) {
    echo "KeyTag: {$key->keyTag}, Digest: {$key->digest}" . PHP_EOL;
}

// Enable DNSSEC
$client->enableDnssec('my-new-domain.com');

// Disable DNSSEC
$client->disableDnssec('my-new-domain.com');
```

## DNS Statistics & Traffic Spikes

```php
use OnlyDNS\Models\StatsStep;

// 1. Fetch traffic time series by response code bucket
$traffic = $client->getStatsTraffic(
    domainName: 'example.com',
    from: '2026-12-03T00:00:00Z',
    to: '2026-12-03T23:59:59Z',
    step: StatsStep::STEP_1H,
    includeReferrals: false
);
foreach ($traffic as $point) {
    echo "{$point->time}: {$point->queries} queries (noerror: {$point->noerror}, nxdomain: {$point->nxdomain})\n";
}

// 2. Query distribution by record type and response code
$qtypes = $client->getStatsQtypes('example.com');
$rcodes = $client->getStatsRcodes('example.com');

// 3. Top queried subdomains and subdomain time series
$subdomains = $client->getStatsSubdomains('example.com', limit: 10);
$subdomainSeries = $client->getStatsSubdomainSeries('example.com', subdomains: ['www', '@'], step: '5m');

// 4. Investigate NXDOMAIN query floods
$nxdomains = $client->getStatsNxdomain('example.com', limit: 20);

// 5. Geographical metrics and country time series
$countries = $client->getStatsCountries('example.com', limit: 10);
$countrySeries = $client->getStatsCountrySeries('example.com', top: 5, step: '1h');

// 6. Monitor account-wide traffic spikes (>= 3x 7-day median baseline)
$spikes = $client->getTrafficSpikes();
foreach ($spikes as $spike) {
    echo "Spike in {$spike->zone}: ratio {$spike->ratio}x (recent: {$spike->recentQueries}, baseline: {$spike->baselineQueries})\n";
}
```

## License

MIT License.

## Links

- [Source code](https://github.com/Onlydns/onlydns-sdk-php)
- [Report a problem](https://github.com/Onlydns/onlydns-sdk-php/issues)
- [Website](https://www.onlydns.com)
 