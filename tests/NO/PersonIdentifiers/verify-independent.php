<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Observations for verify-independent.py, with a physical source-only autoloader.
$root = realpath($argv[1]);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'Stdnum\\')) {
        $path = $root.'/src/'.str_replace('\\', '/', substr($class, 7)).'.php';
        if (is_file($path)) {
            require $path;
        }
    }
});
require_once $root.'/src/Support/functions.php';
require_once $root.'/src/RO/Cnp/Functions.php';

use Stdnum\NO\DNummer;
use Stdnum\NO\DNummerFormat;
use Stdnum\NO\Fodselsnummer;
use Stdnum\NO\FodselsnummerFormat;
use Stdnum\NO\PersonalChecksumPolicy;

$paths = [];
foreach ([Fodselsnummer::class, DNummer::class, PersonalChecksumPolicy::class, Stdnum\NO\Internal\PersonalNumberChecksum::class, Stdnum\NO\Internal\PersonalNumberComponents::class, Stdnum\NO\Internal\PersonalNumberFaker::class, Stdnum\Support\Fake::class, Stdnum\Support\Random::class, Stdnum\Registry\Registry::class] as $class) {
    $path = realpath((new ReflectionClass($class))->getFileName());
    if (! str_starts_with($path, $root.'/src/')) {
        throw new RuntimeException('Independent Norwegian probe loaded another source tree.');
    }
    $paths[$class] = ['path' => $path, 'sha256' => hash_file('sha256', $path)];
}
$now = new DateTimeImmutable('2026-11-08T00:30:00+14:00');
$other = new DateTimeImmutable('1850-02-28T23:59:59-12:00');
$seeds = array_merge(range(0, 1999), [PHP_INT_MIN, -4294967296, -1, 2147483648, 4294967295, 4294967296, PHP_INT_MAX]);
$rows = [];
$unseeded = [];
$types = [[Fodselsnummer::class, FodselsnummerFormat::class, false], [DNummer::class, DNummerFormat::class, true]];
foreach ($types as [$class, $format, $dNumber]) {
    foreach ($seeds as $seed) {
        mt_srand(1447);
        $expectedNext = mt_rand();
        mt_srand(1447);
        $number = $class::fake(seed: $seed, now: $now);
        $next = mt_rand();
        $value = $number->value();
        $rows[] = [$dNumber, $seed, $value, $class::fake($seed, $now)->value(), $class::fake(seed: $seed, now: $other)->value(), $class::fake(seed: $seed)->value(), $class::check($value)?->name, $class::check($value, checksumPolicy: PersonalChecksumPolicy::Legacy)?->name, $class::parse($value)->compact(), $number->format($format::Raw), $number->format($format::Masked), $next, $expectedNext];
    }
    mt_srand(1447);
    $chosenSeed = mt_rand(0, 0x7FFFFFFF);
    $expectedNext = mt_rand();
    mt_srand(1447);
    $number = $class::fake(now: $now);
    $unseeded[] = [$dNumber, $chosenSeed, $number->value(), mt_rand(), $expectedNext];
}
$vectors = json_decode(file_get_contents($argv[2]), true, flags: JSON_THROW_ON_ERROR)['rows'];
$verdicts = [];
foreach ($vectors as $label => $vector) {
    $class = $vector['d_number'] ? DNummer::class : Fodselsnummer::class;
    $value = $vector['value'];
    $verdicts[$label] = [$value, $class::check($value)?->name, $class::check($value, checksumPolicy: PersonalChecksumPolicy::Legacy)?->name, $class::tryParse($value)?->value()];
}
$exceptions = [];
foreach ($types as [$class]) {
    foreach (['010100 00110', str_repeat('0', 129)] as $value) {
        try {
            $class::parse($value);
            $exceptions[] = null;
        } catch (Stdnum\InvalidNumberException $exception) {
            $exceptions[] = [$value, $exception->value, $exception->reason->name, $exception->getMessage(), $exception->getPrevious()];
        }
    }
}
$metadata = [Stdnum\Registry\Registry::resolve('no.fodselsnummer'), Stdnum\Registry\Registry::resolve('no.d_nummer')];
echo json_encode(['version' => PHP_VERSION, 'rows' => $rows, 'unseeded' => $unseeded, 'verdicts' => $verdicts, 'exceptions' => $exceptions, 'metadata' => $metadata, 'paths' => $paths], JSON_THROW_ON_ERROR);
