<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Faker\Factory;
use Nicebooks\Isbn\Exception\InvalidIsbnException;
use Nicebooks\Isbn\Isbn;
use Respect\Validation\Validator;
use Stdnum\Algorithm\Luhn;
use Stdnum\DE\Passport;
use Stdnum\DE\Postleitzahl;
use Stdnum\DE\Vat;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\FakerPHP\IdentifierProvider;
use Stdnum\Global\Iban;
use Stdnum\Global\Isbn13;
use Stdnum\Global\PaymentCardPan;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Laravel\Rules\IdentifierRule;
use Stdnum\NR\Postcode;
use Stdnum\Registry\Registry;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validation;
use VATLib\Checker;
use VATLib\Format\DE;

function memorySample(): array
{
    $status = file_get_contents('/proc/self/status');
    if (! preg_match('/^VmRSS:\s+(\d+) kB/m', $status, $rss) || ! preg_match('/^VmHWM:\s+(\d+) kB/m', $status, $peak)) {
        throw new RuntimeException('Linux RSS counters unavailable.');
    }

    return [memory_get_usage(), memory_get_usage(true), memory_get_peak_usage(true), (int) $rss[1] * 1024, (int) $peak[1] * 1024];
}

function timed(Closure $call): array
{
    $start = hrtime(true);
    $value = $call();

    return [hrtime(true) - $start, $value];
}

function verify(bool $condition): void
{
    if (! $condition) {
        throw new RuntimeException('Benchmark semantic or identity check failed.');
    }
}

function batches(Closure $call, int $size, int $repeats): array
{
    for ($i = 0; $i < 100; $i++) {
        $call($i);
    }
    $before = memorySample();
    $samples = [];
    for ($r = 0; $r < $repeats; $r++) {
        $start = hrtime(true);
        for ($i = 0; $i < $size; $i++) {
            $call($i);
        }
        $samples[] = (hrtime(true) - $start) / $size;
    }

    return ['n' => $size, 'ns_per_call' => $samples, 'memory' => [$before, memorySample()]];
}

function ibanInputs(): array
{
    return ['DE65648615268428731566', 'DE35925007008128904236', 'DE65648615268428731566', 'DE35925007008128904236',
            'DE66648615268428731566', 'DE36925007008128904236', 'DE65ZZ', 'DE6564861526842873156'];
}

function comparisonCases(string $host): array
{
    // Native seeds 42 and 43; payment examples are the package's documented sandbox specimens.
    // Four accepted, two bad controls, one malformed and one width boundary per fixed cycle.
    $inputs = [
        'iban' => ibanInputs(),
        'vat' => ['648615263', '925007006', '648615263', '925007006', '648615264', '925007007', '6AA615263', '64861526'],
        'isbn' => ['9780648615262', '9780925007001', '9780648615262', '9780925007001', '9780648615263', '9780925007002', '9780648Z15262', '978064861526'],
        'luhn' => ['4111111111111111', '5555555555554444', '378282246310005', '6011111111111117',
            '4111111111111112', '5555555555554445', '4X11111111111111', '411111111111111'],
    ];
    if ($host === 'core') {
        $ops = [
            'iban' => ['stdnum' => Iban::isValid(...)],
            'vat' => ['stdnum' => Vat::isValid(...), 'stdnum-eu' => fn ($v) => Stdnum\EU\Vat::isValid('DE'.$v)],
            'isbn' => ['stdnum' => Isbn13::isValid(...), 'stdnum-object' => fn ($v) => Isbn13::tryParse($v) !== null],
            'luhn' => ['stdnum-algorithm' => Luhn::isValid(...), 'stdnum-pan' => PaymentCardPan::isValid(...)],
        ];
    } else {
        $checker = new Checker();
        $checker->setUseVies(false);
        $de = new DE();
        $engine = Validation::createValidator();
        $isbn = new Assert\Isbn(type: Assert\Isbn::ISBN_13);
        $luhn = Validator::luhn();
        $ops = [
            'iban' => ['php-iban' => fn ($v) => verify_iban($v), 'php-iban-machine' => fn ($v) => verify_iban($v, true)],
            'vat' => ['vat-lib-national' => fn ($v) => $de->formatShort($v) !== '',
                'vat-lib-checker' => fn ($v) => $checker->check('DE'.$v)->isSyntaxValid() === true],
            'isbn' => ['symfony' => fn ($v) => count($engine->validate($v, $isbn)) === 0,
                'nicebooks' => static function ($v) {
                    try {
                        return Isbn::of($v)->is13();
                    } catch (InvalidIsbnException) {
                        return false;
                    }
                }],
            'luhn' => ['respect' => fn ($v) => $luhn->isValid($v)],
        ];
    }
    return [$inputs, $ops];
}

