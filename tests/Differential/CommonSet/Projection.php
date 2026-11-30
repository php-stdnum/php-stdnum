<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Differential\CommonSet;

use ReflectionClass;
use ReflectionProperty;
use RuntimeException;
use Stdnum\Registry\Registry;

/** Test-process projection for comparing unchanged types after registry growth. */
final class Projection
{
    /** Stream complete pairs so a growing candidate population stays memory-bounded. */
    public static function countAddedCandidates(string $file, int $fullChanges, array $common, array $added): int
    {
        $capture = fopen($file, 'rb');
        if ($capture === false) {
            throw new RuntimeException('Cannot open the additive detection capture.');
        }
        $occurrences = 0;
        $pairs = 0;
        try {
            while (($left = fgets($capture)) !== false) {
                $right = fgets($capture);
                if ($right === false || ! str_ends_with($left, "\n") || ! str_ends_with($right, "\n")
                    || ! str_starts_with($left, '-') || ! str_starts_with($right, '+')) {
                    throw new RuntimeException('Incomplete additive detection capture');
                }
                $pairs++;
                $a = explode("\t", substr($left, 1, -1));
                $b = explode("\t", substr($right, 1, -1));
                if (count($a) < 3 || count($b) < 3 || array_slice($a, 0, 2) !== array_slice($b, 0, 2)) {
                    throw new RuntimeException('Misaligned additive input');
                }
                if ($a[0] !== 'RESOLVE') {
                    $occurrences += self::addedCandidates(
                        $a[2] === '' ? [] : explode(',', $a[2]),
                        $b[2] === '' ? [] : explode(',', $b[2]),
                        $common,
                        $added
                    );
                }
            }
            if (! feof($capture) || $pairs !== $fullChanges) {
                throw new RuntimeException('Incomplete additive detection capture');
            }
        } finally {
            fclose($capture);
        }

        return $occurrences;
    }

    /**
     * Verify registered candidate identities and the complete original payload
     * and relative order before counting additive matches. Candidate payloads
     * are opaque here: both sides must be read from the observation producers.
     *
     * @param list<string> $before
     * @param list<string> $after
     * @param list<class-string> $common
     * @param list<class-string> $added
     */
    public static function addedCandidates(array $before, array $after, array $common, array $added): int
    {
        $all = array_merge($common, $added);
        if ($common === [] || count(array_unique($all)) !== count($all)) {
            throw new RuntimeException('Detection source populations must be unique and disjoint.');
        }
        $read = static function (array $candidates, array $allowed): array {
            $ids = [];
            foreach ($candidates as $candidate) {
                $id = explode(':', $candidate, 2)[0];
                if (! in_array($id, $allowed, true) || in_array($id, $ids, true)) {
                    throw new RuntimeException('Detection returned an unregistered or duplicate candidate ID.');
                }
                $ids[] = $id;
            }

            return $ids;
        };
        $read($before, $common);
        $ids = $read($after, $all);
        $original = [];
        $count = 0;
        foreach ($after as $index => $candidate) {
            if (in_array($ids[$index], $common, true)) {
                $original[] = $candidate;
            } else {
                $count++;
            }
        }
        if ($before !== $original) {
            throw new RuntimeException('An original detection candidate changed detail or relative order.');
        }

        return $count;
    }

    /**
     * @param list<class-string> $classes Independently pinned common population.
     * @return array{original_count:int,selected:list<class-string>,paths:array<class-string,string>}
     */
    public static function apply(array $classes, string $root): array
    {
        $receipt = self::select($classes, $root);
        (new ReflectionProperty(Registry::class, 'entries'))->setValue(null, $receipt['entries']);
        if (array_column(Registry::all(), 'class') !== $receipt['selected']) {
            throw new RuntimeException('The common comparison projection did not apply.');
        }

        unset($receipt['entries']);

        return $receipt;
    }

    /**
     * Select observation rows without changing the registry native APIs execute.
     * Registry-dependent methods must see the actual full arm, including additions.
     *
     * @param list<class-string> $classes
     * @return array{original_count:int,selected:list<class-string>,paths:array<class-string,string>,entries:array}
     */
    public static function select(array $classes, string $root): array
    {
        if ($classes === [] || ! array_is_list($classes) || count(array_unique($classes)) !== count($classes)) {
            throw new RuntimeException('The common comparison population must be a nonempty unique list.');
        }
        $original = Registry::all();
        $byClass = array_column($original, null, 'class');
        $selected = [];
        $paths = [];
        sort($classes);
        foreach ($classes as $class) {
            if (! isset($byClass[$class])) {
                throw new RuntimeException('A requested common type is absent from this arm.');
            }
            $path = (new ReflectionClass($class))->getFileName();
            if ($path === false || ! str_starts_with((string) realpath($path), realpath($root).'/src/')) {
                throw new RuntimeException('A common type resolves outside its own source tree.');
            }
            $selected[] = $byClass[$class];
            $paths[$class] = (string) realpath($path);
        }
        return ['original_count' => count($original), 'selected' => $classes, 'paths' => $paths, 'entries' => $selected];
    }
}
