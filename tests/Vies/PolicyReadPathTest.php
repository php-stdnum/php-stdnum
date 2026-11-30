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
use Stdnum\Tests\Vies\Support\RawFailingCache;
use Stdnum\Tests\Vies\Support\SeededCache;
use Stdnum\Verification\ExistenceResult;
use Stdnum\Verification\ExistenceVerifiable;
use Stdnum\Verification\UndeterminedReason;
use Stdnum\Vies\Vies;

/*
 * The defect class guarded here: a policy applied where a value is PRODUCED (the
 * cache write) but not where it is CONSUMED (the cache read).
 *
 * Every case builds TWO Vies clients over ONE shared in-memory PSR-16 store with
 * the HTTP transport stubbed — the exact deployment PSR-16 injection exists for,
 * and the only configuration in which a write-only policy can leak between
 * components. Zero real network; the trader/VAT values are synthetic.
 *
 * The proofs are written to go RED on the unfixed code: each asserts on the
 * observable a caller can see (an HTTP call count, a returned verdict/shape, a
 * key's length), never on an internal the fix is free to reshape.
 */

const VIES_POLICY_TEST_KEY = 'fixture-cache-policy-key';

function viesPolicyBody(bool $isValid, string $userError = '', ?string $name = null, ?string $address = null): string
{
    return (string) json_encode([
        'isValid' => $isValid,
        'userError' => $userError,
        'name' => $name ?? '---',
        'address' => $address ?? '---',
    ]);
}

function viesPolicyResponse(int $status, string $body): ResponseInterface
{
    $factory = new Psr17Factory();

    return $factory->createResponse($status)->withBody($factory->createStream($body));
}

function viesPolicySubject(string $country = 'IT', string $number = '70000000011'): ExistenceVerifiable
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

function viesWithCachePolicy(
    QueueHttpClient $client,
    CacheInterface $cache,
    int $ttl = 3600,
    bool $cacheTraderInfo = false,
    int $negativeTtl = 0,
): Vies {
    return new Vies($client, new Psr17Factory(), $cache, VIES_POLICY_TEST_KEY, $ttl, $cacheTraderInfo, $negativeTtl);
}

it('a cacheTraderInfo:true client\'s stored PII is not served to a default client sharing the store', function (): void {
    // A (opted in) persists the trader; B (the PII-safe default) must never be
    // handed A's personal data out of the shared cache. The only way B stays
    // clean is a live lookup of its own — i.e. a cache MISS on A's record.
    $cache = new InMemoryCache();
    $subject = viesPolicySubject();

    // A: caches the FULL trader.
    viesWithCachePolicy(new QueueHttpClient(viesPolicyResponse(200, viesPolicyBody(true, 'VALID', 'SYNTHETIC TRADER LTD', 'VIA SINTETICA 1'))), $cache, cacheTraderInfo: true)
        ->verify($subject);

    // B: default (cacheTraderInfo:false). Its OWN live answer carries no trader
    // (masked ---), so the only trader B could ever show is A's leaked one.
    $bClient = new QueueHttpClient(viesPolicyResponse(200, viesPolicyBody(true, 'VALID')));
    $bResult = viesWithCachePolicy($bClient, $cache)->verify($subject);

    expect($bResult->trader)->toBeNull()          // B is never served A's PII
        ->and($bClient->calls)->toBe(1);          // because it missed and looked up itself
});

it('a negativeTtl>0 client\'s cached NotExists is not served to a default (negativeTtl:0) client', function (): void {
    // The default declines to cache negatives precisely so a real,
    // newly-registered business is not denied by a stale "does not exist". A
    // client that opts into caching negatives must not impose that on the default
    // client through a shared store.
    $cache = new InMemoryCache();
    $subject = viesPolicySubject();

    // C: opts into caching negatives, and caches a NotExists.
    viesWithCachePolicy(new QueueHttpClient(viesPolicyResponse(200, viesPolicyBody(false, 'INVALID'))), $cache, negativeTtl: 3600)
        ->verify($subject);

    // D: the default. A live call would find the (now valid) registration.
    $dClient = new QueueHttpClient(viesPolicyResponse(200, viesPolicyBody(true, 'VALID')));
    $dResult = viesWithCachePolicy($dClient, $cache)->verify($subject);

    expect($dResult->isExists())->toBeTrue()      // D gets its own live answer, not C's stale negative
        ->and($dClient->calls)->toBe(1);
});

