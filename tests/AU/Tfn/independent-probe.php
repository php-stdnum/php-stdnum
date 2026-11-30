<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Observations only. independent-probe.py derives arithmetic and PRNG expectations.
$root = realpath($argv[1]);
if ($root === false) {
    throw new RuntimeException('The TFN observation source tree must exist.');
}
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
require $argv[2];

use Stdnum\AU\Internal\TfnFaker;
use Stdnum\AU\InvalidTfnException;
use Stdnum\AU\Tfn;
use Stdnum\AU\TfnFormat;
use Stdnum\Tests\AU\Tfn\TestVectors;

$paths = [];
foreach ([Tfn::class, TfnFormat::class, InvalidTfnException::class, TfnFaker::class, Stdnum\AU\Internal\TfnChecksum::class, Stdnum\Algorithm\Weighted::class, Stdnum\Support\Random::class, Stdnum\Support\Fake::class, Stdnum\Registry\Registry::class] as $class) {
    $path = realpath((new ReflectionClass($class))->getFileName());
    if (! str_starts_with($path, $root.'/src/')) {
        throw new RuntimeException('The independent TFN observer loaded another source tree.');
    }
    $paths[$class] = ['path' => $path, 'sha256' => hash_file('sha256', $path)];
}

$now = new DateTimeImmutable('2026-11-08T00:30:00+14:00');
$other = new DateTimeImmutable('1850-02-28T23:59:59-12:00');
$seeds = array_merge(range(0, 1999), [PHP_INT_MIN, -4294967296, -42, -1, 2147483648, 4294967295, 4294967296, PHP_INT_MAX]);
$seedRows = [];
foreach ($seeds as $seed) {
    try {
        mt_srand(773481);
        $before = [mt_rand(), mt_rand()];
        mt_srand(773481);
        $number = Tfn::fake(seed: $seed, now: $now);
        $after = [mt_rand(), mt_rand()];
        $value = $number->value();
        $seedRows[] = [
            'seed' => $seed,
            'value' => $value,
            'positional' => Tfn::fake($seed, $now)->value(),
            'normalized' => Tfn::fake(seed: $seed & 0xFFFFFFFF, now: $now)->value(),
            'other_clock' => Tfn::fake(seed: $seed, now: $other)->value(),
            'omitted_clock' => Tfn::fake(seed: $seed)->value(),
            'reason' => Tfn::check($value)?->name,
            'canonical' => Tfn::tryParse($value)?->compact(),
            'raw' => $number->format(TfnFormat::Raw),
            'masked' => $number->format(TfnFormat::Masked),
            'separated' => $number->format(TfnFormat::Separated),
            'before_rng' => $before,
            'after_rng' => $after,
        ];
    } catch (Throwable $exception) {
        // An invalid generated value is data for an independent assertion,
        // so it cannot masquerade as a failed bootstrap or an empty child.
        $seedRows[] = ['seed' => $seed, 'error' => $exception::class];
    }
}

mt_srand(773481);
$chosenSeed = mt_rand(0, 0x7FFFFFFF);
$expectedNext = [mt_rand(), mt_rand()];
mt_srand(773481);
try {
    $unseeded = ['seed' => $chosenSeed, 'value' => Tfn::fake(now: $now)->value(), 'after_rng' => [mt_rand(), mt_rand()], 'before_rng' => $expectedNext];
} catch (Throwable $exception) {
    $unseeded = ['seed' => $chosenSeed, 'error' => $exception::class];
}

$vectors = [];
$mutations = [];
foreach (TestVectors::CHECKSUM as $label => [$value, $sum, $control, $full]) {
    $number = Tfn::tryParse($value);
    $vectors[$label] = [
        'input' => $value, 'sum' => $sum, 'control' => $control, 'full' => $full,
        'reason' => Tfn::check($value)?->name, 'canonical' => $number?->compact(),
        'masked' => $number?->format(TfnFormat::Masked), 'separated' => $number?->format(TfnFormat::Separated),
    ];
    foreach (range(0, strlen($value) - 1) as $position) {
        foreach (range(0, 9) as $digit) {
            if ($value[$position] === (string) $digit) {
                continue;
            }
            $changed = substr_replace($value, (string) $digit, $position, 1);
            $mutations[] = [$label, $position, $digit, $changed, Tfn::check($changed)?->name, Tfn::tryParse($changed)?->compact()];
        }
    }
}
$historical = [];
foreach (TestVectors::HISTORICAL_WIDTH as $label => [$value, $sum]) {
    $number = Tfn::tryParse($value);
    $historical[$label] = [
        'input' => $value, 'sum' => $sum,
        'reason' => Tfn::check($value)?->name, 'canonical' => $number?->compact(),
        'masked' => $number?->format(TfnFormat::Masked), 'separated' => $number?->format(TfnFormat::Separated),
    ];
    foreach (range(0, strlen($value) - 1) as $position) {
        foreach (range(0, 9) as $digit) {
            if ($value[$position] === (string) $digit) {
                continue;
            }
            $changed = substr_replace($value, (string) $digit, $position, 1);
            $mutations[] = [$label, $position, $digit, $changed, Tfn::check($changed)?->name, Tfn::tryParse($changed)?->compact()];
        }
    }
}
$presentations = [];
foreach (TestVectors::PRESENTATION as $label => [$input, $canonical, $masked, $separated]) {
    $number = Tfn::tryParse($input);
    $presentations[$label] = [base64_encode($input), $canonical, $masked, $separated, Tfn::check($input)?->name, $number?->compact(), $number?->format(TfnFormat::Masked), $number?->format(TfnFormat::Separated)];
}
$invalid = [];
foreach (TestVectors::invalid() as $label => [$input, $reason]) {
    $invalid[$label] = [base64_encode($input), $reason->name, Tfn::check($input)?->name, Tfn::tryParse($input)?->compact()];
}
$invalid['original-bound'] = [base64_encode(str_repeat(' ', 120).'123456782'), 'TooLarge', Tfn::check(str_repeat(' ', 120).'123456782')?->name, Tfn::tryParse(str_repeat(' ', 120).'123456782')?->compact()];

echo json_encode([
    'version' => PHP_VERSION, 'paths' => $paths, 'seeds' => $seedRows, 'unseeded' => $unseeded,
    'vectors' => $vectors, 'historical' => $historical, 'mutations' => $mutations, 'presentations' => $presentations, 'invalid' => $invalid,
    'metadata' => Stdnum\Registry\Registry::resolve('au.tfn'),
], JSON_THROW_ON_ERROR);
