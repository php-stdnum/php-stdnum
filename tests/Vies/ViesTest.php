<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\SimpleCache\CacheInterface;
use Stdnum\Tests\Vies\Support\InMemoryCache;
use Stdnum\Tests\Vies\Support\QueueHttpClient;
use Stdnum\Tests\Vies\Support\RefusingCache;
use Stdnum\Tests\Vies\Support\ThrowingCache;
use Stdnum\Tests\Vies\Support\TransportException;
use Stdnum\Verification\ExistenceVerifiable;
use Stdnum\Verification\UndeterminedReason;
use Stdnum\Vies\Vies;
use Stdnum\Vies\ViesCacheOperation;
use Stdnum\Vies\ViesCacheWriteRefusedException;

/*
 * Every case runs against a mocked PSR-18 client — zero real network. The
 * subject is an anonymous ExistenceVerifiable (not PartitaIva), proving the
 * verifier depends only on the interface and will serve any EU VAT number.
 */

const VIES_TEST_SECRET = 'test-cache-key-secret';

/**
 * The cache key the service will use for a subject under a given policy — derived
 * the same way the service derives it, so the tests assert cache BEHAVIOUR
 * without hard-coding a raw identifier as a key.
 *
 * The old assertions embedded `stdnum.vies.IT.70000000011` literally, which made
 * the raw-key behaviour look intentional rather than an adapter quirk: the tests
 * pinned it.
 *
 * The retention policy `(ttl, cacheTraderInfo, negativeTtl)` is part of the key:
 * two verifiers whose policies differ address different records, so a test that
 * looks a record up must pass the same policy the verifier was built with.
 */
function viesCacheKey(
    string $country = 'IT',
    string $number = '70000000011',
    int $ttl = 3600,
    bool $cacheTraderInfo = false,
    int $negativeTtl = 0,
): string {
    $policyTag = 'ttl='.$ttl.';neg='.$negativeTtl.';trader='.($cacheTraderInfo ? '1' : '0');

    return 'stdnum.vies.'.substr(
        hash_hmac('sha256', $policyTag.'|'.strtoupper($country).'.'.$number, VIES_TEST_SECRET),
        0,
        48
    );
}

function viesResponse(int $status, string $body): ResponseInterface
{
    $factory = new Psr17Factory();

    return $factory->createResponse($status)->withBody($factory->createStream($body));
}

function viesBody(bool $isValid, string $userError = '', ?string $name = null, ?string $address = null): string
{
    return (string) json_encode([
        'isValid' => $isValid,
        'userError' => $userError,
        'name' => $name ?? '---',
        'address' => $address ?? '---',
    ]);
}

function viesSubject(string $country = 'IT', string $number = '70000000011'): ExistenceVerifiable
{
    return new class ($country, $number) implements ExistenceVerifiable {
        public function __construct(private string $country, private string $number)
        {
        }

        public function existenceCountryCode(): string
        {
            return $this->country;
        }

        public function existenceNationalNumber(): string
        {
            return $this->number;
        }
    };
}

function makeVies(QueueHttpClient $client, InMemoryCache $cache, int $ttl = 3600, bool $cacheTraderInfo = false): Vies
{
    return new Vies($client, new Psr17Factory(), $cache, VIES_TEST_SECRET, $ttl, $cacheTraderInfo);
}

it('interprets the genuine VIES REST negative payload shape as notExists', function (): void {
    // Captured verbatim from the live REST service on 2026-07-13 for a synthetic
    // non-existent number (DE 000000003) — the real completed-negative shape
    // (isValid:false + userError "INVALID"), including the fields the interpreter
    // ignores. No real trader data appears.
    $body = <<<'JSON'
    {
      "isValid": false,
      "requestDate": "2026-07-13T12:33:50.595Z",
      "userError": "INVALID",
      "name": "---",
      "address": "---",
      "requestIdentifier": "",
      "originalVatNumber": "000000003",
      "vatNumber": "000000003",
      "viesApproximate": {
        "name": "---", "street": "---", "postalCode": "---", "city": "---",
        "companyType": "---", "matchName": 3, "matchStreet": 3,
        "matchPostalCode": 3, "matchCity": 3, "matchCompanyType": 3
      }
    }
    JSON;
    $client = new QueueHttpClient(viesResponse(200, $body));

    $result = makeVies($client, new InMemoryCache())->verify(viesSubject('DE', '000000003'));

    expect($result->isNotExists())->toBeTrue()
        ->and($result->isUndetermined())->toBeFalse()
        ->and($result->trader)->toBeNull();
});

