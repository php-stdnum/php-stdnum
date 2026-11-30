<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Reality;

use RuntimeException;

/**
 * Minimal dev-only HTTP transport for the reality gate.
 *
 * Deliberately dependency-free (the package ships zero runtime dependencies and
 * this must not change that): ext-curl only, no PSR-18 client, no Composer
 * additions. It is never autoloaded by the library — only by the
 * network-dependent `reality-live` suite and `bin/reality-check`.
 *
 * Two behaviours matter for a gate that talks to public authorities:
 *
 *   - **Politeness.** Authorities rate-limit and some (VMI's `data.gov.lt`) are
 *     intermittently unavailable. Requests are throttled, retried with backoff,
 *     and a transport failure is reported as *indeterminate*, never as a pass.
 *   - **Reproducibility.** Successful bodies are cached on disk (gitignored) so
 *     a re-run costs nothing and an investigation can re-read exactly what the
 *     authority returned.
 *
 * A failed fetch must never be silently treated as agreement — see
 * {@see RealityVerdict::Indeterminate}.
 */
final class RealityHttp
{
    private const USER_AGENT = 'php-stdnum reality-gate (+https://github.com/php-stdnum/php-stdnum)';

    /**
     * How stale a cached body may be and still count as "live", stated once.
     *
     * Apply the caller’s maximum age consistently to successful cached responses.
     */
    public const LIVE_MAX_AGE_SECONDS = 3600;

    private float $lastRequestAt = 0.0;

    /** How many responses this instance served from disk rather than the network. */
    private int $servedFromCache = 0;

    /**
     * How many responses this instance actually got back from the network.
     *
     * Count successful network reads separately from cache hits and failed attempts.
     */
    private int $fetched = 0;

    /** How many requests came back with nothing usable within the retry budget. */
    private int $unreachable = 0;

    /**
     * A one-line freshness report, so a caller can say what its run actually did
     * rather than assert it was live.
     */
    public function freshness(): string
    {
        return sprintf(
            '%d fetched, %d served from cache, %d unreachable',
            $this->fetched,
            $this->servedFromCache,
            $this->unreachable,
        );
    }

    public function __construct(
        private readonly string $cacheDir,
        private readonly float $minIntervalSeconds = 0.35,
        private readonly int $timeoutSeconds = 30,
        private readonly int $attempts = 3,
    ) {
        if (! is_dir($this->cacheDir) && ! mkdir($this->cacheDir, 0o775, true) && ! is_dir($this->cacheDir)) {
            throw new RuntimeException(sprintf('Unable to create reality cache directory: %s', $this->cacheDir));
        }
    }

    /**
     * GET a URL, returning the body, or null when the endpoint could not be
     * reached within the retry budget.
     *
     * A null return means *indeterminate*, not *absent*: callers must not treat
     * it as evidence either way.
     */
    public function get(string $url, bool $useCache = true, ?int $maxAgeSeconds = null): ?string
    {
        $cacheFile = $this->cacheDir.'/'.hash('sha256', $url).'.body';
        if ($useCache && is_file($cacheFile)) {
            // A cache with no TTL made `--live` a potential replay of an
            // arbitrarily old body: the whole 27-country "live" run completed in
            // ~0.1s off disk without contacting a single register.
            // Callers that mean "live" now pass a max age; the default keeps the
            // reproducible-replay behaviour for everything else.
            $age = time() - (int) filemtime($cacheFile);
            $fresh = $maxAgeSeconds === null || $age <= $maxAgeSeconds;

            if ($fresh) {
                $cached = file_get_contents($cacheFile);
                if ($cached !== false) {
                    $this->servedFromCache++;

                    return $cached;
                }
            }
        }

        $lastStatus = 0;
        for ($attempt = 1; $attempt <= $this->attempts; $attempt++) {
            $this->throttle();

            $handle = curl_init($url);
            if ($handle === false) {
                throw new RuntimeException('Unable to initialise curl.');
            }

            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_TIMEOUT => $this->timeoutSeconds,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_USERAGENT => self::USER_AGENT,
                CURLOPT_HTTPHEADER => ['Accept: */*'],
            ]);

            $body = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

            if (is_string($body) && $status >= 200 && $status < 300) {
                // `useCache: false` means this body must not go to disk either.
                // VmiRegister passes it because the Lithuanian taxpayer register
                // it reads carries twelve-digit codes that may belong to natural
                // persons; the write was unconditional, so the whole register
                // body was persisted anyway, in a directory the caller had
                // explicitly opted out of.
                if ($useCache) {
                    file_put_contents($cacheFile, $body);
                }

                $this->fetched++;

                return $body;
            }

            $lastStatus = $status;

            // 4xx other than 429 is a definitive answer from the origin; retrying
            // will not change it.
            if ($status >= 400 && $status < 500 && $status !== 429) {
                $this->unreachable++;

                return null;
            }

            if ($attempt < $this->attempts) {
                usleep((int) (250_000 * 2 ** $attempt));
            }
        }

        unset($lastStatus);

        $this->unreachable++;

        return null;
    }

    private function throttle(): void
    {
        $elapsed = microtime(true) - $this->lastRequestAt;
        if ($this->lastRequestAt > 0.0 && $elapsed < $this->minIntervalSeconds) {
            usleep((int) (($this->minIntervalSeconds - $elapsed) * 1_000_000));
        }

        $this->lastRequestAt = microtime(true);
    }

    public static function defaultCacheDir(): string
    {
        return dirname(__DIR__, 2).'/build/reality-cache';
    }
}
