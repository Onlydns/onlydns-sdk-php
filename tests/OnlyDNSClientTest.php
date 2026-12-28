<?php

declare(strict_types=1);

namespace OnlyDNS\Tests;

require_once __DIR__ . '/../src/Exceptions/OnlyDNSException.php';
require_once __DIR__ . '/../src/Exceptions/AuthenticationException.php';
require_once __DIR__ . '/../src/Exceptions/NotFoundException.php';
require_once __DIR__ . '/../src/Exceptions/ValidationException.php';
require_once __DIR__ . '/../src/Exceptions/ApiException.php';
require_once __DIR__ . '/../src/Models/RecordType.php';
require_once __DIR__ . '/../src/Models/TsigAlgorithm.php';
require_once __DIR__ . '/../src/Models/DNSSECKeyAlgorithm.php';
require_once __DIR__ . '/../src/Models/DNSSECKeyDigestType.php';
require_once __DIR__ . '/../src/Models/DNSSECDsKey.php';
require_once __DIR__ . '/../src/Models/DNSSECStatus.php';
require_once __DIR__ . '/../src/Models/DNSRecord.php';
require_once __DIR__ . '/../src/Models/RecordAction.php';
require_once __DIR__ . '/../src/Models/DNSRecordChange.php';
require_once __DIR__ . '/../src/Models/TsigKey.php';
require_once __DIR__ . '/../src/Models/DomainTsigPermissions.php';
require_once __DIR__ . '/../src/Models/StatsStep.php';
require_once __DIR__ . '/../src/Models/StatsTrafficPoint.php';
require_once __DIR__ . '/../src/Models/StatsQtypeRow.php';
require_once __DIR__ . '/../src/Models/StatsRcodeRow.php';
require_once __DIR__ . '/../src/Models/StatsSubdomainRow.php';
require_once __DIR__ . '/../src/Models/StatsSubdomainPoint.php';
require_once __DIR__ . '/../src/Models/StatsNxdomainRow.php';
require_once __DIR__ . '/../src/Models/StatsCountryRow.php';
require_once __DIR__ . '/../src/Models/StatsCountryPoint.php';
require_once __DIR__ . '/../src/Models/StatsSpikeRow.php';
require_once __DIR__ . '/../src/Models/DNSHistoryPoint.php';
require_once __DIR__ . '/../src/Models/RecordSetChange.php';
require_once __DIR__ . '/../src/Models/RecordDiff.php';
require_once __DIR__ . '/../src/OnlyDNSClient.php';

use OnlyDNS\Exceptions\AuthenticationException;
use OnlyDNS\Models\DNSHistoryPoint;
use OnlyDNS\Models\DNSRecord;
use OnlyDNS\Models\DNSRecordChange;
use OnlyDNS\Models\DNSSECKeyAlgorithm;
use OnlyDNS\Models\DNSSECKeyDigestType;
use OnlyDNS\Models\DNSSECStatus;
use OnlyDNS\Models\RecordAction;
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
use OnlyDNS\OnlyDNSClient;

// Mock client subclass to test without live network
class MockOnlyDNSClient extends OnlyDNSClient
{
    /** @var array<array{method: string, path: string, params: array, body: mixed, response: mixed}> */
    public array $mockResponses = [];
    /** @var array<array{method: string, path: string, params: array, body: mixed}> */
    public array $recordedRequests = [];

    public function queueResponse(mixed $response): void
    {
        $this->mockResponses[] = $response;
    }

    protected function request(string $method, string $path, array $params = [], mixed $body = null): mixed
    {
        $this->recordedRequests[] = [
            'method' => $method,
            'path' => $path,
            'params' => $params,
            'body' => $body,
        ];

        return array_shift($this->mockResponses);
    }
}