it('maps a valid VIES response to exists, carrying trader info (when trader exposure is opted in)', function (): void {
    // cacheTraderInfo governs whether trader PII is exposed at all; opt in
    // to observe the mapping carry the name/address through.
    $client = new QueueHttpClient(viesResponse(200, viesBody(true, '', 'ACME S.r.l.', 'Via Roma 1, Milano')));

    $result = makeVies($client, new InMemoryCache(), cacheTraderInfo: true)->verify(viesSubject());

    expect($result->isExists())->toBeTrue()
        ->and($result->trader?->name)->toBe('ACME S.r.l.')
        ->and($result->trader?->address)->toBe('Via Roma 1, Milano');
});

it('treats masked "---" trader fields as absent', function (): void {
    $client = new QueueHttpClient(viesResponse(200, viesBody(true))); // name/address = "---"

    $result = makeVies($client, new InMemoryCache())->verify(viesSubject());

    expect($result->isExists())->toBeTrue()
        ->and($result->trader)->toBeNull();
});

it('treats a non-string trader field as absent (defensive parsing)', function (): void {
    // A VIES body whose `name` is a JSON number, not a string: cleanField() must
    // return null for it rather than assume a string, while a genuine string
    // `address` is still carried through. Trader exposure is opted in so the
    // parsed shape is observable on the return value.
    $body = '{"isValid": true, "userError": "", "name": 12345, "address": "Via Roma 1, Milano"}';
    $client = new QueueHttpClient(viesResponse(200, $body));

    $result = makeVies($client, new InMemoryCache(), cacheTraderInfo: true)->verify(viesSubject());

    expect($result->isExists())->toBeTrue()
        ->and($result->trader?->name)->toBeNull()
        ->and($result->trader?->address)->toBe('Via Roma 1, Milano');
});

it('maps the service\'s real negative (isValid=false + userError INVALID) to notExists', function (): void {
    $client = new QueueHttpClient(viesResponse(200, viesBody(false, 'INVALID')));

    $result = makeVies($client, new InMemoryCache())->verify(viesSubject());

    expect($result->isNotExists())->toBeTrue()
        ->and($result->isUndetermined())->toBeFalse();
});

it('never declares a number absent without the explicit INVALID tag', function (callable $arrange): void {
    /** @var QueueHttpClient $client */
    $client = $arrange();

    $result = makeVies($client, new InMemoryCache())->verify(viesSubject());

    // The dangerous inverse: absent declared on no verdict.
    expect($result->isNotExists())->toBeFalse()
        ->and($result->isUndetermined())->toBeTrue()
        ->and($result->reason)->toBe(UndeterminedReason::MalformedResponse);
})->with([
    // A bare isValid:false with no userError is not the service's real negative
    // shape — it must not collapse to "not exists".
    'bare isValid:false (empty userError)' => fn () => new QueueHttpClient(viesResponse(200, viesBody(false, ''))),
    // A userError present but not a string is a schema fault (once silently
    // coerced to "" and turned into a false "not exists").
    'wrong-typed userError (array)' => fn () => new QueueHttpClient(viesResponse(200, '{"isValid":false,"userError":["INVALID"]}')),
    'wrong-typed userError on a positive' => fn () => new QueueHttpClient(viesResponse(200, '{"isValid":true,"userError":null}')),
    // A userError that contradicts isValid is malformed, not a verdict.
    'contradiction: VALID + isValid:false' => fn () => new QueueHttpClient(viesResponse(200, viesBody(false, 'VALID'))),
    'contradiction: INVALID + isValid:true' => fn () => new QueueHttpClient(viesResponse(200, viesBody(true, 'INVALID'))),
]);

it('trusts a positive verdict whether tagged VALID or left empty', function (string $body): void {
    $client = new QueueHttpClient(viesResponse(200, $body));

    expect(makeVies($client, new InMemoryCache())->verify(viesSubject())->isExists())->toBeTrue();
})->with([
    'explicit VALID' => viesBody(true, 'VALID', 'ACME', 'Milano'),
    'empty userError' => viesBody(true, '', 'ACME', 'Milano'),
    'omitted userError' => '{"isValid":true}',
]);

it('maps an unrecognized non-empty userError to undetermined, never to notExists', function (): void {
    $client = new QueueHttpClient(viesResponse(200, viesBody(false, 'SOME_FUTURE_CODE')));

    $result = makeVies($client, new InMemoryCache())->verify(viesSubject());

    expect($result->isUndetermined())->toBeTrue()
        ->and($result->isNotExists())->toBeFalse();
});

