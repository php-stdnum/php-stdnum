<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Faker\Factory;
use Stdnum\DE\Passport;
use Stdnum\DE\Postleitzahl;
use Stdnum\DE\Vat;
use Stdnum\DE\VatFormat;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\FakerPHP\IdentifierProvider;
use Stdnum\Gs1\ElementString;
use Stdnum\Gs1\Representation;
use Stdnum\Gs1\Validation;
use Stdnum\Iso;
use Stdnum\Laravel\Rules\IdentifierRule;
use Stdnum\Registry\Registry;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\Symfony\Form\DataTransformer\IdentifierToStringTransformer;

if ($argc !== 4 || ! in_array($argv[3], ['core', 'adapters', 'fakerphp'], true)) {
    throw new InvalidArgumentException('Usage: php measure.php AUTOLOAD PACKAGE_ROOT core|adapters|fakerphp');
}
$autoload = realpath($argv[1]);
$root = realpath($argv[2]);
if ($autoload === false || $root === false) {
    throw new RuntimeException('Missing measured installation.');
}

$start = hrtime(true);
require $autoload;
$loaded = hrtime(true);
$registry = Registry::all();
$discovered = hrtime(true);
if (count($registry) === 0 || (new ReflectionClass(Registry::class))->getFileName() !== $root.'/src/Registry/Registry.php') {
    throw new RuntimeException('Registry did not load from the selected physical package.');
}

$now = new DateTimeImmutable('2026-06-15T12:00:00Z');
$native = Vat::fake(seed: 42, now: $now);
$value = $native->compact();
$separated = 'DE'.$native->format(VatFormat::Separated);
$message = '(3102)001234(426)250(10)0LOT(10)0LOT';
$mode = $argv[3];
if ($mode === 'core') {
    $detector = new Detector();
    $scope = Scope::country(Iso::DE);
    $workloads = [
        'registry_resolve' => [2000, fn () => Registry::resolve('de.vat')['class'] === Vat::class],
        'direct_validation' => [2000, fn () => Vat::isValid($value)],
        'normalize_format' => [2000, fn () => Vat::parse($separated)->format(VatFormat::Separated) === $native->format(VatFormat::Separated)],
        'detect_de' => [250, fn () => count($detector->detect($value, $scope, $now)) > 0],
        'native_generation' => [2000, fn () => Vat::fake(seed: 42, now: $now)->compact() === $value],
        'clock_generation' => [1000, fn () => Cnp::fake(seed: 42, now: $now) instanceof Cnp],
        'postal_generation' => [2000, fn () => Postleitzahl::fake(seed: 42, now: $now) instanceof Postleitzahl],
        'passport_generation' => [2000, fn () => Passport::fake(seed: 42, now: $now) instanceof Passport],
        'gs1_parse_encode' => [1000, fn () => ElementString::parse($message, Representation::Parenthesized, Validation::Structural)->encode(Representation::Parenthesized) === $message],
    ];
} elseif ($mode === 'adapters') {
    $rule = IdentifierRule::for('de.vat', now: $now);
    $transformer = new IdentifierToStringTransformer('de.vat', now: $now);
    $workloads = [
        'laravel_rule' => [2000, fn () => $rule->failureCode($value) === null],
        'symfony_form' => [2000, fn () => $transformer->transform($transformer->reverseTransform($value)) === $value],
    ];
} else {
    $faker = Factory::create('en_US');
    $faker->addProvider(new IdentifierProvider());
    $workloads = ['fakerphp_delegation' => [2000, fn () => $faker->format('stdnumIdentifier', ['de.vat', 42, $now])->compact() === $value]];
}

$rows = [];
foreach ($workloads as $name => [$iterations, $operation]) {
    $run = static function (int $count) use ($operation, $name): void {
        for ($i = 0; $i < $count; $i++) {
            if (! $operation()) {
                throw new RuntimeException('Unexpected operation result for '.$name);
            }
        }
    };
    $run(100);
    $samples = [];
    for ($batch = 0; $batch < 7; $batch++) {
        $before = hrtime(true);
        $run($iterations);
        $samples[] = (hrtime(true) - $before) / $iterations;
    }
    $rows[$name] = ['iterations' => $iterations, 'batch_mean_ns' => $samples];
}

echo json_encode([
    'php' => PHP_VERSION, 'package' => $root, 'autoload' => $autoload, 'mode' => $mode,
    'registry_size' => count($registry), 'autoload_ns' => $loaded - $start,
    'first_registry_ns' => $discovered - $loaded, 'peak_bytes' => memory_get_peak_usage(true),
    'warmup_iterations' => 100, 'workloads' => $rows,
], JSON_THROW_ON_ERROR).PHP_EOL;
