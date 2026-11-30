<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Source-only observer for the existing focused fault-control procedure.
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidSedolException;
use Stdnum\Global\Sedol;
use Stdnum\Global\SedolFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

$root = realpath($argv[1] ?? dirname(__DIR__, 3));
$surface = $argv[2] ?? 'native';
if ($root === false || ! in_array($surface, ['native', 'runtime'], true)) {
    throw new RuntimeException('Missing SEDOL source tree or checker surface.');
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
        throw new RuntimeException('SEDOL independent '.$surface.' check failed: '.$label);
    }
};
$paths = [];
try {
    if ($surface === 'native') {
        $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['official_positive']) === 3 && count($data['official_negative']) === 1 && count($data['positions']) === 176 && count($data['controls']) === 10 && count($data['legacy']) === 13 && count($data['edges']) === 4, 'complete independent native populations');
        $values = array_merge($data['official_positive'], array_column($data['positions'], 'value'), $data['controls'], $data['legacy'], $data['edges']);
        foreach ($values as $raw) {
            $assert(Sedol::check($raw) === null, 'positive independently enumerated SEDOL');
            $number = Sedol::parse($raw);
            $assert($number->compact() === $raw && $number->value === $raw && $number->value() === $raw, 'retained seven significant characters');
            $assert($number->getBody() === substr($raw, 0, 6), 'textual six character body');
            $assert($number->getCheckDigit() === $raw[6], 'textual control');
            $assert($number->format() === $raw && $number->format(SedolFormat::Raw) === $raw && $number->format(SedolFormat::Masked) === '*******', 'canonical and fully masked presentation');
            $assert((string) $number === $raw && $number->jsonSerialize() === $raw && json_encode($number) === json_encode($raw), 'canonical scalar serialization');
            $assert(Sedol::isValid($raw) && Sedol::tryParse($raw)?->compact() === $raw, 'nonthrowing contract');
        }
        foreach ($data['controls'] as $raw) {
            foreach (range(0, 9) as $digit) {
                $assert(Sedol::check(substr($raw, 0, 6).$digit) === ((string) $digit === $raw[6] ? null : GenericInvalidReason::InvalidChecksum), 'independently selected full code controls');
            }
        }
        foreach (range(0, 5) as $position) {
            foreach (str_split('AEIOU') as $vowel) {
                foreach (range(0, 9) as $digit) {
                    $assert(Sedol::check(substr_replace('B12345', $vowel, $position, 1).$digit) === GenericInvalidReason::InvalidFormat, 'no vowel body even with recomputed control');
                }
            }
        }
        foreach (str_split('0123456789') as $lead) {
            foreach (range(0, 9) as $digit) {
                $assert(Sedol::check($lead.'12B45'.$digit) === GenericInvalidReason::InvalidFormat, 'mixed body must start with a consonant');
            }
        }
        foreach (['', ' ', ' B1F3M59', 'B1F3M59 ', 'B-1H5-4P7', "B1F3M59\n", 'b1f3m59', 'B1f3M59', 'Ｂ1F3M59', 'B1F3M５9', 'B1F3M٥9', 'B1F3M5*', 'B1F3M5X', "B1F3M59\0"] as $bad) {
            $assert(Sedol::check($bad) === GenericInvalidReason::InvalidFormat, 'strict ASCII canonical input');
        }
        foreach (['B', 'B1F3M5', 'B1F3M599', str_repeat('B', 128)] as $bad) {
            $assert(Sedol::check($bad) === GenericInvalidReason::InvalidLength, 'exact seven character width');
        }
        $assert(Sedol::check(str_repeat('B', 129)) === InputRejection::TooLarge, 'original input bound');
        $assert(Sedol::corroboration() === [Corroboration::Checksum], 'checksum only corroboration');
        foreach (['B1H54P6', 'B1F3M50', '0000001'] as $bad) {
            $assert(Sedol::check($bad) === GenericInvalidReason::InvalidChecksum && Sedol::tryParse($bad) === null && ! Sedol::isValid($bad), 'bad control rejected through every nonthrowing view');
            try {
                new Sedol($bad);
                $assert(false, 'constructor must reject invalid controls');
            } catch (InvalidSedolException $error) {
                $assert($error->reason === GenericInvalidReason::InvalidChecksum && $error->value === Redact::label($bad), 'typed redacted exception');
            }
        }
        $population = count($values) + count($data['official_negative']);
    } else {
        $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['rows']) === 72 && $data['draws'] === 6, 'complete independent seed population');
        foreach ($data['rows'] as $row) {
            $raw = Sedol::fake(seed: $row['seed'], now: new DateTimeImmutable('1800-01-01'))->compact();
            $assert($raw === $row['value'], 'independent character values and six draw seed expectation');
            $assert(Sedol::fake($row['seed'])->compact() === $raw && Sedol::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact() === $raw, 'uint32 and positional mapping');
            mt_srand(491738);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(491738);
            Sedol::fake(seed: $row['seed']);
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
            $assert(Sedol::fake(seed: 42, now: $now)->compact() === $data['rows'][42]['value'], 'clock ignored');
        }
        foreach ([[], ['seed' => null], [null, null], ['now' => $clock]] as $arguments) {
            mt_srand(491738);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(491738);
            $raw = Sedol::fake(...$arguments)->compact();
            $assert([mt_rand(), mt_rand()] === $expected && $raw === Sedol::fake(seed: $seed)->compact(), 'null seed consumes one global draw');
        }
        $population = count($data['rows']);
    }
    foreach ([Sedol::class, SedolFormat::class] as $class) {
        $path = (new ReflectionClass($class))->getFileName();
        $assert(is_string($path) && str_starts_with(realpath($path), $root.'/src/'), 'actual source identity');
        $paths[$class] = $path;
    }
} catch (Throwable $error) {
    if (str_starts_with($error->getMessage(), 'SEDOL independent '.$surface.' check failed:')) {
        throw $error;
    }
    throw new RuntimeException('SEDOL independent '.$surface.' check failed: unexpected '.get_class($error), previous: $error);
}
$included = array_values(array_filter(get_included_files(), static fn (string $path): bool => str_starts_with($path, $root.'/src/')));
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'root' => $root, 'surface' => $surface, 'checks' => $checks, 'population' => $population, 'own_paths' => $paths, 'included_source' => $included], JSON_THROW_ON_ERROR)."\n";
