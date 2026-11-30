<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Vies\Support;

use DateInterval;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;

/**
 * A PSR-16 cache that fails with a **plain** `RuntimeException` — the shape a raw
 * Redis/Predis driver throws when a connection drops, which does NOT implement
 * `Psr\SimpleCache\CacheException`.
 *
 * PSR-16 requires a library's own errors to implement `CacheException`, but a
 * thin adapter over a native driver routinely lets the driver's own exception
 * through. A verifier that caught only `CacheException` let this escape and
 * turned a cache outage into a service outage. The cache is an
 * optimisation; its failure must degrade to a live call, never fail the service.
 */
final class RawFailingCache implements CacheInterface
{
    /** @var array<string, mixed> */
    private array $entries = [];

    public function __construct(
        private readonly bool $throwOnGet = false,
        private readonly bool $throwOnSet = false,
    ) {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if ($this->throwOnGet) {
            throw new RuntimeException('raw driver: connection reset by peer');
        }

        return $this->entries[$key] ?? $default;
    }

    public function set(string $key, mixed $value, int|DateInterval|null $ttl = null): bool
    {
        if ($this->throwOnSet) {
            throw new RuntimeException('raw driver: connection reset by peer');
        }

        $this->entries[$key] = $value;

        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->entries[$key]);

        return true;
    }

    public function clear(): bool
    {
        $this->entries = [];

        return true;
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->get($key, $default);
        }

        return $out;
    }

    public function setMultiple(iterable $values, int|DateInterval|null $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set((string) $key, $value, $ttl);
        }

        return true;
    }

    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    public function has(string $key): bool
    {
        return isset($this->entries[$key]);
    }
}