function competitive(string $host): array
{
    [$inputs, $ops] = comparisonCases($host);
    $rows = [];
    foreach ($ops as $type => $alternatives) {
        $values = $inputs[$type];
        foreach ($alternatives as $name => $operation) {
            foreach ($values as $i => $value) {
                if ($operation($value) !== ($i < 4)) {
                    throw new RuntimeException("Fixture disagreement: $type/$name/$i.");
                }
            }
            foreach (['mixed' => $values, 'valid' => array_slice($values, 0, 4), 'invalid' => array_slice($values, 4)] as $mix => $sequence) {
                $mask = count($sequence) - 1;
                $rows[$type.'/'.$name.'/'.$mix] = batches(fn ($i) => $operation($sequence[$i & $mask]), 4096, 7);
            }
        }
    }

    return $rows;
}

function pairedComparisons(string $comparison): array
{
    require $comparison.'/vendor/autoload.php';
    [$inputs, $native] = comparisonCases('core');
    [, $other] = comparisonCases('comparison');
    foreach ([Checker::class, Isbn::class, Validator::class, Validation::class] as $class) {
        verify(str_starts_with((new ReflectionClass($class))->getFileName(), $comparison.'/vendor/'));
    }
    verify(str_starts_with((new ReflectionFunction('verify_iban'))->getFileName(), $comparison.'/vendor/'));
    $rows = [];
    foreach ([
        ['iban', 'stdnum', 'php-iban'], ['iban', 'stdnum', 'php-iban-machine'],
        ['vat', 'stdnum', 'vat-lib-national'], ['vat', 'stdnum-eu', 'vat-lib-checker'],
        ['isbn', 'stdnum-object', 'nicebooks'], ['isbn', 'stdnum', 'symfony'],
        ['luhn', 'stdnum-algorithm', 'respect'], ['luhn', 'stdnum-pan', 'respect'],
    ] as [$domain, $ours, $theirs]) {
        $values = $inputs[$domain];
        $arms = [$native[$domain][$ours], $other[$domain][$theirs]];
        foreach ($arms as $call) {
            foreach ($values as $i => $value) {
                verify($call($value) === ($i < 4));
            }
        }
        for ($pair = 0; $pair < 12; $pair++) {
            $times = [];
            foreach (($pair % 2 === 0 ? [0, 1] : [1, 0]) as $arm) {
                $call = $arms[$arm];
                $batch = batches(fn ($i) => $call($values[$i & 7]), 1024, 1);
                $times[$arm] = $batch['ns_per_call'][0];
            }
            $rows["$domain/$ours/$theirs"][] = [$times[0], $times[1]];
        }
    }

    return $rows;
}

