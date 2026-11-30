<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Source-only observer for the existing focused fault-control procedure.
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Figi;
use Stdnum\Global\FigiFormat;
use Stdnum\Global\InvalidFigiException;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

$root = realpath($argv[1] ?? dirname(__DIR__, 3));
$surface = $argv[2] ?? 'native';
if ($root === false || ! in_array($surface, ['native', 'runtime'], true)) {
    throw new RuntimeException('Missing FIGI source tree or checker surface.');
}
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'Stdnum\\')) {
        require $root.'/src/'.str_replace('\\', '/', substr($class, 7)).'.php';
    }
});
$checks = 0;
$assert = static function (bool $condition, string $label) use (&$checks, $surface): void {
    $checks++;
    if (! $condition) {
        throw new RuntimeException('FIGI independent '.$surface.' check failed: '.$label);
    }
};
$paths = [];
try {
    if ($surface === 'native') {
        $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['official']) === 5 && count($data['positions']) === 248 && count($data['prefixes']) === 434 && count($data['forbidden']) === 7 && count($data['controls']) === 10 && count($data['edges']) === 4, 'complete independent populations');
        $values = array_merge($data['official'], array_column($data['positions'], 'value'), $data['prefixes'], $data['controls'], $data['edges']);
        foreach ($values as $raw) {
            $assert(Figi::check($raw) === null, 'positive independently enumerated FIGI');
            $number = Figi::parse($raw);
            $assert($number->compact() === $raw && $number->value === $raw && $number->value() === $raw, 'retained twelve significant characters');
            $assert($number->getProviderPrefix() === substr($raw, 0, 2) && $number->getBody() === substr($raw, 3, 8) && $number->getCheckDigit() === $raw[11], 'textual fields');
            $assert($number->format() === $raw && $number->format(FigiFormat::Raw) === $raw && $number->format(FigiFormat::Masked) === '************', 'canonical and fully masked presentation');
            $assert((string) $number === $raw && $number->jsonSerialize() === $raw && json_encode($number) === json_encode($raw), 'canonical scalar serialization');
            $assert(Figi::isValid($raw) && Figi::tryParse($raw)?->compact() === $raw, 'nonthrowing contract');
        }
        foreach ($data['forbidden'] as $raw) {
            $assert(Figi::check($raw) === GenericInvalidReason::InvalidFormat, 'all seven prefix exclusions');
        }
        foreach ($data['controls'] as $raw) {
            foreach (range(0, 9) as $digit) {
                $assert(Figi::check(substr($raw, 0, 11).$digit) === ((string) $digit === $raw[11] ? null : GenericInvalidReason::InvalidChecksum), 'independently selected full code controls');
            }
        }
        foreach (array_merge([0, 1], range(3, 10)) as $position) {
            foreach (str_split('AEIOU') as $vowel) {
                $assert(Figi::check(substr_replace('BBG000BLNQ16', $vowel, $position, 1)) === GenericInvalidReason::InvalidFormat, 'no vowel at any nonmarker position');
            }
        }
        foreach (['', ' ', ' BBG000BLNQ16', 'BBG000BLNQ16 ', 'BBG-000BLNQ16', "BBG000BLNQ16\n", 'bbg000blnq16', 'BBg000BLNQ16', 'ＢBG000BLNQ16', 'BBG000BLNQ１6', 'BBG000BLNQ١6', 'BBG000BLNQ1*', 'BBG000BLNQ1X', "BBG000BLNQ16\0"] as $bad) {
            $assert(Figi::check($bad) === GenericInvalidReason::InvalidFormat, 'strict ASCII canonical input');
        }
        foreach (['B', 'BBG000BLNQ1', 'BBG000BLNQ166', str_repeat('B', 128)] as $bad) {
            $assert(Figi::check($bad) === GenericInvalidReason::InvalidLength, 'exact twelve character width');
        }
        $assert(Figi::check(str_repeat('B', 129)) === InputRejection::TooLarge, 'original input bound');
        $assert(Figi::corroboration() === [Corroboration::Checksum], 'checksum only corroboration');
        foreach (['BBG000BLNQ10', 'NRG92C84SB30', 'KKG000000M80'] as $bad) {
            $assert(Figi::check($bad) === GenericInvalidReason::InvalidChecksum && Figi::tryParse($bad) === null && ! Figi::isValid($bad), 'bad control rejected through every nonthrowing view');
            try {
                new Figi($bad);
                $assert(false, 'constructor must reject invalid controls');
            } catch (InvalidFigiException $error) {
                $assert($error->reason === GenericInvalidReason::InvalidChecksum && $error->value === Redact::label($bad), 'typed redacted exception');
            }
        }
        $population = count($values) + count($data['forbidden']);
    } else {
        $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['rows']) === 56 && $data['draws'] === 8, 'complete independent seed population');
        foreach ($data['rows'] as $row) {
            $raw = Figi::fake(seed: $row['seed'], now: new DateTimeImmutable('1800-01-01'))->compact();
            $assert($raw === $row['value'], 'independent eight draw seed expectation');
            $assert(Figi::fake($row['seed'])->compact() === $raw && Figi::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact() === $raw, 'uint32 and positional mapping');
            mt_srand(491738);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(491738);
            Figi::fake(seed: $row['seed']);
            $assert([mt_rand(), mt_rand()] === $expected, 'explicit seed keeps global MT');
        }
        $clock = new class ('2026-11-12') extends DateTimeImmutable {
            public function format(string $format): string
            {
                throw new LogicException('Clock must not be inspected.');
            }

            public function getTimestamp(): int
            {
                throw new LogicException('Clock must not be inspected.');
            }

            public function setTimezone(DateTimeZone $timezone): static
            {
                throw new LogicException('Clock must not be inspected.');
            }
        };
        foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
            $assert(Figi::fake(seed: 42, now: $now)->compact() === $data['rows'][42]['value'], 'clock ignored');
        }
        foreach ([[], ['seed' => null], [null, null], ['now' => $clock]] as $arguments) {
            mt_srand(491738);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(491738);
            $raw = Figi::fake(...$arguments)->compact();
            $assert([mt_rand(), mt_rand()] === $expected && $raw === Figi::fake(seed: $seed)->compact(), 'null seed consumes one global draw');
        }
        $population = count($data['rows']);
    }
    foreach ([Figi::class, FigiFormat::class] as $class) {
        $path = (new ReflectionClass($class))->getFileName();
        $assert(is_string($path) && str_starts_with(realpath($path), $root.'/src/'), 'actual source identity');
        $paths[$class] = $path;
    }
} catch (Throwable $error) {
    if (str_starts_with($error->getMessage(), 'FIGI independent '.$surface.' check failed:')) {
        throw $error;
    }
    throw new RuntimeException('FIGI independent '.$surface.' check failed: unexpected '.get_class($error), previous: $error);
}
$included = array_values(array_filter(get_included_files(), static fn (string $path): bool => str_starts_with($path, $root.'/src/')));
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'root' => $root, 'surface' => $surface, 'checks' => $checks, 'population' => $population, 'own_paths' => $paths, 'included_source' => $included], JSON_THROW_ON_ERROR)."\n";
