<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Composer\Autoload\ClassLoader;
use Stdnum\DE\Vat;
use Stdnum\DE\WIdNr;
use Stdnum\Detection\Scope;
use Stdnum\EU\Eori;
use Stdnum\Global\Iban;
use Stdnum\Global\Isbn13;
use Stdnum\Iso;
use Stdnum\Registry\Registry;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\Stdnum;

require __DIR__.'/release-workloads.php';

function probeCheck(bool $valid, string $stage): void
{
    if (! $valid) {
        throw new RuntimeException('Unexpected result or installation at '.$stage);
    }
}

/** Each operation releases its result. The stream fixture is ready before the measurement begins. */
function releaseStages(string $autoload): Generator
{
    $now = new DateTimeImmutable('2026-06-15T12:00:00Z');
    yield 'baseline' => static fn (): bool => true;
    yield 'autoload' => static fn (): bool => (require $autoload) instanceof ClassLoader;
    yield 'direct' => static fn (): bool => Vat::isValid('DE'.RELEASE_VAT);
    yield 'several' => static fn (): bool => Isbn13::isValid(RELEASE_ISBN)
        && Iban::isValid(RELEASE_IBAN_DE) && Iban::isValid(RELEASE_IBAN_RO)
        && Cnp::isValid(RELEASE_CNP, $now);
    yield 'registry' => static fn (): bool => count(Registry::all()) === 606;
    yield 'country' => static fn (): bool =>
        array_column(Stdnum::detect('DE'.RELEASE_VAT, Scope::country(Iso::DE), $now)->all(), 'id')
            === [Vat::class, WIdNr::class];
    yield 'everything' => static fn (): bool =>
        array_column(Stdnum::detect('DE'.RELEASE_VAT, Scope::everything(), $now)->all(), 'id')
            === [Vat::class, WIdNr::class, Eori::class];
    foreach ([1000, 10000] as $size) {
        $run = releaseBatch($size, $now);
        yield 'stream'.$size => static fn (): bool => $run() === intdiv($size, 2);
    }
}

/** Reset the PHP peaks per stage. Linux process high-water is cumulative from process launch. */
function releaseMemory(string $stage, Closure $operation): array
{
    $beforeUsed = memory_get_usage();
    $beforeReserved = memory_get_usage(true);
    memory_reset_peak_usage();
    probeCheck($operation(), $stage);
    $used = memory_get_usage();
    $reserved = memory_get_usage(true);
    $peakUsed = memory_get_peak_usage();
    $peakReserved = memory_get_peak_usage(true);
    $status = file_get_contents('/proc/self/status');
    probeCheck($status !== false && preg_match('/^VmRSS:\s+(\d+) kB$/m', $status, $rss) === 1
        && preg_match('/^VmHWM:\s+(\d+) kB$/m', $status, $hwm) === 1, 'Linux process counters');

    return [
        'before_used' => $beforeUsed, 'before_reserved' => $beforeReserved,
        'used' => $used, 'reserved' => $reserved, 'peak_used' => $peakUsed, 'peak_reserved' => $peakReserved,
        'rss' => (int) $rss[1] * 1024, 'hwm' => (int) $hwm[1] * 1024,
    ];
}

/** Collect actual new names in a different process from the heap and RSS samples. */
function releaseLoads(string $stage, Closure $operation, string $vendor): array
{
    $classes = get_declared_classes();
    $included = get_included_files();
    probeCheck($operation(), $stage);
    $added = array_values(array_diff(get_declared_classes(), $classes));
    $files = [];
    foreach (array_diff(get_included_files(), $included) as $path) {
        probeCheck(str_starts_with($path, $vendor.'/'), $stage.' include');
        $files[] = substr($path, strlen($vendor) + 1);
    }
    $package = 'php-stdnum/php-stdnum/';
    $expected = match ($stage) {
        'autoload' => ['autoload.php', $package.'src/Support/functions.php', $package.'src/RO/Cnp/Functions.php'],
        'direct' => [$package.'src/DE/Vat.php'],
        'several' => [$package.'src/Global/Isbn13.php', $package.'src/Global/Iban.php', $package.'src/RO/Cnp/Cnp.php',
            $package.'resources/bank/iban-profiles.generated.php'],
        'registry' => [$package.'src/Registry/Registry.php', $package.'resources/registry/manifest.generated.php'],
        default => [],
    };
    probeCheck(array_diff($expected, $files) === [], $stage.' includes');
    if ($stage === 'direct' || $stage === 'several') {
        probeCheck(! class_exists(Registry::class, false), $stage.' lazy registry');
    }

    return ['classes' => $added, 'files' => $files];
}

if ($argc !== 3 || ! in_array($argv[2], ['autoload', 'direct', 'registry', 'memory', 'loads'], true)) {
    throw new InvalidArgumentException('Usage: php release-probe.php AUTOLOAD autoload|direct|registry|memory|loads');
}
$autoload = realpath($argv[1]);
probeCheck($autoload !== false && basename($autoload) === 'autoload.php', 'autoload path');
$mode = $argv[2];

if ($mode === 'memory' || $mode === 'loads') {
    // Stream each small heap sample immediately. Retaining earlier samples would inflate later baselines.
    echo '{';
    foreach (releaseStages($autoload) as $stage => $operation) {
        $sample = $mode === 'memory'
            ? releaseMemory($stage, $operation)
            : releaseLoads($stage, $operation, dirname($autoload));
        echo $stage === 'baseline' ? '' : ',', json_encode($stage, JSON_THROW_ON_ERROR), ':',
        json_encode($sample, JSON_THROW_ON_ERROR);
        unset($sample, $operation);
    }
    echo '}', PHP_EOL;

    exit;
}

$start = hrtime(true);
$loader = require $autoload;
$ns = hrtime(true) - $start;
probeCheck($loader instanceof ClassLoader, 'autoload');
if ($mode === 'direct') {
    $start = hrtime(true);
    $result = Vat::isValid('DE'.RELEASE_VAT);
    $ns = hrtime(true) - $start;
    probeCheck($result, $mode);
} elseif ($mode === 'registry') {
    $start = hrtime(true);
    $entries = Registry::all();
    $ns = hrtime(true) - $start;
    probeCheck(count($entries) === 606, $mode);
}

echo json_encode(['ns' => $ns], JSON_THROW_ON_ERROR), PHP_EOL;
