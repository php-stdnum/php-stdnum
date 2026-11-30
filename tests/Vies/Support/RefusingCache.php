<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Vies\Support;

use DateInterval;
use Psr\SimpleCache\CacheInterface;

/**
 * A **standards-conforming** PSR-16 cache that fails every write without throwing.
 *
 * PSR-16 defines the failure signal of `set()` as its return value — *"True on
 * success and false on failure"* — so a store whose write did not happen may say
 * so by returning `false`, with no exception. Such a cache is not broken; it is
 * reporting the failure the way the interface prescribes.
 *
 * The verifier counted a cache write as failed only when `set()` threw, so a store
 * that failed this way read as healthy while every verification went live.
 */
final class RefusingCache implements CacheInterface
{
    public function get(string $key, mixed $default = null): mixed
    {
        return $default;
    }

    public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
    {
        return false;
    }

    public function delete(string $key): bool
    {
        return true;
    }

    public function clear(): bool
    {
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
            $out[$key] = $default;
        }

        return $out;
    }

    /**
     * @param  iterable<string, mixed>  $values
     */
    public function setMultiple(iterable $values, DateInterval|int|null $ttl = null): bool
    {
        return false;
    }

    /**
     * @param  iterable<string>  $keys
     */
    public function deleteMultiple(iterable $keys): bool
    {
        return true;
    }

    public function has(string $key): bool
    {
        return false;
    }
}
