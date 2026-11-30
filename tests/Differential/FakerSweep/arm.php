<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

$o = getopt('', ['tree:', 'role:', 'worker:', 'workers:', 'seeds:', 'out:']);
$tree = realpath((string) $o['tree']);
require $tree.'/vendor/autoload.php';

use Stdnum\IT\PartitaIva\PartitaIva;
use Stdnum\PL\Pesel\Enum\Sex;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Enum\Gender;

$baselineFakers = json_decode((string) file_get_contents(dirname($o['out']).'/faker-classes.json'), true, flags: JSON_THROW_ON_ERROR);
$combos = require __DIR__.'/combos.php';
$aliases = ['cnp' => Cnp::class, 'pesel' => Pesel::class, 'piva' => PartitaIva::class];
$covered = array_values(array_unique(array_map(static fn (array $row): string => $aliases[$row[1]] ?? $row[1], $combos)));
$expected = array_values(array_filter(array_column(Stdnum\Registry\Registry::all(), 'class'), static fn (string $class): bool => is_a($class, Stdnum\Contract\Fakeable::class, true)));
sort($covered);
sort($expected);
$inventory = json_decode((string) file_get_contents($tree.'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
$declared = array_column(array_filter($inventory['rows'], static fn (array $row): bool => $row['fakeable']), 'class');
sort($declared, SORT_STRING);
$role = $o['role'] ?? '';
if (!in_array($role, ['base', 'fix'], true) || $expected !== $declared || ($role === 'base' && $expected !== $baselineFakers)) {
    throw new RuntimeException('The actual arm requires its complete declared Faker population.');
}
if ($covered !== $baselineFakers || array_diff($covered, $expected) !== []) {
    throw new RuntimeException('The physical seed sweep requires every baseline Faker class.');
}
$paths = [];
foreach ($covered as $class) {
    $path = realpath((new ReflectionClass($class))->getFileName());
    if ($path === false || !str_starts_with($path, $tree.'/src/')) {
        throw new RuntimeException('A Faker resolves outside its physical source tree.');
    }
    $paths[$class] = $path;
}
$worker = (int) $o['worker'];
$workers = (int) $o['workers'];
$seeds = (int) $o['seeds'];
if ($seeds < $workers || $workers < 1 || $worker < 0 || $worker >= $workers) {
    throw new RuntimeException('The seed sweep needs a positive population in every worker.');
}
$lo = intdiv($seeds * $worker, $workers);
$hi = intdiv($seeds * ($worker + 1), $workers);
$utc = new DateTimeZone('UTC');

$out = gzopen((string) $o['out'], 'wb3');
$fakeFile = (new ReflectionClass(Stdnum\Support\Fake::class))->getFileName();
if (!str_starts_with((string) realpath($fakeFile), $tree.'/src/')) {
    throw new RuntimeException('The Faker support code resolves outside its physical source tree.');
}
gzwrite($out, sprintf("#tree\t%s\t%s\n", $fakeFile, sha1_file($fakeFile)));

/** A [string, zone] or 'Y-m-d' spec as a DateTimeImmutable. */
$date = static function (mixed $spec) use ($utc): DateTimeImmutable {
    return is_array($spec) ? new DateTimeImmutable($spec[0], new DateTimeZone($spec[1])) : new DateTimeImmutable($spec, $utc);
};

/** Civil age at $now (both read as calendar dates), written from the definition, not from the faker. */
$civilAge = static function (DateTimeImmutable $birth, DateTimeImmutable $now): int {
    $age = (int) $now->format('Y') - (int) $birth->format('Y');
    if ([(int) $now->format('n'), (int) $now->format('j')] < [(int) $birth->format('n'), (int) $birth->format('j')]) {
        $age--;
    }
    return $age;
};

$hasNow = in_array('now', array_map(static fn ($p) => $p->getName(), (new ReflectionMethod(PartitaIva::class, 'fake'))->getParameters()), true);
$observations = 0;

foreach ($combos as $ci => [$label, $type, $opt]) {
    // Resolve the named arguments once per combo (fresh objects per call below).
    $now = isset($opt['now']) ? $date($opt['now']) : null;
    $pinned = $now !== null ? new DateTimeImmutable($now->format('Y-m-d'), $utc) : null;
    for ($seed = $lo; $seed < $hi; $seed++) {
        $args = ['seed' => $seed];
        foreach ($opt as $k => $v) {
            $args[$k] = match ($k) {
                'now' => $date($v),
                'birthDate' => match ($v) {
                    'tomorrow' => $pinned->modify('+1 day'),
                    'today' => $pinned,
                    default => $date($v),
                },
                'gender' => $v === 'M' ? Gender::Male : Gender::Female,
                'sex' => $type === 'pesel' ? ($v === 'M' ? Sex::Male : Sex::Female) : $v,
                default => $v,
            };
        }
        try {
            if ($type === 'cnp') {
                $value = Cnp::fake(...$args)->value();
                $reason = Cnp::check($value, now: $pinned);
                if ($reason !== null) {
                    $check = 'bad:invalid:'.$reason->value;
                } else {
                    $read = Cnp::parse($value, now: $pinned)->birthDate;
                    $s = (int) $value[0];
                    $check = 'ok';
                    if (isset($opt['gender']) && (($opt['gender'] === 'M') !== ($s % 2 === 1))) {
                        $check = 'bad:gender';
                    } elseif ((bool) ($opt['foreignResident'] ?? false) !== ($s === 7 || $s === 8)) {
                        $check = 'bad:foreign';
                    } elseif (isset($opt['county']) && substr($value, 7, 2) !== $opt['county']) {
                        $check = 'bad:county';
                    } elseif (isset($opt['birthDate'])) {
                        if ($read->format('Y-m-d') !== $args['birthDate']->format('Y-m-d')) {
                            $check = 'bad:birthDate='.$read->format('Y-m-d');
                        }
                    } else {
                        $age = $civilAge($read, $pinned);
                        if ($age < ($opt['minAge'] ?? 0) || $age > ($opt['maxAge'] ?? 100)) {
                            $check = 'bad:age='.$age;
                        }
                    }
                }
            } elseif ($type === 'pesel') {
                $value = Pesel::fake(...$args)->value();
                $reason = Pesel::check($value, $pinned);
                if ($reason !== null) {
                    $check = 'bad:invalid:'.$reason->value;
                } else {
                    $read = Pesel::parse($value, $pinned)->birthDate;
                    $check = 'ok';
                    if (isset($opt['sex']) && (($opt['sex'] === 'M') !== (((int) $value[9]) % 2 === 1))) {
                        $check = 'bad:sex';
                    } elseif (isset($opt['birthDate'])) {
                        if ($read->format('Y-m-d') !== $args['birthDate']->format('Y-m-d')) {
                            $check = 'bad:birthDate='.$read->format('Y-m-d');
                        }
                    } else {
                        $age = $civilAge($read, $pinned);
                        if ($age < ($opt['minAge'] ?? 0) || $age > ($opt['maxAge'] ?? 100)) {
                            $check = 'bad:age='.$age;
                        }
                    }
                }
            } elseif ($type === 'piva') {
                $value = PartitaIva::fake(seed: $seed)->value();
                $check = PartitaIva::isValid($value) ? 'ok' : 'bad:invalid';
                if ($check === 'ok' && $hasNow) {
                    // A reference date must leave this non-temporal identifier unchanged.
                    $withNow = PartitaIva::fake(seed: $seed, now: new DateTimeImmutable('2026-06-15', $utc))->value();
                    $withOtherNow = PartitaIva::fake(seed: $seed, now: new DateTimeImmutable('1901-01-01', $utc))->value();
                    $check = ($withNow === $value && $withOtherNow === $value) ? 'ok' : 'bad:now-perturbs';
                }
            } else {
                $value = $type::fake(...$args)->value();
                $clocked = in_array('now', array_map(static fn (ReflectionParameter $p): string => $p->getName(), (new ReflectionMethod($type, 'check'))->getParameters()), true);
                $reason = $clocked ? $type::check($value, now: $pinned) : $type::check($value);
                $check = $reason === null ? 'ok' : 'bad:invalid:'.$reason->value;
            }
            gzwrite($out, "{$ci}\t{$seed}\tV\t{$value}\t{$check}\n");
        } catch (Exception $e) {
            gzwrite($out, sprintf("%d\t%d\tE\t%s\t%s\n", $ci, $seed, get_class($e), str_replace(["\t", "\n"], ' ', $e->getMessage())));
        }
        $observations++;
    }
}
gzclose($out);
$completion = json_encode(['role' => $role, 'registered_fakers' => $expected, 'observations' => $observations, 'expected' => ($hi - $lo) * count($combos), 'classes' => $paths, 'first_seed' => $lo, 'last_seed_exclusive' => $hi, 'seeds' => $seeds, 'worker' => $worker, 'workers' => $workers], JSON_THROW_ON_ERROR);
if ($observations <= 0 || file_put_contents((string) $o['out'].'.complete.json', $completion) !== strlen($completion)) {
    throw new RuntimeException('The seed sweep did not complete.');
}