function generation(DateTimeImmutable $now): array
{
    $faker = Factory::create('en_US');
    $faker->addProvider(new IdentifierProvider());
    $rows = [];
    foreach (['de.postleitzahl' => Postleitzahl::class, 'de.vat' => Vat::class, 'ro.cnp' => Cnp::class,
        'global.iban' => Iban::class, 'nr.postcode' => Postcode::class, 'de.passport' => Passport::class,
        'eu.vat' => Stdnum\EU\Vat::class] as $id => $class) {
        verify($class::fake(seed: 42, now: $now)->compact() === $faker->format('stdnumIdentifier', [$id, 42, $now])->compact());
        foreach (['seeded', 'unseeded'] as $seed) {
            $native = $seed === 'seeded' ? fn ($i) => $class::fake(seed: $i, now: $now) : fn () => $class::fake(now: $now);
            $provider = $seed === 'seeded' ? fn ($i) => $faker->format('stdnumIdentifier', [$id, $i, $now])
                : fn () => $faker->format('stdnumIdentifier', [$id, null, $now]);
            foreach (['native' => $native, 'provider' => $provider] as $mode => $call) {
                verify($call(0) instanceof $class);
                $sizes = in_array($id, ['de.postleitzahl', 'de.vat'], true) ? [1000, 10000, 100000] : [1000, 10000];
                foreach ($sizes as $n) {
                    $rows["$id/$seed/$mode/$n"] = batches($call, $n, 1);
                }
            }
        }
    }

    return $rows;
}

function detection(string $case, DateTimeImmutable $now): array
{
    $values = ['iban' => 'DE65648615268428731566', 'vat' => 'DE648615263', 'ambiguous' => '12345',
        'iban-invalid' => 'DE66648615268428731566', 'invalid' => 'DE1234x', 'none' => '!!', 'limit' => str_repeat('9', 128), 'over' => str_repeat('9', 129)];
    $scope = match ($case) {
        'country' => Scope::country(Iso::DE),
        'kind' => Scope::kind(Kind::Vat),
        default => Scope::everything(),
    };
    $detector = new Detector();
    $op = fn () => count($detector->detect($values[$case] ?? $values['vat'], $scope, $now));
    [$cold, $count] = timed($op);
    $afterFirst = memorySample();
    $population = count($scope->resolve());
    verify($case !== 'none' || $count === 0);
    for ($i = 0; $i < 20; $i++) {
        verify($op() === $count);
    }
    $samples = [];
    for ($i = 0; $i < 200; $i++) {
        [$ns, $result] = timed($op);
        verify($result === $count);
        $samples[] = $ns;
    }

    $result = ['scope_size' => $population, 'candidate_count' => $count, 'cold_ns' => $cold,
        'ordered_ids' => array_column($detector->detect($values[$case] ?? $values['vat'], $scope, $now)->all(), 'id'),
        'individual_ns' => $samples, 'memory_first' => $afterFirst, 'memory_end' => memorySample()];
    require_once __DIR__.'/../Integration/Fixtures/IdentifierSamples.php';
    verify(array_column(Registry::all(), 'class') === array_keys(IdentifierSamples::all()));

    return $result;
}

function retention(DateTimeImmutable $now): array
{
    $detector = new Detector();
    $scope = Scope::everything();
    $rows = [];
    for ($round = 0; $round <= 100; $round++) {
        for ($i = 0; $i < 1000; $i++) {
            verify(Vat::isValid('648615263'));
            Postleitzahl::fake(seed: $i, now: $now);
        }
        verify(count($detector->detect('12345', $scope, $now)) > 0);
        if (in_array($round, [0, 1, 10, 100], true)) {
            $rows[$round] = memorySample();
        }
    }

    return $rows;
}

function startup(string $mode, DateTimeImmutable $now): array
{
    $registration = [];
    if ($mode === 'first-provider') {
        [$registration['factory_ns'], $faker] = timed(fn () => Factory::create('en_US'));
        [$registration['add_ns']] = timed(fn () => $faker->addProvider(new IdentifierProvider()));
        $registration['memory'] = memorySample();
    }
    $op = match ($mode) {
        'direct' => fn () => Vat::isValid('648615263'),
        'registry' => fn () => Registry::resolve('de.vat')['class'] === Vat::class,
        'first-fake' => fn () => Vat::fake(seed: 42, now: $now) instanceof Vat,
        'first-provider' => fn () => $faker->format('stdnumIdentifier', ['de.vat', 42, $now]) instanceof Vat,
    };
    [$first, $ok] = timed($op);
    verify($ok);
    $after = memorySample();
    $registry = class_exists(Registry::class, false);
    if ($mode === 'direct' || $mode === 'first-fake') {
        verify(! $registry);
    }
    $classes = count(array_filter(get_declared_classes(), fn ($c) => str_starts_with($c, 'Stdnum\\')));

    return ['first_ns' => $first, 'registry_loaded' => $registry, 'classes' => $classes, 'memory_first' => $after,
        'warm' => batches($op, PHP_SAPI === 'fpm-fcgi' ? 100 : 2000, PHP_SAPI === 'fpm-fcgi' ? 1 : 7), 'registration' => $registration];
}