it('maps every VIES userError / failure to undetermined, never to notExists', function (callable $arrange, UndeterminedReason $reason): void {
    /** @var QueueHttpClient $client */
    $client = $arrange();

    $result = makeVies($client, new InMemoryCache())->verify(viesSubject());

    expect($result->isUndetermined())->toBeTrue()
        ->and($result->isNotExists())->toBeFalse()   // the crucial distinction
        ->and($result->reason)->toBe($reason);
})->with([
    'MS_UNAVAILABLE -> serviceUnavailable' => [
        fn () => new QueueHttpClient(viesResponse(200, viesBody(false, 'MS_UNAVAILABLE'))),
        UndeterminedReason::ServiceUnavailable,
    ],
    'TIMEOUT -> timeout' => [
        fn () => new QueueHttpClient(viesResponse(200, viesBody(false, 'TIMEOUT'))),
        UndeterminedReason::Timeout,
    ],
    'MS_MAX_CONCURRENT_REQ -> rateLimited' => [
        fn () => new QueueHttpClient(viesResponse(200, viesBody(false, 'MS_MAX_CONCURRENT_REQ'))),
        UndeterminedReason::RateLimited,
    ],
    'HTTP 429 -> rateLimited' => [
        fn () => new QueueHttpClient(viesResponse(429, '')),
        UndeterminedReason::RateLimited,
    ],
    'HTTP 500 -> serviceUnavailable' => [
        fn () => new QueueHttpClient(viesResponse(500, '')),
        UndeterminedReason::ServiceUnavailable,
    ],
    'transport exception -> transportError' => [
        fn () => new QueueHttpClient(new TransportException('connection refused')),
        UndeterminedReason::TransportError,
    ],
    'non-JSON body -> malformedResponse' => [
        fn () => new QueueHttpClient(viesResponse(200, 'not json at all')),
        UndeterminedReason::MalformedResponse,
    ],
    'JSON without isValid -> malformedResponse' => [
        fn () => new QueueHttpClient(viesResponse(200, '{"foo":1}')),
        UndeterminedReason::MalformedResponse,
    ],
]);

it('builds a GET request to the VIES REST endpoint with the subject inputs', function (): void {
    $client = new QueueHttpClient(viesResponse(200, viesBody(true)));

    makeVies($client, new InMemoryCache())->verify(viesSubject('IT', '70000000011'));

    $request = $client->requests[0];
    expect($request->getMethod())->toBe('GET')
        ->and((string) $request->getUri())->toContain('/rest-api/ms/IT/vat/70000000011')
        ->and($request->getHeaderLine('Accept'))->toBe('application/json');
});

it('caches a definite verdict — a second lookup is served from cache with no HTTP call', function (): void {
    // Only ONE response queued: a second HTTP call would throw.
    $client = new QueueHttpClient(viesResponse(200, viesBody(true, '', 'ACME', 'Milano')));
    $cache = new InMemoryCache();
    $vies = makeVies($client, $cache, 3600);
    $subject = viesSubject();

    $first = $vies->verify($subject);
    $second = $vies->verify($subject);

    expect($first->isExists())->toBeTrue()
        ->and($second->isExists())->toBeTrue()
        ->and($client->calls)->toBe(1)                                   // served from cache
        ->and($cache->ttls[viesCacheKey()] ?? null)->toBe(3600); // TTL honoured
});

it('sanitizes the VIES cache key to PSR-16-safe characters (IE old-style +/*)', function (): void {
    // An IE old-style number can carry `+`/`*` (e.g. "0+12345S"). PSR-16 only
    // guarantees support for [A-Za-z0-9_.] and reserves {}()/\@:, so a strict cache
    // may throw on a `+` in the key. The verifier must escape it.
    $client = new QueueHttpClient(viesResponse(200, viesBody(true)));
    $cache = new InMemoryCache();
    makeVies($client, $cache)->verify(viesSubject('IE', '0+12345S'));

    $keys = array_keys($cache->ttls);

    expect($keys)->toHaveCount(1)
        ->and($keys[0])->not->toContain('+')
        ->and($keys[0])->toMatch('/^[A-Za-z0-9_.]+$/'); // only PSR-16-guaranteed characters
});