// Test Runner
function runTests(): void
{
    echo "Running PHP SDK Tests...\n";

    // 1. Test Authentication Requirement
    $authPassed = false;
    try {
        putenv('ONLYDNS_API_TOKEN');
        unset($_ENV['ONLYDNS_API_TOKEN']);
        new OnlyDNSClient(apiToken: null);
    } catch (AuthenticationException $e) {
        $authPassed = true;
    }
    assert($authPassed, "Expected AuthenticationException when no token provided");
    echo "  [OK] Auth validation\n";

    // 2. Test listDomains
    $client = new MockOnlyDNSClient('test_token');
    $client->queueResponse(['example.com', 'example.org']);
    $domains = $client->listDomains();
    assert($domains === ['example.com', 'example.org'], "listDomains failed");
    assert(count($client->recordedRequests) === 1);
    assert($client->recordedRequests[0]['method'] === 'GET');
    assert($client->recordedRequests[0]['path'] === '/dns');
    echo "  [OK] listDomains\n";

    // 3. Test getRecords & addRecord helper
    $client = new MockOnlyDNSClient('test_token');
    // First GET response
    $client->queueResponse([
        ['name' => 'mail', 'type' => 'A', 'ttl' => 300, 'records' => ['192.0.2.1']],
    ]);
    // PATCH response
    $client->queueResponse(null);

    $updated = $client->addRecord('example.com', 'mail', RecordType::A, '192.0.2.2', 600);
    assert(count($updated) === 1, "Expected 1 record group");
    assert($updated[0]->records === ['192.0.2.1', '192.0.2.2'], "Values not merged properly");
    assert($updated[0]->ttl === 600, "TTL not updated");
    echo "  [OK] addRecord helper\n";

    // 4. Test removeRecord helper
    $client = new MockOnlyDNSClient('test_token');
    $client->queueResponse([
        ['name' => 'api', 'type' => 'A', 'ttl' => 300, 'records' => ['1.1.1.1', '2.2.2.2']],
        ['name' => 'web', 'type' => 'A', 'ttl' => 300, 'records' => ['3.3.3.3']],
    ]);
    $client->queueResponse(null);

    $afterRemove = $client->removeRecord('example.com', 'api', RecordType::A, '1.1.1.1');
    assert(count($afterRemove) === 2);
    assert($afterRemove[0]->records === ['2.2.2.2']);
    echo "  [OK] removeRecord helper\n";

    // 4b. Test findRecords helper
    $client = new MockOnlyDNSClient('test_token');
    $client->queueResponse([
        ['name' => 'api.example.com.', 'type' => 'A', 'ttl' => 300, 'records' => ['192.0.2.1']],
        ['name' => 'mail.example.com.', 'type' => 'A', 'ttl' => 300, 'records' => ['192.0.2.25']],
        ['name' => 'www.example.com.', 'type' => 'CNAME', 'ttl' => 600, 'records' => ['example.com.']],
    ]);
    $found = $client->findRecords('example.com', name: 'mail', value: '192.0.2.25');
    assert(count($found) === 1);
    assert($found[0]->name === 'mail.example.com.');

    $client->queueResponse([
        ['name' => 'api.example.com.', 'type' => 'A', 'ttl' => 300, 'records' => ['192.0.2.1']],
        ['name' => 'mail.example.com.', 'type' => 'A', 'ttl' => 300, 'records' => ['192.0.2.25']],
        ['name' => 'www.example.com.', 'type' => 'CNAME', 'ttl' => 600, 'records' => ['example.com.']],
    ]);
    $foundNameSub = $client->findRecords('example.com', name: 'example');
    assert(count($foundNameSub) === 3);

    echo "  [OK] findRecords helper\n";

    // 5. Test TSIG operations
    $client = new MockOnlyDNSClient('test_token');
    $client->queueResponse([
        'name' => 'key-abc',
        'algorithm' => 'hmac-sha256',
        'key' => 'secret123',
    ]);
    $key = $client->createTsigKey(TsigAlgorithm::HMAC_SHA256);
    assert($key->name === 'key-abc');
    assert($key->algorithm === TsigAlgorithm::HMAC_SHA256);

    // Test Domain TSIG Permissions Model & Update/Get
    $perm = \OnlyDNS\Models\DomainTsigPermissions::fromArray([
        'allowAxfr' => true,
        'allowDnsUpdate' => true,
        'subdomains' => ['_acme_challenge', 'mail'],
    ]);
    assert($perm->allowAxfr === true);
    assert($perm->allowDnsUpdate === true);
    assert($perm->subdomains === ['_acme_challenge', 'mail']);
    assert($perm->toArray() === [
        'allowAxfr' => true,
        'allowDnsUpdate' => true,
        'subdomains' => ['_acme_challenge', 'mail'],
    ]);

    $client->queueResponse(null); // updateDomainTsig
    $client->updateDomainTsig('example.com', 'key-abc', true, true, ['_acme_challenge']);
    assert(count($client->recordedRequests) === 2);
    assert($client->recordedRequests[1]['method'] === 'PATCH');
    assert($client->recordedRequests[1]['path'] === '/dns/example.com/tsig/key-abc');
    assert($client->recordedRequests[1]['body'] === [
        'allowAxfr' => true,
        'allowDnsUpdate' => true,
        'subdomains' => ['_acme_challenge'],
    ]);

    $client->queueResponse([
        'key-abc' => [
            'allowAxfr' => false,
            'allowDnsUpdate' => true,
            'subdomains' => ['_acme_challenge'],
        ],
    ]);
    $domainPerms = $client->getDomainTsig('example.com');
    assert(isset($domainPerms['key-abc']));
    assert($domainPerms['key-abc']->subdomains === ['_acme_challenge']);

    echo "  [OK] TSIG key creation and domain permissions\n";

    // 6. Test createDomain
    $client = new MockOnlyDNSClient('test_token');
    $client->queueResponse(null);
    $client->createDomain('newexample.com');
    assert(count($client->recordedRequests) === 1);
    assert($client->recordedRequests[0]['method'] === 'POST');
    assert($client->recordedRequests[0]['path'] === '/dns');
    assert($client->recordedRequests[0]['body'] === ['domain' => 'newexample.com']);
    echo "  [OK] createDomain\n";

    // 7. Test DNSSEC operations
    $client = new MockOnlyDNSClient('test_token');
    $client->queueResponse([
        'enabled' => true,
        'nsec3param' => '1 0 10 12345678',
        'keys' => [
            [
                'keyTag' => 2371,
                'algorithm' => 13,
                'digestType' => 2,
                'digest' => 'abc123def456',
            ],
        ],
    ]);
    $client->queueResponse(null); // enable
    $client->queueResponse(null); // disable

    $status = $client->getDnssecStatus('example.com');
    assert($status->enabled === true);
    assert($status->nsec3param === '1 0 10 12345678');
    assert(count($status->keys) === 1);
    assert($status->keys[0]->keyTag === 2371);
    assert($status->keys[0]->algorithm === DNSSECKeyAlgorithm::ECDSA_P256_SHA256);
    assert($status->keys[0]->digestType === DNSSECKeyDigestType::SHA256);
    assert($status->keys[0]->digest === 'abc123def456');

    $client->enableDnssec('example.com');
    $client->disableDnssec('example.com');
    echo "  [OK] DNSSEC operations\n";

    // 8. Test Account and OIDC operations
    $client = new MockOnlyDNSClient('test_token');
    $client->queueResponse([
        'accountId' => '018f1234-5678-7000-8000-000000000001',
        'activeAt' => '2024-01-01T00:00:00+00:00',
        'companyName' => 'Acme Corporation',
        'firstName' => 'Jane',
        'lastName' => 'Doe',
        'address' => [
            'street1' => '123 Innovation Way',
            'city' => 'Austin',
            'state' => 'TX',
            'countryId' => 'US',
            'postalCode' => '78701',
        ],
        'package' => [
            'id' => '018f1234-5678-7000-8000-000000000002',
            'description' => 'Enterprise Tier',
            'amount' => 49.99,
            'features' => [
                'domains' => 50,
                'records' => 5000,
                'queries' => 1000000,
                'dnssec' => true,
                'tsig' => true,
                'proxy' => true,
                'customSSO' => true,
            ],
        ],
    ]);
    $client->queueResponse([
        'configured' => true,
        'accountId' => '018f1234-5678-7000-8000-000000000001',
        'discoveryUrl' => 'https://idp.example.com/.well-known/openid-configuration',
        'clientId' => 'client-123',
        'clientSecretMasked' => 'secr*****',
        'enforceSso' => false,
        'breakGlassAdminsCount' => 1,
        'canEnforceSso' => true,
        'nonCompliantUsers' => [],
    ]);
    $client->queueResponse([
        'configured' => true,
        'discoveryUrl' => 'https://idp.example.com/.well-known/openid-configuration',
        'clientId' => 'client-123',
        'enforceSso' => true,
    ]);
    $client->queueResponse([
        'success' => true,
        'issuer' => 'https://idp.example.com',
    ]);
    $client->queueResponse([
        'success' => true,
        'message' => 'OIDC configuration removed successfully',
    ]);

    $account = $client->getAccount();
    assert($account['accountId'] === '018f1234-5678-7000-8000-000000000001');
    assert($account['companyName'] === 'Acme Corporation');
    assert($account['package']['features']['customSSO'] === true);

    $oidc = $client->getAccountOidc();
    assert($oidc['configured'] === true);
    assert($oidc['clientId'] === 'client-123');

    $savedOidc = $client->saveAccountOidc([
        'discoveryUrl' => 'https://idp.example.com/.well-known/openid-configuration',
        'clientId' => 'client-123',
        'clientSecret' => 'secret123',
        'enforceSso' => true,
    ]);
    assert($savedOidc['enforceSso'] === true);

    $testOidc = $client->testAccountOidc('https://idp.example.com/.well-known/openid-configuration');
    assert($testOidc['success'] === true);
    assert($testOidc['issuer'] === 'https://idp.example.com');

    $delOidc = $client->deleteAccountOidc();
    assert($delOidc['success'] === true);

    echo "  [OK] Account and OIDC operations\n";

    // 9. Test Statistics operations
    $client = new MockOnlyDNSClient('test_token');

    // 9a. getStatsTraffic
    $client->queueResponse([
        [
            'time' => '2026-12-03T14:00:00Z',
            'queries' => 61234,
            'noerror' => 57012,
            'nxdomain' => 3981,
            'otherRcode' => 241,
            'responseBytes' => 8712233,
        ],
    ]);
    $traffic = $client->getStatsTraffic(
        'EXAMPLE.COM.',
        from: '2026-12-03T00:00:00Z',
        to: '2026-12-03T23:59:59Z',
        step: StatsStep::STEP_1H,
        includeReferrals: false
    );
    assert(count($traffic) === 1);
    assert($traffic[0] instanceof StatsTrafficPoint);
    assert($traffic[0]->queries === 61234);
    assert($traffic[0]->responseBytes === 8712233);
    assert($client->recordedRequests[0]['path'] === '/dns/example.com/stats/traffic');
    assert($client->recordedRequests[0]['params']['step'] === '1h');
    assert($client->recordedRequests[0]['params']['includeReferrals'] === 'false');

    // 9b. getStatsQtypes
    $client->queueResponse([
        ['qtype' => 1, 'queries' => 40000],
        ['qtype' => 28, 'queries' => 20000],
    ]);
    $qtypes = $client->getStatsQtypes('example.com', includeReferrals: true);
    assert(count($qtypes) === 2);
    assert($qtypes[0]->qtype === 1);
    assert($qtypes[0]->queries === 40000);
    assert($client->recordedRequests[1]['path'] === '/dns/example.com/stats/qtypes');
    assert($client->recordedRequests[1]['params']['includeReferrals'] === 'true');

    // 9c. getStatsRcodes
    $client->queueResponse([
        ['rcode' => 0, 'queries' => 57012],
        ['rcode' => 3, 'queries' => 3981],
    ]);
    $rcodes = $client->getStatsRcodes('example.com');
    assert(count($rcodes) === 2);
    assert($rcodes[0]->rcode === 0);
    assert($rcodes[0]->queries === 57012);
    assert($client->recordedRequests[2]['path'] === '/dns/example.com/stats/rcodes');

    // 9d. getStatsSubdomains
    $client->queueResponse([
        ['subdomain' => 'www', 'queries' => 25000, 'nxdomain' => 0],
        ['subdomain' => '@', 'queries' => 15000, 'nxdomain' => 10],
    ]);
    $subdomains = $client->getStatsSubdomains('example.com', limit: 10);
    assert(count($subdomains) === 2);
    assert($subdomains[0]->subdomain === 'www');
    assert($client->recordedRequests[3]['path'] === '/dns/example.com/stats/subdomains');
    assert($client->recordedRequests[3]['params']['limit'] === 10);

    // 9e. getStatsSubdomainSeries
    $client->queueResponse([
        ['time' => '2026-12-03T14:00:00Z', 'subdomain' => 'www', 'queries' => 25000],
        ['time' => '2026-12-03T14:00:00Z', 'subdomain' => '@', 'queries' => 15000],
    ]);
    $subSeries = $client->getStatsSubdomainSeries('example.com', ['www', '@', 'shop'], step: '5m');
    assert(count($subSeries) === 2);
    assert($subSeries[0]->subdomain === 'www');
    assert($client->recordedRequests[4]['path'] === '/dns/example.com/stats/subdomains/series');
    assert($client->recordedRequests[4]['params']['subdomains'] === 'www,@,shop');
    assert($client->recordedRequests[4]['params']['step'] === '5m');

    // 9f. getStatsNxdomain
    $client->queueResponse([
        ['name' => 'rand123.example.com', 'queries' => 500],
    ]);
    $nxdomain = $client->getStatsNxdomain('example.com', limit: 5);
    assert(count($nxdomain) === 1);
    assert($nxdomain[0]->name === 'rand123.example.com');
    assert($client->recordedRequests[5]['path'] === '/dns/example.com/stats/nxdomain');
    assert($client->recordedRequests[5]['params']['limit'] === 5);

    // 9g. getStatsCountries
    $client->queueResponse([
        ['country' => 'US', 'queries' => 30000, 'nxdomain' => 1200],
        ['country' => 'DE', 'queries' => 10000, 'nxdomain' => 300],
    ]);
    $countries = $client->getStatsCountries('example.com', limit: 20);
    assert(count($countries) === 2);
    assert($countries[0]->country === 'US');
    assert($client->recordedRequests[6]['path'] === '/dns/example.com/stats/countries');
    assert($client->recordedRequests[6]['params']['limit'] === 20);

    // 9h. getStatsCountrySeries
    $client->queueResponse([
        ['time' => '2026-12-03T14:00:00Z', 'country' => 'US', 'queries' => 30000],
        ['time' => '2026-12-03T14:00:00Z', 'country' => 'DE', 'queries' => 10000],
    ]);
    $cSeries = $client->getStatsCountrySeries('example.com', top: 3, step: '15m');
    assert(count($cSeries) === 2);
    assert($cSeries[0]->country === 'US');
    assert($client->recordedRequests[7]['path'] === '/dns/example.com/stats/countries/series');
    assert($client->recordedRequests[7]['params']['top'] === 3);
    assert($client->recordedRequests[7]['params']['step'] === '15m');

    // 9i. getTrafficSpikes
    $client->queueResponse([
        [
            'zone' => 'attacked-domain.com',
            'recentQueries' => 150000,
            'baselineQueries' => 5000,
            'ratio' => 30.0,
        ],
    ]);
    $spikes = $client->getTrafficSpikes();
    assert(count($spikes) === 1);
    assert($spikes[0]->zone === 'attacked-domain.com');
    assert($spikes[0]->recentQueries === 150000);
    assert($spikes[0]->ratio === 30.0);
    assert($client->recordedRequests[8]['path'] === '/dns/spikeStats');

    // 9j. getTrafficSpikes empty
    $client->queueResponse([]);
    $spikesEmpty = $client->getTrafficSpikes();
    assert($spikesEmpty === []);

    echo "  [OK] Statistics operations\n";

    // 10. Zone history
    $client = new MockOnlyDNSClient('test_token');
    $id = '0193a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b';

    $client->queueResponse([
        ['historyId' => $id, 'serial' => 2026121001, 'createdAt' => '2026-12-10T08:00:00.000Z'],
    ]);
    $points = $client->listHistory('Example.COM.', 10, 5);
    assert(count($points) === 1);
    assert($points[0] instanceof DNSHistoryPoint);
    assert($points[0]->historyId === $id);
    assert($points[0]->serial === 2026121001);
    assert($client->recordedRequests[0]['method'] === 'GET');
    assert($client->recordedRequests[0]['path'] === '/dns/example.com/history');
    assert($client->recordedRequests[0]['params'] === ['offset' => 10, 'limit' => 5]);

    $client->queueResponse(null);
    assert($client->listHistory('example.com') === []);

    $client->queueResponse([
        ['name' => 'www.example.com.', 'type' => 'A', 'ttl' => 300, 'records' => ['192.0.2.1']],
    ]);
    $hist = $client->getHistoryRecords('example.com', 'a/b');
    assert(count($hist) === 1 && $hist[0] instanceof DNSRecord);
    assert($hist[0]->type === RecordType::A);
    assert($client->recordedRequests[2]['path'] === '/dns/example.com/history/a%2Fb/records');

    $client->queueResponse(null);
    $client->restoreHistory('example.com.', $id);
    assert($client->recordedRequests[3]['method'] === 'POST');
    assert($client->recordedRequests[3]['path'] === "/dns/example.com/history/{$id}/restore");
    assert($client->recordedRequests[3]['body'] === null);

    $before = [
        new DNSRecord('example.com.', RecordType::MX, 3600, ['10 a.example.com.', '20 b.example.com.']),
        new DNSRecord('www.example.com.', RecordType::A, 300, ['192.0.2.1']),
        new DNSRecord('old.example.com.', RecordType::A, 300, ['192.0.2.9']),
        ['name' => 'ttl.example.com.', 'type' => 'TXT', 'ttl' => 300, 'records' => ['"x"']],
    ];
    $after = [
        new DNSRecord('EXAMPLE.COM', 'mx', 3600, ['20 b.example.com.', '10 a.example.com.']),
        new DNSRecord('www.example.com.', RecordType::A, 300, ['192.0.2.2']),
        new DNSRecord('new.example.com.', RecordType::AAAA, 300, ['2001:db8::1']),
        new DNSRecord('ttl.example.com.', RecordType::TXT, 600, ['"x"']),
    ];
    $diff = OnlyDNSClient::diffRecords($before, $after);
    assert(array_map(fn($r) => $r->name, $diff->added) === ['new.example.com.']);
    assert(array_map(fn($r) => $r->name, $diff->removed) === ['old.example.com.']);
    assert(array_map(fn($c) => $c->after->name, $diff->changed) === ['ttl.example.com.', 'www.example.com.']);
    assert($diff->changed[1]->before->records === ['192.0.2.1']);
    assert(OnlyDNSClient::diffRecords([], [])->isEmpty());
    assert($diff->toArray()['added'][0]['type'] === 'AAAA');

    echo "  [OK] Zone history operations\n";

    // Test patchRecords
    $client = new MockOnlyDNSClient('test_token');
    $client->patchRecords('example.com', [
        new DNSRecordChange(RecordAction::CREATE, 'api.example.com.', RecordType::A, 300, ['192.0.2.1']),
        new DNSRecordChange(RecordAction::MODIFY, 'www.example.com.', 'A', ttl: 0),
        ['action' => 'delete', 'name' => 'old.example.com.', 'type' => 'CNAME'],
    ]);
    $request = $client->recordedRequests[0];
    assert($request['method'] === 'PATCH');
    assert($request['path'] === '/dns/example.com/records');
    assert($request['body'] === [
        ['action' => 'create', 'name' => 'api.example.com.', 'type' => 'A', 'ttl' => 300, 'records' => ['192.0.2.1']],
        ['action' => 'modify', 'name' => 'www.example.com.', 'type' => 'A', 'ttl' => 0],
        ['action' => 'delete', 'name' => 'old.example.com.', 'type' => 'CNAME'],
    ]);
    // add, update and remove helpers change only the record sets concerned
    $sent = function (callable $run): array {
        $client = new MockOnlyDNSClient('test_token');
        $client->queueResponse([
            ['name' => 'www.example.com.', 'type' => 'A', 'ttl' => 300, 'records' => ['192.0.2.1']],
            ['name' => 'www.example.com.', 'type' => 'TXT', 'ttl' => 300, 'records' => ['"x"']],
            ['name' => 'other.example.com.', 'type' => 'A', 'ttl' => 300, 'records' => ['192.0.2.9']],
        ]);
        $count = count($run($client));
        assert(($client->recordedRequests[1]['method'] ?? 'PATCH') === 'PATCH');
        return [$client->recordedRequests[1]['body'] ?? null, $count];
    };
    $www = ['name' => 'www.example.com.', 'type' => 'A'];
    $new = ['name' => 'new.example.com.', 'type' => 'A'];
    $five = ['records' => ['192.0.2.5']];
    assert($sent(fn($c) => $c->addRecord('example.com', 'new', 'A', '192.0.2.5')) === [[['action' => 'create'] + $new + ['ttl' => 300] + $five], 4]);
    assert($sent(fn($c) => $c->addRecord('example.com', 'www', 'A', '192.0.2.5', 60)) === [[['action' => 'modify'] + $www + ['ttl' => 60, 'records' => ['192.0.2.1', '192.0.2.5']]], 3]);
    assert($sent(fn($c) => $c->updateRecord('example.com', 'www', 'A', '192.0.2.5')) === [[['action' => 'modify'] + $www + $five], 3]);
    assert($sent(fn($c) => $c->updateRecord('example.com', 'new', 'A', '192.0.2.5')) === [[['action' => 'create'] + $new + ['ttl' => 300] + $five], 4]);
    assert($sent(fn($c) => $c->removeRecord('example.com', 'www')) === [[['action' => 'delete'] + $www, ['action' => 'delete', 'name' => 'www.example.com.', 'type' => 'TXT']], 1]);
    assert($sent(fn($c) => $c->removeRecord('example.com', 'www', 'A', '192.0.2.1')) === [[['action' => 'delete'] + $www], 2]);
    assert($sent(fn($c) => $c->removeRecord('example.com', 'www', 'A', '192.0.2.77')) === [null, 3]);
    echo "  [OK] patchRecords\n";

    echo "All PHP SDK tests passed successfully!\n";
}

runTests();
