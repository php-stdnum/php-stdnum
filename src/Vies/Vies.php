<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Vies;

use InvalidArgumentException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\SimpleCache\CacheInterface;
use SensitiveParameter;
use SensitiveParameterValue;
use Stdnum\Verification\ExistenceResult;
use Stdnum\Verification\ExistenceVerifiable;
use Stdnum\Verification\TraderInfo;
use Stdnum\Verification\UndeterminedReason;

/**
 * Existence verification against the EU VIES service — the impure counterpart to
 * the pure offline validators.
 *
 * Offline validation establishes the *necessary* conditions (each national
 * validator's structure and check rules); VIES establishes *existence*. The two are
 * separate concerns, so this verifier lives outside the value object, depends on
 * {@see ExistenceVerifiable} (not on any concrete number), and does all I/O behind
 * injected PSR abstractions — PSR-18 client, PSR-17 request factory, PSR-16 cache —
 * so it is fully testable with a mocked client. It serves every implementer: the 27
 * national VAT types and {@see \Stdnum\EU\Vat}.
 *
 * The HTTP + parse layer is deliberately thin: the current VIES REST API is a
 * `GET .../rest-api/ms/{country}/vat/{number}` returning a JSON body with an
 * `isValid` boolean and a `userError` code. This is the endpoint the VIES web app
 * itself uses; the EC's *contracted* interface is the SOAP service, so this REST
 * path carries **no formal change-notice guarantee**. The offline test in
 * tests/Vies/ViesTest.php checks how this client interprets a captured negative
 * REST response. See docs/guide/online-verification.md for transport and outcomes.
 * The `userError` code carries the verdict:
 * `INVALID` is a completed **cross-border negative** (VIES: *invalid for
 * cross-border transactions within the EU* → `notExists`; **not** "no such entity"
 * — a domestically-registered-only trader lands here), `VALID` a completed
 * positive, and an operational code (member state down, timeout, rate limit,
 * blocked, bad input) means the check never reached a verdict → `undetermined`,
 * never `notExists`. A contradictory, wrong-typed, or untagged-negative body is
 * malformed `undetermined` — a number is declared absent only on the explicit
 * `INVALID` code, never inferred from a bare `isValid:false` (see {@see interpret()}).
 */
final class Vies
{
    private const ENDPOINT = 'https://ec.europa.eu/taxation_customs/vies/rest-api/ms/%s/vat/%s';

    /**
     * One day, for a POSITIVE verdict. A registration that exists rarely stops
     * existing within a day, and a stale `exists` is the benign direction: it
     * says a real trader is real.
     */
    private const DEFAULT_TTL = 86400;

    /**
     * Negative verdicts are **not cached by default**.
     *
     * The two signs are not symmetric. A stale `notExists` asserts that a real,
     * newly-registered business does not exist — and a business is most likely
     * to be looked up precisely when it has just registered, which is exactly
     * when the cached negative is wrong. Onboarding and invoicing flows then
     * refuse a legitimate counterparty for up to the TTL.
     *
     * The Commission's own REST response carries `Cache-Control: no-store`
     * (observed 2026-07-14 and re-observed since). This library's cache is
     * application-derived rather than a transparent HTTP cache, so that header
     * does not bind it under RFC 9111 — but it is the origin stating plainly how
     * fresh it considers its answers, and defaulting to store them for a day
     * against that advice is not a default worth having.
     *
     * Pass `negativeTtl:` explicitly to opt back in.
     */
    private const DEFAULT_NEGATIVE_TTL = 0;

    /**
     * The most of a VIES response body this verifier will read into memory.
     *
     * Cap the body before decoding JSON. An over-limit response yields Undetermined.
     */
    private const MAX_RESPONSE_BYTES = 65536;

    /**
     * @param bool $cacheTraderInfo Expose **and** persist the trader name/address.
     *                              Defaults to **false**: a sole trader's
     *                              name/address is personal data, so by default the
     *                              trader is neither returned nor cached and
     *                              {@see verify()} yields only the existence verdict
     *                              — the same shape on a cache miss and a cache hit
     *                              (docs/development/architecture.md#privacy-and-disclosure). Set true to have the trader both
     *                              returned and cached; do so only with a cache
     *                              whose retention you control.
     */
    /**
     * The key-derivation secret, wrapped so it is redacted where it is
     * **retained**, not only where it is received. `#[SensitiveParameter]` keeps
     * the raw argument out of stack traces, but a plain readonly string property
     * is still emitted verbatim by `print_r`, `var_export` and a serializer —
     * re-exposing it through any container debug page or dump-on-exception
     * handler. {@see SensitiveParameterValue} redacts it in all of those
     * while `getValue()` still yields it for the digest.
     */
    private readonly SensitiveParameterValue $cacheKeySecret;

