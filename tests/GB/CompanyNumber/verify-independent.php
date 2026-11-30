<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Independent structural-domain probe with its own source loader, no vendor and
// no live service. Expectations are the frozen source vectors and explicit ASCII
// component populations, never output from the validator under observation.
$root = realpath($argv[1] ?? dirname(__DIR__, 3));
if ($root === false) {
    throw new RuntimeException('Existing physical source tree required.');
}
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'Stdnum\\') && ! str_starts_with($class, 'Stdnum\\Tests\\')) {
        $file = $root.'/src/'.str_replace('\\', '/', substr($class, 7)).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
require $root.'/tests/GB/CompanyNumber/TestVectors.php';

use Stdnum\GB\CompanyNumber;
use Stdnum\GB\CompanyNumberFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Random;
use Stdnum\Tests\GB\CompanyNumber\TestVectors;

$checks = 0;
$equal = static function (mixed $actual, mixed $expected, string $label) use (&$checks): void {
    $checks++;
    if ($actual !== $expected) {
        throw new RuntimeException('Independent company-number observation differs: '.$label);
    }
};
$equal((new ReflectionClass(CompanyNumber::class))->getFileName(), $root.'/src/GB/CompanyNumber.php', 'own physical source');
foreach (TestVectors::VALID as $label => [$input, $canonical, $mask]) {
    $number = CompanyNumber::parse($input);
    $equal($number->compact(), $canonical, $label.' canonical');
    $equal($number->format(CompanyNumberFormat::Masked), $mask, $label.' mask');
    $equal($number->jsonSerialize(), $canonical, $label.' JSON');
}
foreach (TestVectors::invalid() as $label => [$input, $reason]) {
    $equal(CompanyNumber::check($input), $reason, $label.' reason');
    $equal(CompanyNumber::tryParse($input), null, $label.' nonthrowing parse');
}
// The two-letter prefix domain is intentionally broad. Enumerate all prefix
// pairs and all ASCII suffix symbols at each suffix position independently.
foreach (range('A', 'Z') as $first) {
    foreach (range('A', 'Z') as $second) {
        $value = $first.$second.'073124';
        $equal(CompanyNumber::check($value), null, 'two-letter prefix domain');
        $equal(CompanyNumber::parse(strtolower($value))->compact(), $value, 'ASCII case');
    }
}
$symbols = str_split('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ');
foreach (range(2, 7) as $position) {
    foreach ($symbols as $symbol) {
        $value = 'ZZ073124';
        $value[$position] = $symbol;
        $equal(CompanyNumber::check($value), null, 'suffix position and ASCII alphabet');
    }
}
foreach (range('A', 'Z') as $letter) {
    $equal(CompanyNumber::check($letter.'0731246'), $letter === 'R' ? null : GenericInvalidReason::InvalidComponent, 'one-letter historical prefix scope');
}
foreach (range(1, 8) as $width) {
    $value = str_repeat('7', $width);
    $equal(CompanyNumber::parse($value)->compact(), str_repeat('0', 8 - $width).$value, 'numeric padding width');
}
foreach (range(0, 9) as $digit) {
    $equal(CompanyNumber::check((string) $digit.'7312468'), null, 'all first numeric digits');
}
$equal(CompanyNumber::check(str_repeat(' ', 120).'00007312'), null, '128-byte original boundary');
$equal(CompanyNumber::check(str_repeat(' ', 121).'00007312'), InputRejection::TooLarge, '129-byte original boundary');
foreach (range(0, 1999) as $seed) {
    $value = CompanyNumber::fake(seed: $seed)->compact();
    $equal($value, sprintf('%08d', (new Random($seed))->nextInt(0, 9_999_999)), 'independent existing single RNG draw');
    $equal(strlen($value), 8, 'Faker textual width');
    $equal($value[0], '0', 'qualified Faker subset');
    $equal(CompanyNumber::parse($value)->compact(), $value, 'Faker parse closure');
    $equal(CompanyNumber::fake($seed, new DateTimeImmutable('9999-12-31'))->compact(), $value, 'positional and clock independence');
}
$equal(CompanyNumber::fake(seed: -1)->compact(), CompanyNumber::fake(seed: 0xFFFFFFFF)->compact(), 'normalized seed');
mt_srand(73124);
$next = mt_rand();
mt_srand(73124);
CompanyNumber::fake(seed: 42);
$equal(mt_rand(), $next, 'seeded global RNG');
echo json_encode([
    'php' => PHP_VERSION,
    'checks' => $checks,
    'source' => (new ReflectionClass(CompanyNumber::class))->getFileName(),
    'vectors_sha256' => hash_file('sha256', $root.'/tests/GB/CompanyNumber/TestVectors.php'),
    'completed' => true,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
