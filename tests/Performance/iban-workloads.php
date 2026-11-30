<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Iban;
use Stdnum\Global\Internal\IbanProfiles;
use Stdnum\Registry\Registry;

function ibanWorkload(string $mode, string $host, DateTimeImmutable $now): array
{
    $values = ibanInputs();
    $seeded = fn (int $i) => Iban::fake(seed: $i, now: $now);
    [$first, $ok] = timed($mode === 'iban-first-fake' ? fn () => $seeded(42)->compact() === $values[0]
        : fn () => Iban::isValid($values[0]));
    verify($ok && ! class_exists(Registry::class, false));
    $result = ['first_ns' => $first, 'memory_first' => memorySample()];
    $package = $host.'/vendor/php-stdnum/php-stdnum/';
    foreach ([Iban::class => 'src/Global/Iban.php', IbanProfiles::class => 'src/Global/Internal/IbanProfiles.php'] as $class => $path) {
        verify((new ReflectionClass($class))->getFileName() === $package.$path);
    }
    verify(in_array($package.'resources/bank/iban-profiles.generated.php', get_included_files(), true));
    if ($mode === 'iban-first' || $mode === 'iban-first-fake') {
        return $result;
    }
    verify($mode === 'iban-batches');
    $alternative = realpath(getenv('STDNUM_BENCH_COMPARISON'));
    require $alternative.'/vendor/autoload.php';
    verify(str_starts_with((new ReflectionFunction('verify_iban'))->getFileName(), $alternative.'/vendor/globalcitizen/php-iban/'));
    $calls = [Iban::isValid(...), fn ($value) => verify_iban($value)];
    foreach ($calls as $call) {
        foreach ($values as $i => $value) {
            verify($call($value) === ($i < 4));
        }
    }
    foreach (['mixed' => $values, 'valid' => array_slice($values, 0, 4), 'invalid' => array_slice($values, 4)] as $mix => $sequence) {
        $mask = count($sequence) - 1;
        for ($pair = 0; $pair < 12; $pair++) {
            $times = [];
            foreach ($pair % 2 === 0 ? [0, 1] : [1, 0] as $arm) {
                $call = $calls[$arm];
                $times[$arm] = batches(fn ($i) => $call($sequence[$i & $mask]), 1024, 1)['ns_per_call'][0];
            }
            $result['pairs'][$mix][] = [$times[0], $times[1]];
        }
    }
    verify(IbanProfiles::forCountry('DE')['length'] === 22 && IbanProfiles::forCountry('ZZ') === null);
    $result['lookup'] = batches(fn () => IbanProfiles::forCountry('DE'), 1024, 7);
    verify($seeded(42)->compact() === $values[0]);
    $operations = [
        'validation' => fn ($i) => Iban::isValid($values[$i & 7]),
        'php-iban' => fn ($i) => verify_iban($values[$i & 7]),
        'seeded' => $seeded,
        'unseeded' => fn () => Iban::fake(now: $now),
    ];
    $result['memory_warm'] = memorySample();
    foreach ([1000, 10000, 100000] as $n) {
        foreach ($operations as $name => $call) {
            $result['bulk'][$n][$name] = batches($call, $n, 1)['ns_per_call'][0];
        }
        $result['memory_bulk'][$n] = memorySample();
    }

    return $result;
}