it('a long-ttl client\'s record is not served to a short-ttl client, which keeps its own lifetime', function (): void {
    // The cached lifetime is a property of the WRITER. A reader configured with a
    // different ttl cannot inherit the writer's, and must not silently read an
    // entry aged under a policy it never chose.
    $cache = new InMemoryCache();
    $subject = viesPolicySubject();

    // E: writes with a one-year ttl.
    viesWithCachePolicy(new QueueHttpClient(viesPolicyResponse(200, viesPolicyBody(true, 'VALID'))), $cache, ttl: 31_536_000)
        ->verify($subject);

    // F: a 60-second ttl. It must not be served E's year-old-capable entry.
    $fClient = new QueueHttpClient(viesPolicyResponse(200, viesPolicyBody(true, 'VALID')));
    viesWithCachePolicy($fClient, $cache, ttl: 60)->verify($subject);

    expect($fClient->calls)->toBe(1)              // F missed E's record and looked up itself
        ->and($cache->ttls)->toHaveCount(2);      // and stored under its own lifetime
});

it('the VIES cache key stays within the PSR-16 guaranteed key length and alphabet', function (): void {
    // PSR-16 §1.1.1 guarantees support only for keys of up to 64 characters over
    // [A-Za-z0-9_.]. A 76-char key is rejected by a strict store (nothing caches,
    // every call goes live) or silently truncated (two numbers collide on one
    // record — a wrong answer).
    $cache = new InMemoryCache();
    viesWithCachePolicy(new QueueHttpClient(viesPolicyResponse(200, viesPolicyBody(true, 'VALID'))), $cache)->verify(viesPolicySubject());

    $key = array_keys($cache->ttls)[0] ?? '';

    expect(strlen($key))->toBeLessThanOrEqual(64)
        ->and($key)->toMatch('/^[A-Za-z0-9_.]+$/');   // subsumes the reserved-char clause {}()/\@:
});

it('a pre-seeded undetermined entry is ignored, not served — the number is re-fetched', function (): void {
    // The write path never caches an `undetermined` result: "it must be retried".
    // The read path must enforce the SAME invariant on what it retrieves, or a
    // store that hands back an undetermined entry (pre-seeded, hostile, or a
    // legacy backend) is served a result the writer would never have stored —
    // "must be retried" honoured with zero retries.
    $client = new QueueHttpClient(viesPolicyResponse(200, viesPolicyBody(true, 'VALID')));
    $cache = new SeededCache(ExistenceResult::undetermined(UndeterminedReason::Timeout));

    $result = viesWithCachePolicy($client, $cache)->verify(viesPolicySubject());

    expect($result->isExists())->toBeTrue()      // the seeded undetermined was NOT served
        ->and($result->isUndetermined())->toBeFalse()
        ->and($client->calls)->toBe(1);          // a live retry happened
});

it('verify() returns the same trader shape on a cache miss and a cache hit (default policy)', function (): void {
    // With one input and one configuration, the trader a caller sees must not
    // depend on whether the call hit or missed the cache. Under the default
    // (PII-safe) policy that shape is "no trader", on BOTH the miss and the hit.
    $client = new QueueHttpClient(viesPolicyResponse(200, viesPolicyBody(true, 'VALID', 'SYNTHETIC TRADER LTD', 'VIA SINTETICA 1')));
    $vies = viesWithCachePolicy($client, new InMemoryCache());
    $subject = viesPolicySubject();

    $miss = $vies->verify($subject);
    $hit = $vies->verify($subject);

    expect($miss->trader)->toEqual($hit->trader)  // deterministic across hit/miss
        ->and($miss->trader)->toBeNull()          // and PII is not exposed by default
        ->and($client->calls)->toBe(1);
});

