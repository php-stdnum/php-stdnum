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
        throw new RuntimeException('ISWC runtime assertion: '.$label);
    }
};
$fixture = json_decode((string) file_get_contents($root.'/tests/Global/Iswc/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
$assert(count($fixture['rows']) === 2010, 'complete independent seed population');
$assert(array_column(array_slice($fixture['rows'], 0, 2000), 'seed') === range(0, 1999), 'exact required seed identities');
$aggregate = static function (#[SensitiveParameter] string $value): int {
    $sum = 1 + (int) $value[10];
    for ($index = 1; $index <= 9; $index++) {
        $sum += $index * (int) $value[$index];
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
    $expected = $row['iswc'];
    $number = null;
    $error = null;
    try {
        $number = Stdnum\Global\Iswc::fake(seed: $seed, now: $now);
    } catch (Throwable $caught) {
        $error = $caught;
    }
    $assert($error === null && $number instanceof Stdnum\Global\Iswc, 'construction completes without clock inspection');
    $value = $number->compact();
    $assert($value === $expected, 'exact independently expected output');
    $assert(preg_match('/\AT[0-9]{10}\z/D', $value) === 1, 'ordinary ASCII width');
    $assert((int) substr($value, 1, 9) >= 1 && (int) substr($value, 1, 9) <= 999999999, 'positive source domain');
    $assert($aggregate($value) % 10 === 0, 'independent complete weighted aggregate');
    $assert(Stdnum\Global\Iswc::fake($seed)->compact() === $expected, 'omitted clock and positional seed');
    $assert(Stdnum\Global\Iswc::fake(now: null, seed: $seed)->compact() === $expected, 'null clock and repetition');
    $assert(Stdnum\Global\Iswc::fake(seed: $seed & 0xFFFFFFFF)->compact() === $expected, 'uint32 normalization');
    $assert(Stdnum\Global\Iswc::parse($number->format(Stdnum\Global\IswcFormat::Printed))->compact() === $value, 'printed parser closure');
    $assert(Stdnum\Global\Iswc::parse($number->format(Stdnum\Global\IswcFormat::Separated))->compact() === $value, 'separated parser closure');
    $assert((string) $number === $value && $number->jsonSerialize() === $value, 'canonical core serialization');
    $random = new Stdnum\Support\Random($seed);
    $control = new Stdnum\Support\Random($seed);
    $assert($control->nextFloat() === $row['draws_u32'][0] / 4294967296, 'independent first local draw');
    $assert(Stdnum\Global\Internal\IswcFaker::build($random) === $expected, 'single-stream construction');
    $assert($random->nextFloat() === $control->nextFloat(), 'exact local draw count');
}
foreach ([[], ['seed' => null], [null, null], ['now' => $now]] as $args) {
    mt_srand(19847);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $expectedNext = [mt_rand(), mt_rand()];
    mt_srand(19847);
    $number = Stdnum\Global\Iswc::fake(...$args);
    $assert([mt_rand(), mt_rand()] === $expectedNext, 'one global seed draw');
    $assert($number->compact() === Stdnum\Global\Iswc::fake(seed: $seed)->compact(), 'global seed forwarded unchanged');
}
mt_srand(19847);
$expectedNext = [mt_rand(), mt_rand()];
mt_srand(19847);
Stdnum\Global\Iswc::fake(seed: 42);
$assert([mt_rand(), mt_rand()] === $expectedNext, 'explicit seed preserves global MT');
$oldArgs = ini_set('zend.exception_ignore_args', '0');
$oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
try {
    $marker = 'iswc-runtime-private-924817';
    foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check', 'fake'] as $method) {
        $caught = null;
        try {
            $method === '__construct' ? new Stdnum\Global\Iswc([$marker]) : Stdnum\Global\Iswc::$method([$marker]);
        } catch (TypeError $error) {
            $caught = $error;
        }
        $assert($caught instanceof TypeError, 'native TypeError required');
        $assert(! str_contains((string) $caught, $marker), 'actual trace text protects arguments');
        $frames = array_values(array_filter($caught->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Stdnum\Global\Iswc::class));
        $assert(count($frames) === 1 && $frames[0]['args'][0] instanceof SensitiveParameterValue, 'actual raw trace protects arguments');
    }
} finally {
    ini_set('zend.exception_ignore_args', $oldArgs);
    ini_set('zend.exception_string_param_max_len', $oldLength);
}
$paths = [];
foreach ([Stdnum\Global\Iswc::class, Stdnum\Global\IswcFormat::class, Stdnum\Global\InvalidIswcException::class, Stdnum\Global\Internal\IswcStructure::class, Stdnum\Global\Internal\IswcChecksum::class, Stdnum\Global\Internal\IswcFaker::class, Stdnum\Support\Random::class, Stdnum\Support\Fake::class] as $class) {
    $path = realpath((new ReflectionClass($class))->getFileName());
    $assert($path !== false && str_starts_with($path, $root.'/src/'), 'own actual loaded definition');
    $paths[$class] = ['path' => $path, 'sha256' => hash_file('sha256', $path), 'mode' => fileperms($path) & 0777];
}
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'binary' => PHP_BINARY, 'root' => $root, 'checks' => $checks, 'seeds' => 2010, 'required_seeds' => 2000, 'definitions' => $paths], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n";
