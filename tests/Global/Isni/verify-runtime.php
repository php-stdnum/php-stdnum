<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Independent full-code aggregates and frozen PRNG outputs; no Composer or optional hosts.
$root = realpath($argv[1] ?? dirname(__DIR__, 3));
if ($root === false) {
    throw new RuntimeException('Missing runtime source tree.');
}
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'Stdnum\\')) {
        require $root.'/src/'.str_replace('\\', '/', substr($class, 7)).'.php';
    }
});
$checks = 0;
$assert = static function (bool $condition, string $label) use (&$checks): void {
    $checks++;
    if (! $condition) {
        throw new RuntimeException('ISNI runtime assertion: '.$label);
    }
};
$fixture = json_decode((string) file_get_contents($root.'/tests/Global/Isni/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
$assert(count($fixture['rows']) === 2008, 'complete independent seed population');
$assert(array_column(array_slice($fixture['rows'], 0, 2000), 'seed') === range(0, 1999), 'exact required seed identities');
$aggregate = static function (#[SensitiveParameter] string $value): int {
    $sum = $value[15] === 'X' ? 10 : (int) $value[15];
    foreach ([10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2] as $index => $weight) {
        $sum += (int) $value[$index] * $weight;
    }

    return $sum;
};
$now = new class ('2026-11-10') extends DateTimeImmutable {
    public function format(string $format): string
    {
        throw new LogicException('Clock inspection is forbidden for this generator.');
    }

    public function getTimestamp(): int
    {
        throw new LogicException('Clock inspection is forbidden for this generator.');
    }

    public function setTimezone(DateTimeZone $timezone): static
    {
        throw new LogicException('Clock inspection is forbidden for this generator.');
    }
};
foreach ($fixture['rows'] as $row) {
    $seed = $row['seed'];
    $expected = $row['isni'];
    $number = null;
    $error = null;
    try {
        $number = Stdnum\Global\Isni::fake(seed: $seed, now: $now);
    } catch (Throwable $caught) {
        $error = $caught;
    }
    $assert($error === null && $number instanceof Stdnum\Global\Isni, 'construction completes without clock inspection');
    $value = $number->compact();
    $assert($value === $expected, 'exact independently expected output');
    $assert(preg_match('/\A[0-9]{15}[0-9X]\z/D', $value) === 1, 'ordinary ASCII width');
    $assert(strlen(substr($value, 0, 15)) === 15, 'fifteen decimal body positions');
    $assert($aggregate($value) % 11 === 1, 'independent complete weighted aggregate');
    $assert(Stdnum\Global\Isni::fake($seed)->compact() === $expected, 'omitted clock and positional seed');
    $assert(Stdnum\Global\Isni::fake(now: null, seed: $seed)->compact() === $expected, 'null clock and repetition');
    $assert(Stdnum\Global\Isni::fake(seed: $seed & 0xFFFFFFFF)->compact() === $expected, 'uint32 normalization');
    $assert(Stdnum\Global\Isni::parse($number->format(Stdnum\Global\IsniFormat::Printed))->compact() === $value, 'printed parser closure');
    $assert(Stdnum\Global\Isni::parse($number->format(Stdnum\Global\IsniFormat::Separated))->compact() === $value, 'separated parser closure');
    $assert((string) $number === $value && $number->jsonSerialize() === $value, 'canonical core serialization');
    $random = new Stdnum\Support\Random($seed);
    $control = new Stdnum\Support\Random($seed);
    $assert(count($row['draws_u32']) === 15, 'complete fifteen-word independent stream');
    foreach ($row['draws_u32'] as $word) {
        $assert($control->nextFloat() === $word / 4294967296, 'independent local draw');
    }
    $assert(Stdnum\Global\Internal\IsniFaker::build($random) === $expected, 'bounded fifteen-draw construction');
    $assert($random->nextFloat() === $control->nextFloat(), 'exact local draw count');
}
foreach ([[], ['seed' => null], [null, null], ['now' => $now]] as $args) {
    mt_srand(19847);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $expectedNext = [mt_rand(), mt_rand()];
    mt_srand(19847);
    $number = Stdnum\Global\Isni::fake(...$args);
    $assert([mt_rand(), mt_rand()] === $expectedNext, 'one global seed draw');
    $assert($number->compact() === Stdnum\Global\Isni::fake(seed: $seed)->compact(), 'global seed forwarded unchanged');
}
mt_srand(19847);
$expectedNext = [mt_rand(), mt_rand()];
mt_srand(19847);
Stdnum\Global\Isni::fake(seed: 42);
$assert([mt_rand(), mt_rand()] === $expectedNext, 'explicit seed preserves global MT');
$oldArgs = ini_set('zend.exception_ignore_args', '0');
$oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
try {
    $marker = 'isni-runtime-private-924817';
    foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check', 'fake'] as $method) {
        $caught = null;
        try {
            $method === '__construct' ? new Stdnum\Global\Isni([$marker]) : Stdnum\Global\Isni::$method([$marker]);
        } catch (TypeError $error) {
            $caught = $error;
        }
        $assert($caught instanceof TypeError, 'native TypeError required');
        $assert(! str_contains((string) $caught, $marker), 'actual trace text protects arguments');
        $frames = array_values(array_filter($caught->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Stdnum\Global\Isni::class));
        $assert(count($frames) === 1 && $frames[0]['args'][0] instanceof SensitiveParameterValue, 'actual raw trace protects arguments');
    }
    foreach ([[Stdnum\Global\Internal\IsniStructure::class, 'normalize'], [Stdnum\Global\Internal\IsniChecksum::class, 'checkDigit'], [Stdnum\Global\Internal\IsniChecksum::class, 'isValid'], [Stdnum\Global\Internal\IsniFaker::class, 'build']] as [$class, $method]) {
        $caught = null;
        try {
            $class::$method([$marker]);
        } catch (TypeError $error) {
            $caught = $error;
        }
        $assert($caught instanceof TypeError, 'helper actual TypeError required');
        $assert(! str_contains((string) $caught, $marker), 'helper printed trace protection');
        $frames = array_values(array_filter($caught->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === $class));
        $assert(count($frames) === 1 && $frames[0]['args'][0] instanceof SensitiveParameterValue, 'helper raw trace protection');
    }
} finally {
    ini_set('zend.exception_ignore_args', $oldArgs);
    ini_set('zend.exception_string_param_max_len', $oldLength);
}
$paths = [];
foreach ([Stdnum\Global\Isni::class, Stdnum\Global\IsniFormat::class, Stdnum\Global\InvalidIsniException::class, Stdnum\Global\Internal\IsniStructure::class, Stdnum\Global\Internal\IsniChecksum::class, Stdnum\Global\Internal\IsniFaker::class, Stdnum\Support\Random::class, Stdnum\Support\Fake::class] as $class) {
    $path = realpath((new ReflectionClass($class))->getFileName());
    $assert($path !== false && str_starts_with($path, $root.'/src/'), 'own actual loaded definition');
    $paths[$class] = ['path' => $path, 'sha256' => hash_file('sha256', $path), 'mode' => fileperms($path) & 0777];
}
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'binary' => PHP_BINARY, 'root' => $root, 'checks' => $checks, 'seeds' => 2008, 'required_seeds' => 2000, 'definitions' => $paths], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n";