it('verify() carries the trader on both miss and hit when cacheTraderInfo is opted in', function (): void {
    $client = new QueueHttpClient(viesPolicyResponse(200, viesPolicyBody(true, 'VALID', 'SYNTHETIC TRADER LTD', 'VIA SINTETICA 1')));
    $vies = viesWithCachePolicy($client, new InMemoryCache(), cacheTraderInfo: true);
    $subject = viesPolicySubject();

    $miss = $vies->verify($subject);
    $hit = $vies->verify($subject);

    expect($miss->trader?->name)->toBe('SYNTHETIC TRADER LTD')
        ->and($hit->trader?->name)->toBe('SYNTHETIC TRADER LTD')  // same shape, from the cache
        ->and($client->calls)->toBe(1);
});

it('a non-CacheException store failure on read still degrades to a live answer', function (): void {
    // A raw Redis/Predis driver throws a plain RuntimeException, not a PSR-16
    // CacheException. Catching only CacheException let it escape verify() and made
    // the availability of an optimisation decide the service's availability.
    $client = new QueueHttpClient(viesPolicyResponse(200, viesPolicyBody(true, 'VALID')));

    $vies = viesWithCachePolicy($client, new RawFailingCache(throwOnGet: true));
    $result = $vies->verify(viesPolicySubject());

    expect($result->isExists())->toBeTrue()   // read failure fell through to a live query
        ->and($client->calls)->toBe(1)
        ->and($vies->cacheReadFailures())->toBe(1)    // and the degradation is counted
        ->and($vies->cacheWriteFailures())->toBe(0);
});

it('a non-CacheException store failure on write does not discard a truthful answer', function (): void {
    // The live answer already exists; a failed write must not throw it away.
    $client = new QueueHttpClient(viesPolicyResponse(200, viesPolicyBody(true, 'VALID')));

    $vies = viesWithCachePolicy($client, new RawFailingCache(throwOnSet: true));
    $result = $vies->verify(viesPolicySubject());

    expect($result->isExists())->toBeTrue()
        ->and($client->calls)->toBe(1)
        ->and($vies->cacheReadFailures())->toBe(0)
        ->and($vies->cacheWriteFailures())->toBe(1);
});

it('a constructed verifier does not leak the cache-key secret through a dump', function (): void {
    // #[SensitiveParameter] redacts the secret in a STACK TRACE — where it is
    // received — but not where it is RETAINED. A raw string property is emitted
    // verbatim by print_r / var_export, so any container debug page or
    // dump-on-exception handler re-exposes the secret that pseudonymises every
    // cache key.
    $secret = 'S3CR3T-DO-NOT-LOG';
    $vies = new Vies(new QueueHttpClient(), new Psr17Factory(), new InMemoryCache(), $secret, 3600);

    expect(print_r($vies, true))->not->toContain($secret)
        ->and(var_export($vies, true))->not->toContain($secret);
});

it('two clients differing only in policy occupy two namespaces, not one shared record', function (): void {
    // A change of policy reads a DIFFERENT key, so anything written
    // under the old policy is namespaced away — the only invalidation this class
    // needs. Under the unfixed key the second write overwrites the first and one
    // record serves both policies.
    $cache = new InMemoryCache();
    $subject = viesPolicySubject();

    viesWithCachePolicy(new QueueHttpClient(viesPolicyResponse(200, viesPolicyBody(true, 'VALID'))), $cache, ttl: 3600)->verify($subject);
    viesWithCachePolicy(new QueueHttpClient(viesPolicyResponse(200, viesPolicyBody(true, 'VALID'))), $cache, ttl: 60)->verify($subject);

    expect($cache->ttls)->toHaveCount(2);
});
