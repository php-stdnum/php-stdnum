<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Standalone own-loader probe, driven by frozen independent JSON expectations.
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Internal\IsrcAgencyCodes;
use Stdnum\Global\Internal\IsrcFaker;
use Stdnum\Global\Internal\IsrcPrefixes;
use Stdnum\Global\Internal\IsrcStructure;
use Stdnum\Global\Isrc;
use Stdnum\Global\IsrcFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Random;

$root = realpath($argv[1] ?? dirname(__DIR__, 3));
if ($root === false || ! is_file($root.'/vendor/autoload.php')) {
    throw new RuntimeException('An actual complete package tree with its own autoloader is required.');
}
require $root.'/vendor/autoload.php';
$checks = 0;
$verify = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
$native = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
$faker = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
$verify(count($faker['rows']) === 2010 && count($native['agency_codes']) === 228, 'Independent positive populations must be complete.');
$paths = [];
foreach ([Isrc::class, IsrcFormat::class, IsrcStructure::class, IsrcPrefixes::class, IsrcAgencyCodes::class, IsrcFaker::class, Random::class] as $class) {
    $file = (new ReflectionClass($class))->getFileName();
    $verify(is_string($file) && str_starts_with(realpath($file), $root.'/src/'), 'Every definition must load this physical tree.');
    $paths[$class] = ['path' => realpath($file), 'sha256' => hash_file('sha256', $file), 'mode' => decoct(fileperms($file) & 0777)];
}
$firsts = [];
$lasts = [];
$endpoints = [];
foreach ($faker['rows'] as $index => $row) {
    if ($index < 2000) {
        $verify($row['seed'] === $index, 'Seeds zero through 1999 must execute exactly once.');
    }
    $number = Isrc::fake(seed: $row['seed']);
    $raw = $number->compact();
    $verify($raw === $row['isrc'], 'Exact independent seed output must match.');
    $verify(Isrc::fake($row['seed'], null)->compact() === $raw, 'Positional repeat and null clock must preserve output.');
    $verify(Isrc::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact() === $raw, 'Signed/extreme seeds must map to uint32.');
    $verify(Isrc::parse($raw)->compact() === $raw && Isrc::check($raw) === null, 'Native closure must hold within its structural scope.');
    $verify(preg_match('/\AUSAAA20[0-9]{5}\z/D', $raw) === 1, 'Sampling prefix/year and designation width must be exact.');
    $verify($number->format(IsrcFormat::Separated) === 'US-AAA-20-'.substr($raw, 7), 'Leading designation zeros must survive formatting.');
    $verify($number->format(IsrcFormat::Masked) === 'U**********'.$raw[11], 'Native masking must retain only its declared window.');
    $verify(json_encode($number) === '"'.$raw.'"', 'Core JSON must retain canonical text.');
    $random = new Random($row['seed']);
    $verify($random->nextFloat() === $row['draws_u32'][0] / 4294967296, 'Independent first PRNG word must match.');
    $stream = new Random($row['seed']);
    $verify(IsrcFaker::build($stream) === $raw, 'Supplied local stream must produce the same code.');
    $verify($stream->nextFloat() === $random->nextFloat(), 'Construction must consume precisely one local draw.');
    $firsts[$raw[7]] = true;
    $lasts[$raw[11]] = true;
    $endpoints[substr($raw, 7)] = true;
}
$verify(count($firsts) === 10 && count($lasts) === 10 && isset($endpoints['00000'], $endpoints['99999']), 'Both designation boundaries and every endpoint digit must execute.');
foreach (range('A', 'Z') as $first) {
    foreach (range('A', 'Z') as $second) {
        $agency = $first.$second;
        $expected = in_array($agency, $native['agency_codes'], true) ? null : GenericInvalidReason::InvalidComponent;
        $verify(Isrc::check($agency.'A0Z2500000') === $expected, 'Every two-letter combination must follow qualified membership.');
    }
}
foreach (range(0, 99) as $year) {
    $digits = str_pad((string) $year, 2, '0', STR_PAD_LEFT);
    $verify(Isrc::check('USAAA'.$digits.'00000') === null, 'Reference-year digits must not infer century or future date.');
    $verify(Isrc::check('TCABC'.$digits.'00000') === ($year < 26 ? null : GenericInvalidReason::InvalidComponent), 'TC must use its exact bounded numeric restriction.');
}
$clock = new class ('1900-01-01') extends DateTimeImmutable {
    public function format(string $format): string
    {
        throw new LogicException('Clock inspection is forbidden in this structural probe.');
    }

    public function getTimestamp(): int
    {
        throw new LogicException('Timestamp inspection is forbidden in this structural probe.');
    }

    public function setTimezone(DateTimeZone $timezone): static
    {
        throw new LogicException('Clock normalization is forbidden in this structural probe.');
    }
};
foreach ([null, $clock, new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), new DateTimeImmutable('9999-12-31')] as $now) {
    $verify(Isrc::fake(seed: 42, now: $now)->compact() === $faker['rows'][42]['isrc'], 'Omitted/null/extreme/hostile clocks must not change sampling.');
}
foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
    mt_srand(683719);
    $expected = [mt_rand(), mt_rand(), mt_rand()];
    mt_srand(683719);
    Isrc::fake(seed: $seed);
    $verify([mt_rand(), mt_rand(), mt_rand()] === $expected, 'Explicit seed must preserve global MT.');
}
foreach ([[], ['seed' => null], [null, null], ['now' => $clock]] as $args) {
    mt_srand(683719);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $expected = [mt_rand(), mt_rand(), mt_rand()];
    mt_srand(683719);
    $raw = Isrc::fake(...$args)->compact();
    $verify([mt_rand(), mt_rand(), mt_rand()] === $expected, 'Null seed must consume precisely one global draw.');
    $verify($raw === Isrc::fake(seed: $seed)->compact(), 'Null-seed output must derive from that exact seed.');
}
$verify(Isrc::check(str_repeat(' ', 116).'USAAA2000000') === null, 'Original 128-byte boundary must accept.');
$verify(Isrc::check(str_repeat(' ', 117).'USAAA2000000') === InputRejection::TooLarge, 'Original 129-byte bound must precede trimming.');
$oldArgs = ini_set('zend.exception_ignore_args', '0');
$oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
$marker = 'private-isrc-runtime-472150';
try {
    $badCalls = [
        static fn () => new Isrc([$marker]),
        static fn () => Isrc::parse([$marker]),
        static fn () => Isrc::tryParse([$marker]),
        static fn () => Isrc::isValid([$marker]),
        static fn () => Isrc::check([$marker]),
        static fn () => Isrc::fake(seed: [$marker]),
        static fn () => Isrc::fake(now: [$marker]),
        static fn () => Isrc::parse('USAAA2000000')->format([$marker]),
        static fn () => IsrcFaker::build([$marker]),
        static fn () => IsrcStructure::normalize([$marker]),
        static fn () => IsrcPrefixes::isValid([$marker]),
        static fn () => IsrcAgencyCodes::contains([$marker]),
    ];
    foreach ($badCalls as $invoke) {
        $error = null;
        try {
            $invoke();
        } catch (TypeError $caught) {
            $error = $caught;
        }
        $verify($error instanceof TypeError, 'Native/helper misuse must raise an actual TypeError.');
        $verify(! str_contains((string) $error, $marker), 'TypeError printable trace must redact the marker.');
        foreach ($error->getTrace() as $frame) {
            if (str_starts_with($frame['class'] ?? '', 'Stdnum\\')) {
                foreach ($frame['args'] ?? [] as $argument) {
                    $verify($argument instanceof SensitiveParameterValue, 'Every native/helper argument in the actual TypeError trace must be sensitive.');
                }
            }
        }
    }
} finally {
    ini_set('zend.exception_ignore_args', $oldArgs);
    ini_set('zend.exception_string_param_max_len', $oldLength);
}
echo json_encode(['passed' => true, 'php' => PHP_VERSION, 'php_binary' => PHP_BINARY, 'root' => $root, 'checks' => $checks,
    'seeds' => count($faker['rows']), 'agency_pairs' => 676, 'loaded_sources' => $paths,
    'fixture_sha256' => hash_file('sha256', __DIR__.'/faker.generated.json'), 'assignment_claim' => false], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n";
