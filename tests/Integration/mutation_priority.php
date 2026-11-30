<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration;

use Closure;
use PHPUnit\Event\TestSuite\TestSuiteBuilder;
use PHPUnit\Framework\TestSuite;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\TextUI\Configuration\Registry;
use PHPUnit\TextUI\TestRunner;
use RuntimeException;

/** Promote whole independent test classes after PHPUnit applies its native filters. */
final class MutationPriority
{
    /** @var array<class-string,int> */
    private static array $ranks = [];

    private static ?Closure $record = null;

    private static ?array $proof = null;

    public static function install(?Closure $record = null): void
    {
        $classes = getenv('STDNUM_MUTATION_PRIORITY_CLASSES');
        $runner = getenv('STDNUM_MUTATION_PRIORITY_RUNNER');
        $expected = getenv('STDNUM_MUTATION_PRIORITY_RUNNER_SHA256');
        if ($classes === false && $runner === false && $expected === false) {
            return;
        }
        if ($classes === false || $runner === false || $expected === false || realpath($runner) !== $runner
            || ! is_file($runner) || hash_file('sha256', $runner) !== $expected || class_exists(TestRunner::class, false)) {
            throw new RuntimeException('Cannot verify the private prioritized PHPUnit runner.');
        }
        $priorities = json_decode($classes, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($priorities) || ! array_is_list($priorities) || $priorities === []) {
            throw new RuntimeException('Expected an ordered list of direct test classes.');
        }
        foreach ($priorities as $rank => $class) {
            if (! is_string($class) || ! str_starts_with($class, 'P\\Tests\\') || isset(self::$ranks[$class])) {
                throw new RuntimeException('Unknown or repeated direct test class.');
            }
            self::$ranks[$class] = $rank;
        }
        self::$record = $record;
        require $runner;
    }

    public static function apply(TestSuite $suite): void
    {
        if (self::$proof !== null || self::$ranks === []) {
            throw new RuntimeException('Unexpected mutation test ordering invocation.');
        }
        $before = self::ids($suite);
        $buckets = array_fill(0, count(self::$ranks) + 1, []);
        foreach ($before as $id) {
            $class = strstr($id, '::', true);
            $buckets[self::$ranks[$class] ?? count(self::$ranks)][] = $id;
        }
        self::promote($suite);
        $after = self::ids($suite);
        if (array_merge(...$buckets) !== $after || count(array_unique($before)) !== count($before)) {
            throw new RuntimeException('Prioritization changed the selected cases or their fallback order.');
        }

        $config = Registry::get();
        self::$proof = [
            'classes' => array_keys(self::$ranks),
            'class_counts' => array_map(count(...), $buckets),
            'selected' => count($before),
            'original_order_sha256' => self::digest($before),
            'execution_order_sha256' => self::digest($after),
            'coverage_active' => CodeCoverage::instance()->isActive(),
            'coverage_php' => $config->hasCoveragePhp() ? $config->coveragePhp() : null,
        ];
        if (self::$record !== null) {
            (self::$record)(self::$proof);
        }
    }

    public static function proof(): ?array
    {
        return self::$proof;
    }

    /** @return list<string> */
    private static function ids(TestSuite $suite): array
    {
        $ids = [];
        foreach (TestSuiteBuilder::from($suite)->tests() as $test) {
            $ids[] = $test->id();
        }

        return $ids;
    }

    /** @param list<string> $ids */
    private static function digest(array $ids): string
    {
        $hash = hash_init('sha256');
        foreach ($ids as $id) {
            hash_update($hash, pack('N', strlen($id)).$id);
        }

        return hash_final($hash);
    }

    private static function promote(TestSuite $suite): void
    {
        if ($suite->isForTestClass()) {
            return;
        }
        $first = [];
        $rest = [];
        foreach ($suite->tests() as $child) {
            if ($child instanceof TestSuite && isset(self::$ranks[$child->name()])) {
                if (! $child->isForTestClass() || $child->requires() !== []) {
                    throw new RuntimeException('A prioritized test class requires an external dependency.');
                }
                $first[self::$ranks[$child->name()]][] = $child;
            } else {
                if ($child instanceof TestSuite) {
                    self::promote($child);
                }
                $rest[] = $child;
            }
        }
        if ($first !== []) {
            ksort($first);
            $first[] = $rest;
            $suite->setTests(array_merge(...$first));
        }
    }
}