it('neither returns nor caches trader PII by default', function (): void {
    // A sole trader's name/address is personal data. By default it must not be
    // persisted to a shared PSR-16 store for the TTL (Privacy and disclosure), and — so the
    // return is deterministic across a miss and a hit — it is not exposed on the
    // returned result either. Both the returned and the cached shape are
    // verdict-only.
    $client = new QueueHttpClient(viesResponse(200, viesBody(true, '', 'JANE DOE SOLE TRADER', 'HOME ADDR 1')));
    $cache = new InMemoryCache();
    $result = makeVies($client, $cache)->verify(viesSubject('IT', '70000000011'));

    $cached = $cache->get(viesCacheKey());

    expect($result->isExists())->toBeTrue()
        ->and($result->trader)->toBeNull()                         // returned: verdict-only
        ->and($cached)->toBeInstanceOf(Stdnum\Verification\ExistenceResult::class)
        ->and($cached->isExists())->toBeTrue()                     // verdict cached
        ->and($cached->trader)->toBeNull();                        // PII not persisted
});

it('caches trader info only when explicitly opted in', function (): void {
    $client = new QueueHttpClient(viesResponse(200, viesBody(true, '', 'JANE DOE SOLE TRADER', 'HOME ADDR 1')));
    $cache = new InMemoryCache();
    $vies = new Vies($client, new Psr17Factory(), $cache, VIES_TEST_SECRET, 3600, cacheTraderInfo: true);

    $vies->verify(viesSubject('IT', '70000000011'));
    $cached = $cache->get(viesCacheKey('IT', '70000000011', cacheTraderInfo: true));

    expect($cached)->toBeInstanceOf(Stdnum\Verification\ExistenceResult::class)
        ->and($cached->trader?->name)->toBe('JANE DOE SOLE TRADER'); // opted in → retained
});

it('never caches an undetermined result — the next lookup hits the network again', function (): void {
    $client = new QueueHttpClient(
        viesResponse(200, viesBody(false, 'MS_UNAVAILABLE')),  // 1st: undetermined
        viesResponse(200, viesBody(true, '', 'ACME', 'Milano')), // 2nd: exists
    );
    $cache = new InMemoryCache();
    $vies = makeVies($client, $cache, 3600);
    $subject = viesSubject();

    $first = $vies->verify($subject);
    $second = $vies->verify($subject);

    expect($first->isUndetermined())->toBeTrue()
        ->and($second->isExists())->toBeTrue()
        ->and($client->calls)->toBe(2)                                  // not served from cache
        ->and($cache->has(viesCacheKey()))->toBeTrue();   // now the exists verdict is cached
});

it('survives a conforming PSR-16 cache that throws on read', function (): void {
    // PSR-16 §2.2 permits a CacheException. Only PSR-18 client exceptions
    // were caught, so a cache outage escaped verify() as an unadvertised
    // exception — the availability of an optimisation decided the availability of
    // the existence service. A read failure must fall through to the live query.
    $client = new QueueHttpClient(viesResponse(200, viesBody(true, 'VALID')));
    $vies = new Vies($client, new Psr17Factory(), new Stdnum\Tests\Vies\Support\ThrowingCache(throwOnGet: true), VIES_TEST_SECRET, 3600);

    $result = $vies->verify(viesSubject());

    expect($result->isExists())->toBeTrue()
        ->and($client->requests)->toHaveCount(1);
});

it('survives a conforming PSR-16 cache that throws on write', function (): void {
    // The service has already produced a truthful answer; a failed cache WRITE
    // must not discard it.
    $client = new QueueHttpClient(viesResponse(200, viesBody(true, 'VALID')));
    $vies = new Vies($client, new Psr17Factory(), new Stdnum\Tests\Vies\Support\ThrowingCache(throwOnSet: true), VIES_TEST_SECRET, 3600);

    $result = $vies->verify(viesSubject());

    expect($result->isExists())->toBeTrue()
        ->and($client->requests)->toHaveCount(1);
});

it('counts every cache read and write failure while still answering from the live service', function (): void {
    // Degrading to a live call when the cache fails is correct; degrading
    // invisibly is not. A fresh response per call: a PSR-7 stream is read once.
    $client = new QueueHttpClient(...array_map(static fn (): ResponseInterface => viesResponse(200, viesBody(true, 'VALID')), range(1, 5)));
    $vies = new Vies($client, new Psr17Factory(), new ThrowingCache(throwOnGet: true, throwOnSet: true), VIES_TEST_SECRET);

    for ($i = 0; $i < 5; $i++) {
        expect($vies->verify(viesSubject('DE', '891132456'))->isExists())->toBeTrue();
    }

    expect($client->calls)->toBe(5)
        ->and($vies->cacheFailures())->toBe(10)          // one read + one write per call
        ->and($vies->cacheReadFailures())->toBe(5)
        ->and($vies->cacheWriteFailures())->toBe(5);
});

