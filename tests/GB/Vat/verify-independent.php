<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Own-loader, finite-domain GB VAT probe; no vendor, oracle code or network.
// Frozen vectors and explicit official equations are independent of the observed
// implementation. Usage: php verify-independent.php [PHYSICAL_REPOSITORY].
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
require $root.'/tests/GB/Vat/TestVectors.php';

use Stdnum\Contract\Corroboration;
use Stdnum\GB\Vat;
use Stdnum\GB\VatFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Random;
use Stdnum\Tests\GB\Vat\TestVectors;

$checks = 0;
$equal = static function (mixed $actual, mixed $expected, string $label) use (&$checks): void {
    $checks++;
    if ($actual !== $expected) {
        throw new RuntimeException('Independent GB VAT observation differs: '.$label);
    }
};
$sum = static function (string $body): int {
    return 8 * (ord($body[0]) - 48) + 7 * (ord($body[1]) - 48)
        + 6 * (ord($body[2]) - 48) + 5 * (ord($body[3]) - 48)
        + 4 * (ord($body[4]) - 48) + 3 * (ord($body[5]) - 48) + 2 * (ord($body[6]) - 48);
};
$equal((new ReflectionClass(Vat::class))->getFileName(), $root.'/src/GB/Vat.php', 'own physical source');
foreach (TestVectors::VALID as $label => [$input, $canonical, $mask, $separated, $numeric]) {
    $number = Vat::parse($input);
    $equal($number->compact(), $canonical, $label.' canonical');
    $equal($number->format(VatFormat::Masked), $mask, $label.' mask');
    $equal($number->format(VatFormat::Separated), $separated, $label.' separated');
    $equal(Vat::parse($separated)->compact(), $canonical, $label.' separated closure');
    $equal($number->jsonSerialize(), $canonical, $label.' JSON');
    $equal($number->corroborations(), $numeric ? [Corroboration::Checksum] : [], $label.' branch evidence');
}
foreach (TestVectors::invalid() as $label => [$input, $reason]) {
    $equal(Vat::check($input), $reason, $label.' reason');
    $equal(Vat::tryParse($input), null, $label.' nonthrowing parse');
}
// Exhaust every control pair on 256 independently chosen deterministic bodies.
// This includes both checksum alternatives without using the new calculate().
foreach (range(0, 255) as $offset) {
    $body = sprintf('%07d', 2_000_000 + $offset * 27_413);
    $weighted = $sum($body);
    foreach (range(0, 99) as $pair) {
        $expected = ($weighted + $pair) % 97 === 0 || ($weighted + $pair + 55) % 97 === 0;
        $core = $body.sprintf('%02d', $pair);
        $equal(Vat::isValid($core), $expected, 'complete numeric pair domain');
    }
}
// All decimal boundaries in the two non-checksummed historical series.
foreach (range(0, 999) as $suffix) {
    $digits = sprintf('%03d', $suffix);
    $equal(Vat::check('GD'.$digits), $suffix < 500 ? null : GenericInvalidReason::InvalidComponent, 'complete GD range');
    $equal(Vat::check('HA'.$digits), $suffix >= 500 ? null : GenericInvalidReason::InvalidComponent, 'complete HA range');
    $branch = 'GB434031494'.$digits;
    $equal(Vat::parse($branch)->compact(), $branch, 'complete exact branch suffix preservation');
    $equal(Vat::check('GB434031495'.$digits), GenericInvalidReason::InvalidChecksum, 'complete branch checksum refusal');
}
$equal(Vat::check(str_repeat(' ', 117).'GB434031494'), null, '128-byte original boundary');
$equal(Vat::check(str_repeat(' ', 118).'GB434031494'), InputRejection::TooLarge, '129-byte original boundary');
foreach (range(0, 1999) as $seed) {
    $value = Vat::fake(seed: $seed)->compact();
    $body = substr($value, 2, 7);
    $equal($body, (string) (new Random($seed))->nextInt(2_000_000, 8_999_999), 'single existing bounded draw');
    $equal(substr($value, 0, 2), 'GB', 'national canonical prefix');
    $equal(strlen($value), 11, 'normal subset only');
    $equal(($sum($body) + (int) substr($value, 9, 2)) % 97, 0, 'complete constructive MOD97');
    $equal(Vat::parse($value)->compact(), $value, 'Faker exact parse closure');
    $equal(Vat::fake($seed, new DateTimeImmutable('9999-12-31'))->compact(), $value, 'clock-independent positional repetition');
}
$equal(Vat::fake(seed: -1)->compact(), Vat::fake(seed: 0xFFFFFFFF)->compact(), 'normalized seed');
mt_srand(73124);
$next = mt_rand();
mt_srand(73124);
Vat::fake(seed: 42);
$equal(mt_rand(), $next, 'seeded global RNG');
mt_srand(73124);
$chosenSeed = mt_rand(0, 0x7FFFFFFF);
$next = mt_rand();
mt_srand(73124);
$unseeded = Vat::fake()->compact();
$equal($unseeded, Vat::fake(seed: $chosenSeed)->compact(), 'unseeded exact chosen seed');
$equal(mt_rand(), $next, 'unseeded exact global RNG');
echo json_encode([
    'php' => PHP_VERSION,
    'checks' => $checks,
    'source' => (new ReflectionClass(Vat::class))->getFileName(),
    'vectors_sha256' => hash_file('sha256', $root.'/tests/GB/Vat/TestVectors.php'),
    'completed' => true,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
