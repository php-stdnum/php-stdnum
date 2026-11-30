<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

$tree = realpath($argv[1]);
require $tree.'/vendor/autoload.php';
require __DIR__.'/Projection.php';
require __DIR__.'/Population.php';
$common = json_decode(file_get_contents(getenv('STDNUM_COMMON_CLASSES')), true, flags: JSON_THROW_ON_ERROR);
$selection = \Stdnum\Tests\Differential\CommonSet\Projection::select($common, $tree);
$classes = json_decode(file_get_contents($argv[2]), true, 512, JSON_THROW_ON_ERROR);
$actualFakers = array_values(array_filter(array_column(\Stdnum\Registry\Registry::all(), 'class'), static fn (string $class): bool => is_a($class, \Stdnum\Contract\Fakeable::class, true)));
$classes = \Stdnum\Tests\Differential\CommonSet\Population::fakers($classes, $actualFakers);
$stream = fopen($argv[3], 'wb');
if ($stream === false) {
    throw new RuntimeException('Cannot open observation output');
}
$paths = [];
$now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
$clockedChecks = [];
foreach ($classes as $class) {
    $clockedChecks[$class] = in_array('now', array_map(
        static fn (ReflectionParameter $parameter): string => $parameter->getName(),
        (new ReflectionMethod($class, 'check'))->getParameters(),
    ), true);
}
$reasonDetails = static function (?object $reason): ?array {
    return $reason === null ? null : [
        $reason::class,
        $reason instanceof UnitEnum ? $reason->name : null,
        $reason instanceof BackedEnum ? $reason->value : null,
    ];
};
$emit = static function (string $class, string $case, Closure $call, ?DateTimeImmutable $referenceNow = null) use ($stream, $clockedChecks, $reasonDetails): void {
    // Omitted-clock cases retain their original API calls. Dated validators use
    // the UTC civil day sampled immediately before that call, rather than reading
    // the clock again in check(). Explicit clocks are passed through unchanged.
    $effectiveNow = $referenceNow;
    if ($effectiveNow === null && $clockedChecks[$class]) {
        $effectiveNow = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->setTime(0, 0);
    }
    mt_srand(1453);
    $value = null;
    try {
        $value = $call();
    } catch (Throwable $error) {
        $observation = ['exception', $error::class, $error->getMessage(), property_exists($error, 'reason') ? $reasonDetails($error->reason) : null, property_exists($error, 'value') ? $error->value : null];
    }
    // Capture the actual post-fake state before performing validation. A boolean
    // "consumed nothing" loses changes from one consumed draw to two draws.
    $next = mt_rand();
    if ($value !== null) {
        try {
            $reason = $clockedChecks[$class]
                ? $class::check($value->value(), now: $effectiveNow)
                : $class::check($value->value());
            $observation = ['value', $value->value(), $reasonDetails($reason)];
        } catch (Throwable $error) {
            $observation = ['exception', $error::class, $error->getMessage(), property_exists($error, 'reason') ? $reasonDetails($error->reason) : null, property_exists($error, 'value') ? $error->value : null];
        }
    }
    $observation[] = [
        'mt_rand_next' => $next,
        'reference_now' => $effectiveNow?->format('X-m-d\TH:i:s.uP'),
        'reference_kind' => $referenceNow === null ? ($clockedChecks[$class] ? 'implicit-sampled' : 'omitted') : 'supplied',
    ];
    mt_srand();
    if (fwrite($stream, json_encode([$class, $case, $observation], JSON_THROW_ON_ERROR)."\n") === false) {
        throw new RuntimeException('Cannot write observation');
    }
};
foreach ($classes as $class) {
    $path = (new ReflectionClass($class))->getFileName();
    if (!str_starts_with(realpath($path), $tree.'/src/') || !is_a($class, Stdnum\Contract\Fakeable::class, true)) {
        throw new RuntimeException('Wrong source tree or capability');
    }
    $paths[$class] = ['path' => $path, 'sha256' => hash_file('sha256', $path)];
    for ($seed = 0; $seed < 2000; $seed++) {
        $emit($class, 'seed:'.$seed, static fn () => $class::fake(seed:$seed, now:$now), $now);
    }
    foreach ([PHP_INT_MIN, -4294967296, -1, 2147483648, 4294967295, 4294967296, PHP_INT_MAX] as $seed) {
        foreach (['0001-01-01', '1850-06-15', '2024-02-29', '2150-06-15'] as $date) {
            $clock = new DateTimeImmutable($date, new DateTimeZone('UTC'));
            $emit($class, 'edge:'.$seed.':'.$date, static fn () => $class::fake(seed:$seed, now:$clock), $clock);
        }
    }
    if (in_array($class, [Stdnum\ES\Dni::class, Stdnum\ES\Vat::class], true)) {
        foreach (['X', 'Y', 'Z'] as $prefix) {
            for ($seed = 0; $seed < 2000; $seed++) {
                $emit($class, 'NIE:'.$prefix.':'.$seed, static fn () => $class::fake(seed:$seed, now:$now, niePrefix:$prefix), $now);
            }
        }
        foreach (['', 'x', ' X', 'K', 'L', 'M', 'XX', '0'] as $prefix) {
            $emit($class, 'bad-NIE:'.$prefix, static fn () => $class::fake(seed:42, niePrefix:$prefix));
        }
    }

    // The original global banking methods have a country-first signature.
    // Observe DE and RO explicitly, including refusals and correct positional calls.
    if (in_array($class, [Stdnum\Global\Iban::class, Stdnum\Global\Bic::class], true)) {
        foreach (['DE', 'RO'] as $country) {
            for ($bankSeed = 0; $bankSeed < 2000; $bankSeed++) {
                $emit($class, 'bank:'.$country.':'.$bankSeed, static fn () => $class::fake(country: $country, seed: $bankSeed, now: $now), $now);
            }
        }
        foreach (['', 'de', 'ro', 'FR', 'XX', ' RO', 'DE '] as $country) {
            foreach ([0, 42, -1, PHP_INT_MAX] as $bankSeed) {
                $emit($class, 'bank-refusal:'.$country.':'.$bankSeed, static fn () => $class::fake(country: $country, seed: $bankSeed, now: $now), $now);
            }
        }
        $emit($class, 'bank-positional-DE', static fn () => $class::fake('DE', 42, $now), $now);
        $emit($class, 'bank-positional-RO', static fn () => $class::fake('RO', 42, $now), $now);
        $emit($class, 'bank-clock-omitted', static fn () => $class::fake(country: 'RO', seed: 42));
        $emit($class, 'bank-clock-null', static fn () => $class::fake(country: 'RO', seed: 42, now: null));
    }

    if ($class === Stdnum\EU\Vat::class) {
        foreach (\Stdnum\Tests\Differential\CommonSet\Population::countryOptions($selection['entries']) as $i => $country) {
            foreach ([0, 42, -1, PHP_INT_MAX] as $seed) {
                $emit($class, 'country:'.$i.':'.$country.':'.$seed, static fn () => $class::fake(country:$country, seed:$seed, now:$now), $now);
            }
        }
    }

    $parameters = array_map(static fn ($p) => $p->getName(), (new ReflectionMethod($class, 'fake'))->getParameters());
    if (in_array('birthDate', $parameters, true)) {
        foreach (['0001-01-01','1799-12-31','1800-01-01','1854-01-01','1867-01-01','1899-12-31','1900-01-01','1953-12-31','1954-01-01','1999-12-31','2000-02-29','2026-06-15','2026-06-16','2053-12-31','2099-12-31','2100-01-01','2140-10-15','9999-12-31'] as $date) {
            foreach ([0,42,-1,PHP_INT_MIN,PHP_INT_MAX] as $seed) {
                $birth = new DateTimeImmutable($date.' 00:30:00+14:00');
                foreach (in_array('sex', $parameters, true) ? [null,'male','female','other'] : [null] as $sex) {
                    $opts = ['birthDate' => $birth,'seed' => $seed,'now' => $now];
                    if (in_array('sex', $parameters, true)) {
                        $opts['sex'] = $sex;
                    }
                    $emit($class, 'birth:'.$date.':'.$seed.':'.($sex ?? 'null'), static fn () => $class::fake(...$opts), $now);
                }
            }
        }
        foreach ([10000,-10000,PHP_INT_MIN,PHP_INT_MAX] as $year) {
            $bad = (new DateTimeImmutable('2026-06-15'))->setDate($year, 6, 15);
            $emit($class, 'extreme-birth:'.$year, static fn () => $class::fake(birthDate:$bad, seed:42, now:$now), $now);
            $emit($class, 'extreme-clock:'.$year, static fn () => $class::fake(seed:42, now:$bad), $bad);
        }
        $birth = new DateTimeImmutable('2000-02-29');
        $opts = ['birthDate' => $birth,'seed' => 42,'now' => $now];
        if (in_array('sex', $parameters, true)) {
            $opts['sex'] = 'female';
        }
        $emit($class, 'named-options', static fn () => $class::fake(...$opts), $now);
        $pos = in_array('sex', $parameters, true) ? [$birth,'female',42,$now] : [$birth,42,$now];
        $emit($class, 'correct-positional', static fn () => $class::fake(...$pos), $now);
        $emit($class, 'birth-string', static fn () => $class::fake(birthDate:'2000-02-29', seed:42, now:$now), $now);
        $emit($class, 'birth-mutable', static fn () => $class::fake(birthDate:new DateTime('2000-02-29'), seed:42, now:$now), $now);
    }
    foreach (['year', 'registrationYear'] as $option) {
        if (!in_array($option, $parameters, true)) {
            continue;
        }
        foreach ([null, -1, 0, 1, 1899, 1900, 1999, 2000, 2001, 2026, 2027, 2099, 2100, 9999, 10000, PHP_INT_MIN, PHP_INT_MAX] as $year) {
            foreach ([0, 42, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
                $options = [$option => $year, 'seed' => $seed, 'now' => $now];
                $emit($class, $option.':'.($year ?? 'null').':'.$seed, static fn () => $class::fake(...$options), $now);
            }
        }
        $options = [$option => 1999, 'seed' => 42, 'now' => $now];
        $emit($class, $option.':named', static fn () => $class::fake(...$options), $now);
        $emit($class, $option.':positional', static fn () => $class::fake(1999, 42, $now), $now);
        foreach (['1999', 2.5, [], false, new stdClass()] as $i => $bad) {
            $options = [$option => $bad, 'seed' => 42, 'now' => $now];
            $emit($class, $option.':strict:'.$i, static fn () => $class::fake(...$options), $now);
        }
    }
    foreach ([10000, -10000, PHP_INT_MIN, PHP_INT_MAX] as $year) {
        $clock = (new DateTimeImmutable('2026-06-15'))->setDate($year, 6, 15);
        $emit($class, 'all-extreme-clock:'.$year, static fn () => $class::fake(seed:42, now:$clock), $clock);
    }
    foreach ([
        'positional' => static fn () => $class::fake(42, $now),
        'unseeded-controlled' => static fn () => $class::fake(now:$now),
        'unknown-sex' => static fn () => $class::fake(sex:'female'),
        'unsupported-NIE-or-null' => static fn () => $class::fake(seed:42, now:$now, niePrefix:null),
    ] as $name => $call) {
        $emit($class, $name, $call, in_array($name, ['positional', 'unseeded-controlled', 'unsupported-NIE-or-null'], true) ? $now : null);
    }
    foreach ([
        'unknown-birthDate' => static fn () => $class::fake(birthDate:$now),
        'unknown-reserved' => static fn () => $class::fake(reserved:true),
        'unknown-country' => static fn () => $class::fake(country:'XX'),
        'unknown-length' => static fn () => $class::fake(length:9),
        'unknown-body' => static fn () => $class::fake(body:'00000000'),
        'seed-string' => static fn () => $class::fake(seed:'42'),
        'seed-array' => static fn () => $class::fake(seed:[]),
        'now-string' => static fn () => $class::fake(now:'2026-06-15'),
        'now-mutable' => static fn () => $class::fake(now:new DateTime('2026-06-15')),
    ] as $name => $call) {
        $emit($class, $name, $call);
    }
}
fclose($stream);
echo json_encode($paths, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