    /**
     * Cache failures seen by this instance, per operation (docs/development/architecture.md#vat-and-online-verification).
     *
     * Read failures fall back to a live request. Write failures preserve the
     * completed verdict. These counters expose both kinds of cache failure.
     *
     * @var array<value-of<ViesCacheOperation>, int>
     */
    private array $cacheFailures = ['read' => 0, 'write' => 0];

    /**
     * @param ?\Closure(ViesCacheOperation, \Throwable): void $onCacheFailure Optional push
     *        observer, invoked once per swallowed cache failure with the operation and its
     *        cause — the store's own exception, or a {@see ViesCacheWriteRefusedException}
     *        when `set()` returned `false`. A PSR-3 logger adapts in one line without this library depending on
     *        `psr/log` (Portability and shared primitives, zero runtime dependencies):
     *        `onCacheFailure: fn ($op, $e) => $logger->warning('VIES cache '.$op->value.' failed', ['exception' => $e])`.
     *        It must not throw — see {@see recordCacheFailure()}.
     */
    public function __construct(
        private readonly ClientInterface $httpClient,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly CacheInterface $cache,
        #[SensitiveParameter]
        string $cacheKeySecret,
        private readonly int $ttl = self::DEFAULT_TTL,
        private readonly bool $cacheTraderInfo = false,
        private readonly int $negativeTtl = self::DEFAULT_NEGATIVE_TTL,
        private readonly ?\Closure $onCacheFailure = null,
    ) {
        if ($cacheKeySecret === '') {
            throw new InvalidArgumentException(
                'Vies requires a non-empty cache-key secret: the cache key is derived from a VAT number, '
                .'which is a personal identifier for a sole trader, and an unkeyed digest of a nine-digit '
                .'number is recovered by brute force in seconds. Supply a secret from configuration and '
                .'keep it OUT of the cache backend.'
            );
        }

        $this->cacheKeySecret = new SensitiveParameterValue($cacheKeySecret);
    }

