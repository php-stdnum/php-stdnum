<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Vies\Support;

use DateInterval;
use Psr\SimpleCache\CacheInterface;

/**
 * A PSR-16 cache whose `get()` returns a caller-supplied value for **every** key
 * — a stand-in for a store that was pre-seeded (or a hostile/legacy backend)
 * carrying an entry the verifier's own write path would never have produced.
 *
 * Writes are recorded so a test can prove the verifier re-fetched and re-stored
 * a proper answer rather than trusting the seed.
 */
final class SeededCache implements CacheInterface
{
    /** @var array<string, mixed> */
    public array $written = [];

    public function __construct(private readonly mixed $seed)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->seed;
    }

    public function set(string $key, mixed $value, int|DateInterval|null $ttl = null): bool
    {
        $this->written[$key] = $value;

        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->written[$key]);

        return true;
    }

    public function clear(): bool
    {
        $this->written = [];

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
        return true;
    }
}
