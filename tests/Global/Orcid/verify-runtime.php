<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Independent frozen PRNG words and weighted control; no ORCID network service.
use Stdnum\Contract\Fakeable;
use Stdnum\Global\Internal\OrcidFaker;
use Stdnum\Global\Orcid;
use Stdnum\Global\OrcidFormat;
use Stdnum\Registry\Registry;
use Stdnum\Support\Random;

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
        throw new RuntimeException('ORCID independent runtime check failed: '.$label);
    }
};
$paths = [];
foreach ([Orcid::class, OrcidFaker::class, Random::class, Stdnum\Registry\FakerQualityGenerator::class] as $class) {
    $path = (new ReflectionClass($class))->getFileName();
    $assert(is_string($path) && str_starts_with(realpath($path), realpath($root).'/src/'), 'actual own-source definition');
    $paths[$class] = $path;
}
$fixture = json_decode(file_get_contents($root.'/tests/Global/Orcid/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
$assert($fixture['schema_version'] === 1 && $fixture['algorithm'] === 'mulberry32' && $fixture['local_draws'] === 7, 'exact fixture arithmetic');
$assert($fixture['prefix'] === '00000002' && $fixture['digit_range'] === [0, 9], 'exact construction domain');
$seeds = array_merge(range(0, 1999), [-1, -42, 2147483648, 4294967295, 4294967296, 4294967338, PHP_INT_MIN, PHP_INT_MAX]);
$assert(count($fixture['rows']) === 2008 && array_column($fixture['rows'], 'seed') === $seeds, 'complete exact seed population');
$assert(is_subclass_of(Orcid::class, Fakeable::class), 'actual capability');
$weights = [10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2];
$controls = [];
$ignored = new DateTimeImmutable('1800-01-01T00:00:00-12:00');
foreach ($fixture['rows'] as $row) {
    $seed = $row['seed'];
    $number = Orcid::fake(seed: $seed, now: $ignored);
    $raw = $number->compact();
    $assert($number::class === Orcid::class && $raw === $row['orcid'], 'exact independently computed output');
    $assert(preg_match('/\A00000002[0-9]{7}[0-9X]\z/D', $raw) === 1, 'finite prefix and seven independent positions');
    $sum = $raw[15] === 'X' ? 10 : (int) $raw[15];
    foreach ($weights as $index => $weight) {
        $sum += (int) $raw[$index] * $weight;
    }
    $assert($sum % 11 === 1, 'independent complete aggregate');
    $assert(Orcid::fake($seed, null)->compact() === $raw && Orcid::fake(seed: $seed)->compact() === $raw, 'positional/null/omitted clock repeatability');
    $assert(Orcid::fake(seed: $seed & 0xFFFFFFFF)->compact() === $raw, 'uint32 normalization');
    $assert(Orcid::parse($raw)->compact() === $raw && Orcid::isValid($raw), 'parser closure supplemental only');
    $uri = 'https://orcid.org/'.implode('-', str_split($raw, 4));
    $assert($number->format(OrcidFormat::Uri) === $uri && Orcid::parse($uri)->compact() === $raw, 'canonical URI roundtrip');
    $assert($number->format(OrcidFormat::Masked) === '0**************'.$raw[15], 'masked native output');
    $assert(count($row['draws_u32']) === 7, 'exact independent word population');
    $expectedRandom = new Random($seed);
    foreach ($row['draws_u32'] as $word) {
        $assert($expectedRandom->nextFloat() === $word / 4294967296, 'independent PRNG word');
    }
    $random = new Random($seed);
    $assert(OrcidFaker::build($random) === $raw, 'direct construction uses expected words');
    $assert($random->nextFloat() === $expectedRandom->nextFloat(), 'exact local draw count');
    mt_srand(491738);
    $expectedMt = [mt_rand(), mt_rand(), mt_rand()];
    mt_srand(491738);
    Orcid::fake(seed: $seed);
    $assert([mt_rand(), mt_rand(), mt_rand()] === $expectedMt, 'explicit seed preserves global MT');
    if ($seed >= 0 && $seed < 2000) {
        $controls[$raw[15]] = true;
    }
}
ksort($controls);
$assert(implode('', array_keys($controls)) === '0123456789X', 'all eleven generated check characters');
$hostile = new class ('2026-11-10') extends DateTimeImmutable {
    public function format(string $format): string
    {
        throw new LogicException('ORCID must not inspect the supplied clock.');
    }

    public function getTimestamp(): int
    {
        throw new LogicException('ORCID must not inspect the supplied timestamp.');
    }

    public function setTimezone(DateTimeZone $timezone): static
    {
        throw new LogicException('ORCID must not normalize the supplied clock.');
    }
};
foreach ([null, $ignored, new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $hostile] as $now) {
    $assert(Orcid::fake(seed: 42, now: $now)->compact() === '0000000264861526', 'ignored supplied/extreme/hostile clock');
}
foreach ([[], ['seed' => null], [null, null], ['now' => $hostile]] as $arguments) {
    mt_srand(491738);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $expectedMt = [mt_rand(), mt_rand(), mt_rand()];
    $assert($seed === 2027094513, 'independent known MT seed draw');
    mt_srand(491738);
    // Independently computed by Python fixture arithmetic for seed2027094513.
    $assert(Orcid::fake(...$arguments)->compact() === '0000000296751559', 'independent null-seed expected output');
    $assert([mt_rand(), mt_rand(), mt_rand()] === $expectedMt, 'null/omitted seed consumes exactly one global draw');
}
$method = new ReflectionMethod(Orcid::class, 'fake');
$assert($method->isPublic() && $method->isStatic() && (string) $method->getReturnType() === 'static', 'public static return contract');
$parameters = $method->getParameters();
$assert(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters) === ['seed', 'now'], 'exact named/positional API');
foreach ($parameters as $index => $parameter) {
    $assert((string) $parameter->getType() === ['?int', '?DateTimeImmutable'][$index] && $parameter->isOptional() && $parameter->getDefaultValue() === null, 'optional typed seed/clock');
    $assert(count($parameter->getAttributes(SensitiveParameter::class)) === 1, 'sensitive seed and clock');
}
$manifest = json_decode(file_get_contents($root.'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
$rows = array_values(array_filter($manifest['rows'], static fn (array $row): bool => $row['id'] === 'global.orcid'));
$assert(array_column($manifest['rows'], 'id') === array_column(Registry::all(), 'id') && count($rows) === 1, 'positive quality population');
$quality = $rows[0];
$freshQuality = array_column((new Stdnum\Registry\FakerQualityGenerator())->build()['rows'], null, 'id')['global.orcid'];
$assert($freshQuality === $quality, 'fresh source and generated quality agree');
$assert($quality['quality_levels'] === ['SOURCE_CONSTRAINED', 'CONTROL_CONSTRAINED'], 'distinct construction dimensions');
$assert($quality['control_rules'][0]['evidence_grade'] === 'SOURCED' && $quality['formation_rules'][0]['evidence_grade'] === 'SOURCED', 'per-rule source grades');
$assert($quality['rng']['local_draws'] === '7' && $quality['clock']['policy'] === 'IGNORED', 'draw and clock metadata');
$assert($quality['assignment'] === array_fill_keys(['issued', 'unissued', 'reserved', 'unique', 'fictional', 'holder_association', 'current_status'], false), 'no assignment or holder promises');
$oldArgs = ini_set('zend.exception_ignore_args', '0');
$oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
$marker = 'private-orcid-runtime-483917';
try {
    foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
        mt_srand(491738);
        $expectedMt = mt_rand();
        mt_srand(491738);
        try {
            Orcid::fake(...$arguments);
            throw new RuntimeException('Wrong Faker argument accepted.');
        } catch (TypeError $error) {
            $assert(mt_rand() === $expectedMt && ! str_contains((string) $error, $marker), 'TypeError before global draw and safe printed trace');
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Orcid::class));
            $assert(count($frames) === 1, 'positive Faker TypeError frame');
            foreach ($frames[0]['args'] as $argument) {
                $assert($argument instanceof SensitiveParameterValue, 'raw Faker TypeError argument protected');
            }
        }
    }
    try {
        OrcidFaker::build([$marker]);
        throw new RuntimeException('Wrong supplied RNG accepted.');
    } catch (TypeError $error) {
        $assert(! str_contains((string) $error, $marker), 'actual helper TypeError printed trace');
        $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === OrcidFaker::class));
        $assert(count($frames) === 1 && $frames[0]['args'][0] instanceof SensitiveParameterValue, 'actual helper raw trace protected');
    }
} finally {
    ini_set('zend.exception_ignore_args', $oldArgs);
    ini_set('zend.exception_string_param_max_len', $oldLength);
}
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'root' => $root, 'checks' => $checks, 'seeds' => count($seeds), 'required_seeds' => 2000, 'local_draws' => 7, 'own_paths' => $paths], JSON_THROW_ON_ERROR)."\n";