it('reports each cache failure to an opted-in onCacheFailure observer with the operation and the cause', function (): void {
    $seen = [];
    $client = new QueueHttpClient(viesResponse(200, viesBody(true, 'VALID')));
    $vies = new Vies(
        $client,
        new Psr17Factory(),
        new ThrowingCache(throwOnGet: true, throwOnSet: true),
        VIES_TEST_SECRET,
        onCacheFailure: function (ViesCacheOperation $op, Throwable $e) use (&$seen): void {
            $seen[] = $op->value.':'.$e->getMessage();
        },
    );

    $vies->verify(viesSubject('DE', '891132456'));

    expect($seen)->toBe(['read:cache down', 'write:cache down']);
});

it('reports a cache write that returns false exactly as one that throws', function (): void {
    // PSR-16 defines the failure signal of set() as its return value -- "True on
    // success and false on failure" -- so a conforming store may fail a write
    // without throwing. Only a throw was counted, so such a store read as healthy
    // while every verification went live. The verdicts are the same either way.
    $observe = static function (CacheInterface $cache): array {
        $seen = [];
        $client = new QueueHttpClient(...array_map(static fn (): ResponseInterface => viesResponse(200, viesBody(true, 'VALID')), range(1, 3)));
        $vies = new Vies(
            $client,
            new Psr17Factory(),
            $cache,
            VIES_TEST_SECRET,
            onCacheFailure: function (ViesCacheOperation $op, Throwable $e) use (&$seen): void {
                $seen[] = $op;
            },
        );

        $verdicts = [];
        for ($i = 0; $i < 3; $i++) {
            $verdicts[] = $vies->verify(viesSubject('DE', '891132456'))->isExists();
        }

        return [$verdicts, $client->calls, $vies->cacheFailures(), $vies->cacheReadFailures(), $vies->cacheWriteFailures(), $seen];
    };

    $refused = $observe(new RefusingCache());

    expect($refused)->toBe($observe(new ThrowingCache(throwOnSet: true)))
        ->and($refused)->toBe([
            [true, true, true],
            3,
            3,
            0,
            3,
            [ViesCacheOperation::Write, ViesCacheOperation::Write, ViesCacheOperation::Write],
        ]);
});

it('hands the observer a cause that names the refused write when set() returns false', function (): void {
    $causes = [];
    $vies = new Vies(
        new QueueHttpClient(viesResponse(200, viesBody(true, 'VALID'))),
        new Psr17Factory(),
        new RefusingCache(),
        VIES_TEST_SECRET,
        onCacheFailure: function (ViesCacheOperation $op, Throwable $e) use (&$causes): void {
            $causes[] = $e;
        },
    );

    $vies->verify(viesSubject('DE', '891132456'));

    expect($causes)->toHaveCount(1)
        ->and($causes[0])->toBeInstanceOf(ViesCacheWriteRefusedException::class)
        ->and($causes[0]->getMessage())->toContain('returned false');
});

it('records no cache failure on the healthy path', function (): void {
    $client = new QueueHttpClient(viesResponse(200, viesBody(true, 'VALID')));
    $vies = new Vies($client, new Psr17Factory(), new InMemoryCache(), VIES_TEST_SECRET);

    $vies->verify(viesSubject('DE', '891132456'));
    $vies->verify(viesSubject('DE', '891132456'));

    expect($client->calls)->toBe(1)
        ->and($vies->cacheFailures())->toBe(0);
});

it('never writes a raw identifier into a cache key', function (): void {
    // Cache keys can appear in logs and backups independently of their values.
    $cache = new InMemoryCache();
    $client = new QueueHttpClient(viesResponse(200, viesBody(true, 'VALID')));
    makeVies($client, $cache)->verify(viesSubject('PT', '000000000'));

    $keys = array_keys($cache->ttls);

    expect($keys)->not->toBeEmpty();
    foreach ($keys as $key) {
        expect($key)->not->toContain('000000000')
            ->and($key)->toMatch('/^stdnum\.vies\.[0-9a-f]{48}$/'); // 12 + 48 = 60 ≤ PSR-16's 64
    }
});

