<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Full independently frozen streams, without Composer or a network oracle.
use Stdnum\Global\Internal\IsanFaker;
use Stdnum\Global\Internal\VisanFaker;
use Stdnum\Global\Isan;
use Stdnum\Global\Visan;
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
        throw new RuntimeException('ISAN independent runtime check failed: '.$label);
    }
};
$paths = [];
foreach ([Isan::class, Visan::class, IsanFaker::class, VisanFaker::class, Random::class] as $class) {
    $path = (new ReflectionClass($class))->getFileName();
    $assert(is_string($path) && str_starts_with(realpath($path), $root.'/src/'), 'actual own source definition');
    $paths[$class] = $path;
}
$fixture = json_decode(file_get_contents($root.'/tests/Global/Isan/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
$seeds = array_merge(range(0, 1999), [-1, -42, 2147483648, 4294967295, 4294967296, 4294967338, PHP_INT_MIN, PHP_INT_MAX]);
$assert($fixture['schema_version'] === 1 && $fixture['algorithm'] === 'mulberry32' && $fixture['local_draws'] === ['isan' => 16, 'visan' => 24], 'numeric construction identity');
$assert(array_column($fixture['rows'], 'seed') === $seeds, 'complete exact seed population');
foreach ($fixture['rows'] as $row) {
    foreach ([['isan', Isan::class, IsanFaker::class, 16], ['visan', Visan::class, VisanFaker::class, 24]] as [$key, $class, $helper, $draws]) {
        $raw = $class::fake(seed: $row['seed'], now: new DateTimeImmutable('1800-01-01'))->compact();
        $assert($raw === $row[$key], 'exact independent seeded construction');
        $assert($class::fake($row['seed'])->compact() === $raw && $class::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact() === $raw, 'uint32 and argument mapping');
        $reference = new Random($row['seed']);
        foreach (array_slice($row['draws_u32'], 0, $draws) as $word) {
            $assert($reference->nextFloat() === $word / 4294967296, 'each independent PRNG word');
        }
        $actual = new Random($row['seed']);
        $assert($helper::build($actual) === $raw && $actual->nextFloat() === $reference->nextFloat(), 'exact local draw count');
        mt_srand(491738);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        $class::fake(seed: $row['seed']);
        $assert([mt_rand(), mt_rand(), mt_rand()] === $expected, 'explicit seed leaves global MT untouched');
    }
}
$clock = new class ('2026-11-10') extends DateTimeImmutable {
    public function format(string $format): string
    {
        throw new LogicException('Audiovisual Faker must not inspect clocks.');
    }

    public function getTimestamp(): int
    {
        throw new LogicException('Audiovisual Faker must not inspect timestamps.');
    }

    public function setTimezone(DateTimeZone $timezone): static
    {
        throw new LogicException('Audiovisual Faker must not normalize clocks.');
    }
};
foreach (['isan' => Isan::class, 'visan' => Visan::class] as $key => $class) {
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        $assert($class::fake(seed: 42, now: $now)->compact() === $fixture['rows'][42][$key], 'ignored supplied clocks');
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => $clock]] as $arguments) {
        mt_srand(491738);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        $raw = $class::fake(...$arguments)->compact();
        $assert([mt_rand(), mt_rand(), mt_rand()] === $expected && $raw === $class::fake(seed: $seed)->compact(), 'null seed draws globally once');
    }
    $method = new ReflectionMethod($class, 'fake');
    $parameters = $method->getParameters();
    $assert($method->isPublic() && $method->isStatic() && (string) $method->getReturnType() === 'static', 'Faker callable contract');
    $assert(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters) === ['seed', 'now'], 'exact named argument contract');
}
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'root' => $root, 'checks' => $checks, 'seeds' => count($seeds), 'required_seeds' => 2000, 'local_draws' => [16, 24], 'own_paths' => $paths], JSON_THROW_ON_ERROR)."\n";