$mode = getenv('STDNUM_BENCH_MODE');
$case = getenv('STDNUM_BENCH_CASE');
$host = match ($mode) {
    'competitive' => $case,
    'adapter', 'generation', 'first-provider' => 'provider',
    default => 'core',
};
verify(in_array($host, ['core', 'comparison', 'provider'], true));
$root = realpath(getenv('STDNUM_BENCH_HOST').'/'.$host);
verify($root !== false);
$initial = memorySample();
$start = hrtime(true);
require $root.'/vendor/autoload.php';
$autoload = hrtime(true) - $start;
$afterLoad = memorySample();
$now = new DateTimeImmutable('2026-06-15T12:00:00Z');
if (str_starts_with($mode, 'iban-')) {
    require __DIR__.'/iban-workloads.php';
    $result = ibanWorkload($mode, $root, $now);
} elseif ($mode === 'lookup') {
    $entries = Registry::all();
    $result = ['profile' => batches(fn () => Stdnum\Global\Internal\IbanProfiles::forCountry('DE'), 1024, 7)];
    foreach ([$entries[0]['id'], 'de.vat', $entries[605]['id']] as $id) {
        $result[$id] = batches(fn () => Registry::resolve($id), 4096, 7);
    }
} elseif ($mode === 'adapter') {
    $fail = fn () => throw new RuntimeException('Unexpected Laravel validation failure.');
    [$setup, $rule] = timed(fn () => IdentifierRule::for('de.vat', now: $now));
    $result = ['setup_ns' => $setup, 'validate' => batches(fn () => $rule->validate('vat', '648615263', $fail), 4096, 7)];
} else {
    $result = match ($mode) {
        'competitive' => competitive($host),
        'paired' => pairedComparisons(dirname($root).'/comparison'),
        'generation' => generation($now),
        'retention' => retention($now),
        'detection' => detection($case, $now),
        default => startup($mode, $now),
    };
}
if ($host !== 'comparison') {
    verify((new ReflectionClass(Vat::class))->getFileName() === $root.'/vendor/php-stdnum/php-stdnum/src/DE/Vat.php');
}
$opcache = opcache_get_status(false);
$ini = array_map('trim', explode(',', php_ini_scanned_files()));
$ini[] = php_ini_loaded_file();
echo json_encode(['host' => $host, 'mode' => $mode, 'case' => $case, 'autoload_ns' => $autoload,
    'memory_initial' => $initial, 'memory_autoload' => $afterLoad, 'result' => $result,
    'runtime' => ['php' => PHP_VERSION, 'sapi' => PHP_SAPI, 'pid' => getmypid(), 'binary' => hash_file('sha256', PHP_BINARY),
        'ini' => array_map(fn ($f) => [$f, hash_file('sha256', $f)], array_filter($ini)), 'extensions' => get_loaded_extensions(),
        'opcache' => $opcache !== false && $opcache['opcache_enabled'], 'opcache_hits' => $opcache['opcache_statistics']['hits'] ?? 0,
        'jit' => ini_get('opcache.jit'), 'pcov' => extension_loaded('pcov') ? ini_get('pcov.enabled') : '0', 'memory_limit' => ini_get('memory_limit'),
        'load' => sys_getloadavg()]], JSON_THROW_ON_ERROR).PHP_EOL;