    /**
     * Ask VIES whether the subject's number is valid for cross-border transactions
     * within the EU. That is VIES's question, not whether the number was ever
     * issued: a trader registered only domestically gets `notExists`.
     *
     * A positive verdict is cached for `ttl` (default one day). A negative is cached
     * only when `negativeTtl` is positive (default 0: not cached). An `undetermined`
     * result is **never** cached — it must be retried.
     *
     * **Deterministic trader exposure:** the trader details a caller sees are
     * governed solely by `cacheTraderInfo` and are identical on a cache miss and a
     * cache hit. By default (`cacheTraderInfo: false`) a sole
     * trader's name/address (personal data) is neither returned nor persisted, so
     * `verify()` yields only the existence verdict; passing `cacheTraderInfo: true`
     * both returns and caches the trader.
     */
    public function verify(#[\SensitiveParameter] ExistenceVerifiable $subject): ExistenceResult
    {
        $country = $subject->existenceCountryCode();
        $number = $subject->existenceNationalNumber();
        $key = $this->cacheKey($country, $number);

        // A cache outage — a dropped Redis connection, a full disk — is not
        // `exists`, `notExists` or `undetermined`, and it must not escape this
        // method as a fourth, unadvertised outcome: the availability of an
        // *optimisation* must never decide the availability of the service it
        // optimises. PSR-16 §2.2 permits a conforming cache to signal this
        // with a `CacheException`, but it does not *require* every store failure
        // to be one — a thin adapter over a raw Redis/Predis driver lets the
        // driver's own plain `RuntimeException` through. So the guard catches
        // **any** store failure, not only `CacheException`.
        //
        // Read and write are guarded separately because they fail differently. A
        // failed read means we simply do not have a cached answer, so fall
        // through to the live query. A failed write happens *after* a truthful
        // answer exists, so it must not discard it.
        try {
            $cached = $this->cache->get($key);
            // The write path never caches an `undetermined` result — "it must be
            // retried" (see below). The read path enforces the SAME invariant on
            // what it retrieves: an `undetermined` entry is one the writer would
            // never have stored, so a store that returns one (pre-seeded, hostile
            // or a legacy backend) is ignored and the number is re-fetched, never
            // served with zero retries.
            if ($cached instanceof ExistenceResult && ! $cached->isUndetermined()) {
                return $cached;
            }
        } catch (\Throwable $e) {
            // No cached answer available; the live query below is the answer.
            // Recorded, not swallowed: this is the expensive half — every
            // verification becomes a live VIES call, and VIES rate-limits.
            $this->recordCacheFailure(ViesCacheOperation::Read, $e);
        }

        $result = $this->lookup($country, $number);

        // The trader details a caller sees are governed solely by
        // `cacheTraderInfo`, never by whether this call hit or missed the cache.
        // Compute the caller-facing shape ONCE and both persist and return THAT,
        // so a miss and a later hit are byte-identical. By default trader
        // PII is neither returned nor persisted; opting in returns and caches it.
        $exposed = $this->cacheTraderInfo ? $result : $result->withoutTrader();

        // An `undetermined` result is never cached — it must be retried. A
        // negative is cached only if the caller opted in.
        $lifetime = $result->isNotExists() ? $this->negativeTtl : $this->ttl;

        if (! $result->isUndetermined() && $lifetime > 0) {
            try {
                // PSR-16 defines set()'s failure signal as its return value ("True
                // on success and false on failure"), so a conforming store may fail
                // a write without throwing. It is the same failure, reported the
                // same way.
                if ($this->cache->set($key, $exposed, $lifetime) === false) {
                    throw new ViesCacheWriteRefusedException();
                }
            } catch (\Throwable $e) {
                // Un-cached, not un-answered: the verdict below is still correct,
                // it will just cost a live lookup next time. Recorded so that
                // "next time" is a fact a consumer can see rather than infer.
                $this->recordCacheFailure(ViesCacheOperation::Write, $e);
            }
        }

        return $exposed;
    }

    /**
     * How many cache failures this instance has swallowed, in total.
     *
     * Zero on a healthy store. Anything else means the cache is not doing its job
     * and every affected verification cost a live VIES call — correct, but at a
     * price the caller is paying without being told (docs/development/architecture.md#vat-and-online-verification).
     */
    public function cacheFailures(): int
    {
        return $this->cacheFailures['read'] + $this->cacheFailures['write'];
    }

    /** Failed `get()` calls: each one cost a live VIES lookup that a warm cache would have served. */
    public function cacheReadFailures(): int
    {
        return $this->cacheFailures['read'];
    }

    /** Failed `set()` calls, thrown or returned as `false`: each one is a correct verdict that was not retained. */
    public function cacheWriteFailures(): int
    {
        return $this->cacheFailures['write'];
    }

    /**
     * Record a swallowed cache failure and notify an opted-in observer.
     *
     * The observer is invoked inside its own guard for the same reason the cache
     * is: an *optimisation* — and reporting on one — must never decide the
     * availability of the service it optimises. A logger that throws
     * because its own disk is full must not turn a truthful `exists` into an
     * exception. The counter is incremented first, so it is accurate even when
     * the observer is the thing that failed.
     */
    private function recordCacheFailure(ViesCacheOperation $operation, #[\SensitiveParameter] \Throwable $cause): void
    {
        $this->cacheFailures[$operation->value]++;

        if ($this->onCacheFailure === null) {
            return;
        }

        try {
            ($this->onCacheFailure)($operation, $cause);
        } catch (\Throwable) {
            // Deliberately empty, and the ONE place in this class where that is
            // right: there is no further channel to report a failure of the
            // reporting channel, and the counter above already holds the fact.
        }
    }

    private function lookup(#[\SensitiveParameter] string $country, #[\SensitiveParameter] string $number): ExistenceResult
    {
        $uri = sprintf(self::ENDPOINT, rawurlencode($country), rawurlencode($number));
        $request = $this->requestFactory->createRequest('GET', $uri)
            ->withHeader('Accept', 'application/json');

        try {
            $response = $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface) {
            return ExistenceResult::undetermined(UndeterminedReason::TransportError);
        }

        $status = $response->getStatusCode();
        if ($status === 429) {
            return ExistenceResult::undetermined(UndeterminedReason::RateLimited);
        }
        if ($status !== 200) {
            return ExistenceResult::undetermined(UndeterminedReason::ServiceUnavailable);
        }

        try {
            $body = self::readBounded($response->getBody());
        } catch (\RuntimeException) {
            // A PSR-7 body may read from the network after the response headers arrived.
            return ExistenceResult::undetermined(UndeterminedReason::TransportError);
        }
        if ($body === null) {
            // An incomplete or oversized body cannot establish a definitive verdict.
            return ExistenceResult::undetermined(UndeterminedReason::MalformedResponse);
        }

        return self::interpret($body);
    }

    /**
     * Read a complete response body up to {@see MAX_RESPONSE_BYTES}, or return
     * null. A body advertising an over-limit size is rejected without reading it;
     * a body that lies about (or omits) its size, or streams without end, is read
     * in bounded chunks so it still cannot force an unbounded allocation.
     */
    private static function readBounded(#[\SensitiveParameter] StreamInterface $body): ?string
    {
        $size = $body->getSize();
        if ($size !== null && $size > self::MAX_RESPONSE_BYTES) {
            return null;
        }

        if ($body->isSeekable()) {
            $body->rewind();
        }

        $raw = '';
        while (! $body->eof() && strlen($raw) <= self::MAX_RESPONSE_BYTES) {
            $chunk = $body->read(8192);
            if ($chunk === '') {
                break; // A stream can stall before EOF. Do not spin waiting for bytes.
            }
            $raw .= $chunk;
        }

        return strlen($raw) <= self::MAX_RESPONSE_BYTES && $body->eof() ? $raw : null;
    }

    /**
     * Classify a 200-OK VIES REST body into the existence ternary, per the
     * official response matrix (userError vocabulary from the EC translations
     * endpoint; live REST shape confirmed 2026-07-13):
     *
     *   - `INVALID`  → a completed negative → `notExists`
     *     ("No, invalid VAT number for cross border transactions within the EU").
     *   - `VALID`    → a completed positive → `exists`.
     *   - a known failure code (member down, timeout, rate limit, blocked, bad
     *     input) → `undetermined`: the check never reached an existence verdict.
     *   - a `userError` that contradicts `isValid`, is present but not a string,
     *     or an `isValid:false` with no explicit `INVALID` tag → malformed
     *     `undetermined`: a negative is asserted only via the explicit `INVALID`
     *     code, never inferred from a bare `isValid:false`.
     *   - any other non-empty code → `undetermined`, never `notExists`.
     */
    private static function interpret(#[\SensitiveParameter] string $body): ExistenceResult
    {
        /** @var mixed $data */
        $data = json_decode($body, true);
        if (! is_array($data) || ! isset($data['isValid']) || ! is_bool($data['isValid'])) {
            return ExistenceResult::undetermined(UndeterminedReason::MalformedResponse);
        }
        $isValid = $data['isValid'];

        // An explicitly supplied userError must be a string.
        if (array_key_exists('userError', $data) && ! is_string($data['userError'])) {
            return ExistenceResult::undetermined(UndeterminedReason::MalformedResponse);
        }
        $userError = is_string($data['userError'] ?? null) ? $data['userError'] : '';

        // A known failure code means the check never reached an existence verdict.
        $failure = self::classifyFailure($userError);
        if ($failure !== null) {
            return ExistenceResult::undetermined($failure);
        }

        return match ($userError) {
            'INVALID' => $isValid
                ? ExistenceResult::undetermined(UndeterminedReason::MalformedResponse)   // INVALID + isValid:true → contradiction
                : ExistenceResult::notExists(),
            'VALID' => $isValid
                ? ExistenceResult::exists(self::traderInfo($data['name'] ?? null, $data['address'] ?? null))
                : ExistenceResult::undetermined(UndeterminedReason::MalformedResponse),   // VALID + isValid:false → contradiction
            '' => $isValid
                // A positive is trusted from `isValid` whether tagged VALID or left empty.
                ? ExistenceResult::exists(self::traderInfo($data['name'] ?? null, $data['address'] ?? null))
                // A bare `isValid:false` is not the service's real negative shape
                // (that is the explicit `INVALID` code) — do not declare absence.
                : ExistenceResult::undetermined(UndeterminedReason::MalformedResponse),
            // Any other non-empty code is unrecognized — undetermined, never absent.
            default => ExistenceResult::undetermined(UndeterminedReason::ServiceUnavailable),
        };
    }

    /**
     * Map a known VIES failure `userError` to its undetermined reason, or null
     * when the code is not a failure (`VALID` / `INVALID` / empty / unknown) and
     * so must be interpreted as a completed verdict by {@see interpret()}. Codes
     * are the official set from the EC translations endpoint.
     */
    private static function classifyFailure(string $userError): ?UndeterminedReason
    {
        return match ($userError) {
            'TIMEOUT' => UndeterminedReason::Timeout,
            'MS_MAX_CONCURRENT_REQ', 'MS_MAX_CONCURRENT_REQ_TIME',
            'GLOBAL_MAX_CONCURRENT_REQ', 'GLOBAL_MAX_CONCURRENT_REQ_TIME',
            'SERVER_BUSY' => UndeterminedReason::RateLimited,
            'MS_UNAVAILABLE', 'SERVICE_UNAVAILABLE', 'VAT_BLOCKED', 'IP_BLOCKED',
            'INVALID_INPUT', 'INVALID_REQUESTER_INFO', 'INVALID_REQUESTER_MS',
            'INVALID_REQUESTER_VAT_NUMBER' => UndeterminedReason::ServiceUnavailable,
            default => null,
        };
    }

    private static function traderInfo(mixed $name, mixed $address): ?TraderInfo
    {
        $cleanName = self::cleanField($name);
        $cleanAddress = self::cleanField($address);

        return ($cleanName === null && $cleanAddress === null)
            ? null
            : new TraderInfo($cleanName, $cleanAddress);
    }

    private static function cleanField(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        // VIES masks unavailable fields with dashes.
        return ($value === '' || $value === '---') ? null : $value;
    }

    /**
     * An opaque, keyed digest of the country, number **and retention policy**.
     *
     * Cache keys can appear in monitoring and backups. Key the digest with a
     * secret held outside the cache to protect identifiers with small input domains.
     *
     * **The policy is part of the key.** `ttl`, `negativeTtl` and
     * `cacheTraderInfo` each govern *what*, *whether* or *how long* a value is
     * stored, so two verifiers whose policies differ persist different things
     * under the same input and must not share a record. Folding the policy into
     * the keyed digest namespaces each policy apart by construction: a cache hit
     * can only originate from a verifier with an identical policy, and a policy
     * change reads a fresh namespace — the only invalidation this class needs,
     * since it never mutates a live entry.
     *
     * The digest is hex, so it satisfies PSR-16's guaranteed key alphabet
     * `[A-Za-z0-9_.]` for free, and is truncated to 48 characters so the whole
     * key is `12 + 48 = 60`, within PSR-16's guaranteed 64-character length
     * (§1.1.1). The full 64-hex digest made a 76-char key that a strict store
     * rejects or silently truncates into a collision. 48 hex = 192 bits
     * stays comfortably collision-resistant over the joint (policy, identifier)
     * domain. The previous `safeKeySegment()` escaper existed because raw
     * national numbers can carry `+`/`*` (an Irish old-style number) and PSR-16
     * reserves `{}()/\@:`; hashing removes that problem along with the privacy
     * one, so the escaper is gone.
     *
     * **A pseudonymised key is still personal data.** It is reversible by
     * anyone with the secret and linkable across records without it, so it
     * remains in scope for GDPR and for the consumer's retention policy — see
     * Vat and online verification.
     */
    private function cacheKey(#[\SensitiveParameter] string $country, #[\SensitiveParameter] string $number): string
    {
        $policyTag = 'ttl='.$this->ttl.';neg='.$this->negativeTtl.';trader='.($this->cacheTraderInfo ? '1' : '0');

        /** @var string $secret The SPV only ever wraps the non-empty string ctor arg. */
        $secret = $this->cacheKeySecret->getValue();

        $digest = substr(
            hash_hmac('sha256', $policyTag.'|'.strtoupper($country).'.'.$number, $secret),
            0,
            48
        );

        return 'stdnum.vies.'.$digest;
    }

}
