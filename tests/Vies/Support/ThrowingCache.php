<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Vies\Support;

use DateInterval;
use Psr\SimpleCache\CacheException;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;

/**
 * A **standards-conforming** PSR-16 cache that fails.
 *
 * PSR-16 §2.2 permits an implementation to throw an exception implementing
 * `CacheException` — a Redis connection drop, a full disk, a permission error.
 * Such a cache is not broken; it is doing what the interface allows. Real
 * adapters (Symfony, Laravel, Redis) all do this.
 *
 * The point of the double is that the failure must not escape as an
 * unadvertised exception from `Vies::verify()`, whose contract is an existence
 * ternary. A cache outage is not `exists`, `notExists` or `undetermined` — and
 * an optimisation must not decide the availability of the service it optimises.
 */
final class ThrowingCache implements CacheInterface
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
            throw new ProbeCacheException('cache down');
        }

        return $this->entries[$key] ?? $default;
    }

    public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
    {
        if ($this->throwOnSet) {
            throw new ProbeCacheException('cache down');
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

    /**
     * @param  iterable<string>  $keys
     * @return iterable<string, mixed>
     */
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->get($key, $default);
        }

        return $out;
    }

    /**
     * @param  iterable<string, mixed>  $values
     */
    public function setMultiple(iterable $values, DateInterval|int|null $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set((string) $key, $value, $ttl);
        }

        return true;
    }

    /**
     * @param  iterable<string>  $keys
     */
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

/**
 * The `CacheException` PSR-16 §2.2 explicitly permits.
 */
final class ProbeCacheException extends RuntimeException implements CacheException
{
}
