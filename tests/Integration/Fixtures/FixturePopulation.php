<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration\Fixtures;

use UnexpectedValueException;

/** Compare the attributed source classes, generated registry and independently maintained samples. */
final class FixturePopulation
{
    /**
     * @param  array<mixed>  $declarations
     * @param  array<mixed>  $registry
     * @param  array<mixed>  $fixtures  Class names that have an independent fixture.
     * @return list<string>
     */
    public static function diff(array $declarations, array $registry, array $fixtures): array
    {
        $expected = self::selectors($declarations);
        $registered = self::selectors($registry);
        $sampled = [];
        foreach ($fixtures as $class) {
            if (! self::isClassName($class) || isset($sampled[$class])) {
                throw new UnexpectedValueException('Fixture classes must be nonempty and unique.');
            }
            $sampled[$class] = true;
        }

        $issues = [];
        foreach ($expected as $id => $class) {
            if (! isset($registered[$id])) {
                $issues[] = "Missing registry selector {$id} ({$class}).";
            } elseif ($registered[$id] !== $class) {
                $issues[] = "Registry selector {$id} maps to {$registered[$id]} instead of {$class}.";
            }
            if (! isset($sampled[$class])) {
                $issues[] = "Missing fixture for {$id} ({$class}).";
            }
        }
        foreach (array_diff_key($registered, $expected) as $id => $class) {
            $issues[] = "Unexpected registry selector {$id} ({$class}).";
        }
        foreach (array_diff(array_keys($sampled), $expected) as $class) {
            $issues[] = "Unexpected fixture for {$class}.";
        }

        return $issues;
    }

    /**
     * @param array<mixed> $rows
     * @return array<string, string>
     */
    private static function selectors(array $rows): array
    {
        if ($rows === [] || ! array_is_list($rows)) {
            throw new UnexpectedValueException('Expected a nonempty list of identifier declarations.');
        }
        $selectors = [];
        $classes = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                throw new UnexpectedValueException('Expected an identifier declaration row.');
            }
            $id = $row['id'] ?? null;
            $class = $row['class'] ?? null;
            if (! is_string($id) || preg_match('/\A(?:[a-z]{2}|global)\.[a-z][a-z0-9]*(?:_[a-z0-9]+)*\z/D', $id) !== 1
                || ! self::isClassName($class)) {
                throw new UnexpectedValueException('Malformed selector or class in the identifier population.');
            }
            if (isset($selectors[$id]) || isset($classes[strtolower($class)])) {
                throw new UnexpectedValueException('The identifier population contains a duplicate selector or class.');
            }
            $selectors[$id] = $class;
            $classes[strtolower($class)] = true;
        }

        return $selectors;
    }
    /** @phpstan-assert-if-true non-empty-string $class */
    private static function isClassName(mixed $class): bool
    {
        return is_string($class) && preg_match('/\AStdnum(?:\\\\[a-zA-Z_][a-zA-Z0-9_]*)+\z/D', $class) === 1;
    }

}