it('derives different keys for the same number under different secrets', function (): void {
    // The digest must be KEYED, not merely hashed: an unsalted SHA-256 of a
    // nine-digit number is reversed by enumerating 10^9 candidates.
    $a = new InMemoryCache();
    $b = new InMemoryCache();

    (new Vies(new QueueHttpClient(viesResponse(200, viesBody(true, 'VALID'))), new Psr17Factory(), $a, 'secret-one'))
        ->verify(viesSubject('PT', '000000000'));
    (new Vies(new QueueHttpClient(viesResponse(200, viesBody(true, 'VALID'))), new Psr17Factory(), $b, 'secret-two'))
        ->verify(viesSubject('PT', '000000000'));

    expect(array_keys($a->ttls))->not->toBe(array_keys($b->ttls));
});

it('refuses an empty cache-key secret', function (): void {
    expect(fn () => new Vies(new QueueHttpClient(), new Psr17Factory(), new InMemoryCache(), ''))
        ->toThrow(function (InvalidArgumentException $error): void {
            expect($error->getMessage())->toContain(
                'non-empty cache-key secret',
                'an unkeyed digest of a nine-digit number',
                'Supply a secret from configuration and keep it OUT of the cache backend.',
            );
        });
});

it('retains a positive result for a one-second policy across country-code case variants', function (): void {
    $cache = new InMemoryCache();
    $client = new QueueHttpClient(viesResponse(200, viesBody(true, 'VALID')));
    $vies = makeVies($client, $cache, ttl: 1);

    expect($vies->verify(viesSubject())->isExists())->toBeTrue()
        ->and($cache->ttls[viesCacheKey(ttl: 1)] ?? null)->toBe(1)
        ->and($vies->verify(viesSubject('it'))->isExists())->toBeTrue()
        ->and($client->calls)->toBe(1);
});

it('exposes only the supplied trader fields on an explicit VALID result', function (?string $name, ?string $address, ?string $expectedName, ?string $expectedAddress): void {
    $client = new QueueHttpClient(viesResponse(200, viesBody(true, 'VALID', $name, $address)));
    $result = makeVies($client, new InMemoryCache(), cacheTraderInfo: true)->verify(viesSubject());

    expect($result->isExists())->toBeTrue()
        ->and($result->trader === null)->toBe($expectedName === null && $expectedAddress === null)
        ->and($result->trader?->name)->toBe($expectedName)
        ->and($result->trader?->address)->toBe($expectedAddress);
})->with([
    'name only' => [' Sample trader ', '  ', 'Sample trader', null],
    'address only' => [' --- ', ' Sample address ', null, 'Sample address'],
    'both withheld' => ['---', '', null, null],
]);

it('does not cache a negative verdict by default', function (): void {
    // A stale `notExists` asserts that a real, newly-registered business
    // does not exist -- and a business is most often looked up precisely when it
    // has just registered. The Commission's own response carries
    // Cache-Control: no-store.
    $cache = new InMemoryCache();
    $client = new QueueHttpClient(
        viesResponse(200, viesBody(false, 'INVALID')),
        viesResponse(200, viesBody(true, 'VALID')),
    );
    $vies = makeVies($client, $cache);

    $first = $vies->verify(viesSubject());

    // Nothing was written for the negative.
    expect($first->isNotExists())->toBeTrue()
        ->and($cache->ttls)->toBeEmpty();

    // So the next lookup asks again, and sees the registration that has since
    // become valid instead of serving a day-old "does not exist".
    $second = $vies->verify(viesSubject());

    expect($second->isExists())->toBeTrue()
        ->and($client->requests)->toHaveCount(2);
});

it('caches a negative verdict when the caller opts in', function (): void {
    $cache = new InMemoryCache();
    $client = new QueueHttpClient(
        viesResponse(200, viesBody(false, 'INVALID')),
        viesResponse(200, viesBody(true, 'VALID')),
    );
    $vies = new Vies(new QueueHttpClient(viesResponse(200, viesBody(false, 'INVALID'))), new Psr17Factory(), $cache, VIES_TEST_SECRET, 3600, negativeTtl: 300);

    $vies->verify(viesSubject());

    expect($cache->ttls[viesCacheKey('IT', '70000000011', negativeTtl: 300)] ?? null)->toBe(300);
});

it('still caches a positive verdict by default', function (): void {
    $cache = new InMemoryCache();
    $client = new QueueHttpClient(viesResponse(200, viesBody(true, 'VALID')));
    makeVies($client, $cache)->verify(viesSubject());

    expect($cache->ttls[viesCacheKey()] ?? null)->toBe(3600);
});
