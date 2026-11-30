<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Observations only. independent-probe.py derives arithmetic and PRNG expectations.
$root = realpath($argv[1]);
if ($root === false) {
    throw new RuntimeException('The SIN observation source tree must exist.');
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

use Stdnum\CA\Internal\SinFaker;
use Stdnum\CA\InvalidSinException;
use Stdnum\CA\Sin;
use Stdnum\CA\SinFormat;
use Stdnum\Tests\CA\Sin\TestVectors;

$paths = [];
foreach ([Sin::class, SinFormat::class, InvalidSinException::class, SinFaker::class, Stdnum\Algorithm\Luhn::class, Stdnum\Support\Random::class, Stdnum\Support\Fake::class, Stdnum\Registry\Registry::class] as $class) {
    $path = realpath((new ReflectionClass($class))->getFileName());
    if (! str_starts_with($path, $root.'/src/')) {
        throw new RuntimeException('The independent SIN observer loaded another source tree.');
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
        $number = Sin::fake(seed: $seed, now: $now);
        $after = [mt_rand(), mt_rand()];
        $value = $number->value();
        $seedRows[] = [
            'seed' => $seed,
            'value' => $value,
            'positional' => Sin::fake($seed, $now)->value(),
            'normalized' => Sin::fake(seed: $seed & 0xFFFFFFFF, now: $now)->value(),
            'other_clock' => Sin::fake(seed: $seed, now: $other)->value(),
            'omitted_clock' => Sin::fake(seed: $seed)->value(),
            'reason' => Sin::check($value)?->name,
            'canonical' => Sin::tryParse($value)?->compact(),
            'raw' => $number->format(SinFormat::Raw),
            'masked' => $number->format(SinFormat::Masked),
            'separated' => $number->format(SinFormat::Separated),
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
    $unseeded = ['seed' => $chosenSeed, 'value' => Sin::fake(now: $now)->value(), 'after_rng' => [mt_rand(), mt_rand()], 'before_rng' => $expectedNext];
} catch (Throwable $exception) {
    $unseeded = ['seed' => $chosenSeed, 'error' => $exception::class];
}

$vectors = [];
$mutations = [];
foreach (TestVectors::CHECKSUM as $label => [$value, $sum, $control]) {
    $number = Sin::tryParse($value);
    $vectors[$label] = [
        'input' => $value, 'sum' => $sum, 'control' => $control,
        'reason' => Sin::check($value)?->name, 'canonical' => $number?->compact(),
        'masked' => $number?->format(SinFormat::Masked), 'separated' => $number?->format(SinFormat::Separated),
    ];
    foreach (range(0, 8) as $position) {
        foreach (range(0, 9) as $digit) {
            if ($value[$position] === (string) $digit) {
                continue;
            }
            $changed = substr_replace($value, (string) $digit, $position, 1);
            $mutations[] = [$label, $position, $digit, $changed, Sin::check($changed)?->name, Sin::tryParse($changed)?->compact()];
        }
    }
}
$presentations = [];
foreach (TestVectors::PRESENTATION as $label => [$input, $canonical, $masked, $separated]) {
    $number = Sin::tryParse($input);
    $presentations[$label] = [base64_encode($input), $canonical, $masked, $separated, Sin::check($input)?->name, $number?->compact(), $number?->format(SinFormat::Masked), $number?->format(SinFormat::Separated)];
}
$invalid = [];
foreach (TestVectors::invalid() as $label => [$input, $reason]) {
    $invalid[$label] = [base64_encode($input), $reason->name, Sin::check($input)?->name, Sin::tryParse($input)?->compact()];
}
$invalid['original-bound'] = [base64_encode(str_repeat(' ', 120).'123456782'), 'TooLarge', Sin::check(str_repeat(' ', 120).'123456782')?->name, Sin::tryParse(str_repeat(' ', 120).'123456782')?->compact()];

echo json_encode([
    'version' => PHP_VERSION, 'paths' => $paths, 'seeds' => $seedRows, 'unseeded' => $unseeded,
    'vectors' => $vectors, 'mutations' => $mutations, 'presentations' => $presentations, 'invalid' => $invalid,
    'metadata' => Stdnum\Registry\Registry::resolve('ca.sin'),
], JSON_THROW_ON_ERROR);
