<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Independent frozen-output runtime reader; no expectations from production helpers.
$root = realpath($argv[1] ?? dirname(__DIR__, 3));
if ($root === false) {
    throw new RuntimeException('Package path missing.');
}
require $root.'/vendor/autoload.php';

use Stdnum\Global\Gtin13;
use Stdnum\Global\Internal\IsmnFaker;
use Stdnum\Global\Internal\IsmnStructure;
use Stdnum\Global\Ismn;
use Stdnum\Global\IsmnFormat;

$checks = 0;
$verify = static function (bool $ok, string $label) use (&$checks): void {
    $checks++;
    if (! $ok) {
        throw new RuntimeException($label);
    }
};
$classes = [Ismn::class, IsmnFormat::class, IsmnStructure::class, IsmnFaker::class, Gtin13::class];
$paths = [];
foreach ($classes as $class) {
    $path = realpath((new ReflectionClass($class))->getFileName());
    $verify(is_string($path) && str_starts_with($path, $root.'/src/'), 'Own source path escaped.');
    $paths[$class] = $path;
}
$fixture = json_decode(file_get_contents($root.'/tests/Global/Ismn/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
$verify(count($fixture['rows']) === 2008, 'Incomplete seed population.');
foreach ($fixture['rows'] as $index => $row) {
    if ($index < 2000) {
        $verify($row['seed'] === $index, 'Seed partition differs.');
    }
    $expected = $row['ismn'];
    $legacy = 'M'.substr($expected, 4);
    $body = substr($expected, 4, 8);
    $lead = (int) $body[0];
    $width = $lead === 0 ? 3 : ($lead <= 3 ? 4 : ($lead <= 6 ? 5 : ($lead <= 8 ? 6 : 7)));
    $separated = '979-0-'.substr($body, 0, $width).'-'.substr($body, $width).'-'.$expected[12];
    $number = Ismn::fake(seed: $row['seed']);
    $verify($number::class === Ismn::class && $number->compact() === $expected, 'Frozen output differs.');
    $verify($number->format(IsmnFormat::Raw) === $expected, 'Raw output differs.');
    $verify($number->format(IsmnFormat::Legacy) === $legacy, 'Legacy output differs.');
    $verify($number->format(IsmnFormat::Separated) === $separated, 'Separated output differs.');
    $verify($number->format(IsmnFormat::Masked) === '9***********'.$expected[12], 'Mask differs.');
    $verify(Ismn::parse($legacy)->compact() === $expected, 'Legacy parse differs.');
    $verify(Ismn::parse($separated)->compact() === $expected, 'Separated parse differs.');
    $verify(Ismn::parse($expected)->compact() === $expected, 'Raw parse differs.');
    $gtin = $number->toGtin13();
    $verify($gtin::class === Gtin13::class && $gtin->compact() === $expected, 'GTIN view differs.');
    $sum = 0;
    foreach (str_split(strrev($legacy)) as $position => $digit) {
        $sum += ($digit === 'M' ? 3 : (int) $digit) * ($position % 2 === 0 ? 1 : 3);
    }
    $verify($sum % 10 === 0, 'Independent historical control differs.');
}
foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
    foreach ([0, 9790230671187, true, false, null, [], new stdClass()] as $input) {
        $error = null;
        try {
            $method === '__construct' ? new Ismn($input) : Ismn::$method($input);
        } catch (TypeError $caught) {
            $error = $caught;
        }
        $verify($error instanceof TypeError, 'Strict input did not produce TypeError.');
    }
}
echo json_encode(['php' => PHP_VERSION, 'checks' => $checks, 'seeds' => count($fixture['rows']), 'source_paths' => $paths, 'passed' => true], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n";
