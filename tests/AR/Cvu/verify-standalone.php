<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Source-only observer for the existing focused fault-control procedure.
use Stdnum\AR\Cvu;
use Stdnum\AR\CvuFormat;
use Stdnum\AR\InvalidCvuException;
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

$root = realpath($argv[1] ?? dirname(__DIR__, 3));
$surface = $argv[2] ?? 'native';
if ($root === false || ! in_array($surface, ['native', 'runtime'], true)) {
    throw new RuntimeException('Missing CVU source tree or checker surface.');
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
        throw new RuntimeException('CVU independent '.$surface.' check failed: '.$label);
    }
};
$paths = [];
try {
    if ($surface === 'native') {
        $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['official_examples']) === 0 && count($data['controls']) === 20 && count($data['positions']) === 16 && count($data['edges']) === 5 && count($data['wrong_marker']) === 27 && count($data['wrong_reserved']) === 9, 'complete independent native populations');
        $values = array_merge(array_column($data['official_examples'], 'value'), $data['controls'], $data['positions'], $data['edges']);
        foreach ($values as $raw) {
            $assert(Cvu::check($raw) === null, 'positive independently enumerated CVU');
            $number = Cvu::parse($raw);
            $assert($number->compact() === $raw && $number->value === $raw && $number->value() === $raw, 'retained twenty two bytes and leading zeros');
            $assert($number->getPspCode() === substr($raw, 3, 4), 'textual four digit PSP field');
            $assert($number->getCustomerReference() === substr($raw, 9, 12), 'textual twelve digit customer reference');
            $assert($number->getFirstCheckDigit() === $raw[7] && $number->getSecondCheckDigit() === $raw[21], 'two separate textual controls');
            $assert($number->format() === $raw && $number->format(CvuFormat::Raw) === $raw && $number->format(CvuFormat::Masked) === str_repeat('*', 22), 'canonical and fully masked presentation');
            $assert((string) $number === $raw && $number->jsonSerialize() === $raw && json_encode($number) === json_encode($raw), 'canonical scalar serialization');
            $assert(Cvu::isValid($raw) && Cvu::tryParse($raw)?->compact() === $raw, 'nonthrowing contract');
        }
        foreach ($data['controls'] as $raw) {
            foreach ([7, 21] as $position) {
                foreach (range(0, 9) as $digit) {
                    $assert(Cvu::check(substr_replace($raw, (string) $digit, $position, 1)) === ((string) $digit === $raw[$position] ? null : GenericInvalidReason::InvalidChecksum), 'independently selected controls for each block');
                }
            }
        }
        foreach (array_merge($data['wrong_marker'], $data['wrong_reserved'], ['0110138202011100377664']) as $raw) {
            $assert(Cvu::check($raw) === GenericInvalidReason::InvalidComponent && ! Cvu::isValid($raw) && Cvu::tryParse($raw) === null, 'required virtual marker and reserved zero; CBU is a distinct identity');
        }
        foreach (['', ' ', ' 0110138202011100377664', '0110138202011100377664 ', '01101382 02011100377664', "01101382\n02011100377664", '011-0138-2-0201110037766-4', 'AR0110138202011100377664', "0110138202011100377664\n", '０110138202011100377664', '٠110138202011100377664', '011013820201110037766A', "011013820201110037766\0"] as $bad) {
            $assert(Cvu::check($bad) === GenericInvalidReason::InvalidFormat, 'strict ASCII canonical input');
        }
        foreach (['0', '011013820201110037766', '00110138202011100377664', str_repeat('0', 128)] as $bad) {
            $assert(Cvu::check($bad) === GenericInvalidReason::InvalidLength, 'exact twenty two digit width');
        }
        $assert(Cvu::check(str_repeat('0', 129)) === InputRejection::TooLarge, 'original input bound');
        $assert(Cvu::corroboration() === [Corroboration::Checksum], 'checksum only corroboration');
        foreach (['0000123300123456789016', '0000123200123456789017'] as $bad) {
            $assert(Cvu::check($bad) === GenericInvalidReason::InvalidChecksum && Cvu::tryParse($bad) === null && ! Cvu::isValid($bad), 'bad control rejected through every nonthrowing view');
            try {
                new Cvu($bad);
                $assert(false, 'constructor must reject invalid controls');
            } catch (InvalidCvuException $error) {
                $assert($error->reason === GenericInvalidReason::InvalidChecksum && $error->value === Redact::label($bad), 'typed redacted exception');
            }
        }
        $population = count($values) + count($data['wrong_marker']) + count($data['wrong_reserved']) + 1;
    } else {
        $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['rows']) === 72 && $data['draws'] === 16, 'complete independent seed population');
        foreach ($data['rows'] as $row) {
            $raw = Cvu::fake(seed: $row['seed'], now: new DateTimeImmutable('1800-01-01'))->compact();
            $assert($raw === $row['value'], 'independent numeric controls and sixteen draw seed expectation');
            $assert(Cvu::fake($row['seed'])->compact() === $raw && Cvu::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact() === $raw, 'uint32 and positional mapping');
            mt_srand(491738);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(491738);
            Cvu::fake(seed: $row['seed']);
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
            $assert(Cvu::fake(seed: 42, now: $now)->compact() === $data['rows'][42]['value'], 'clock ignored');
        }
        foreach ([[], ['seed' => null], [null, null], ['now' => $clock]] as $arguments) {
            mt_srand(491738);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(491738);
            $raw = Cvu::fake(...$arguments)->compact();
            $assert([mt_rand(), mt_rand()] === $expected && $raw === Cvu::fake(seed: $seed)->compact(), 'null seed consumes one global draw');
        }
        $population = count($data['rows']);
    }
    foreach ([Cvu::class, CvuFormat::class] as $class) {
        $path = (new ReflectionClass($class))->getFileName();
        $assert(is_string($path) && str_starts_with(realpath($path), $root.'/src/'), 'actual source identity');
        $paths[$class] = $path;
    }
} catch (Throwable $error) {
    if (str_starts_with($error->getMessage(), 'CVU independent '.$surface.' check failed:')) {
        throw $error;
    }
    throw new RuntimeException('CVU independent '.$surface.' check failed: unexpected '.get_class($error), previous: $error);
}
$included = array_values(array_filter(get_included_files(), static fn (string $path): bool => str_starts_with($path, $root.'/src/')));
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'root' => $root, 'surface' => $surface, 'checks' => $checks, 'population' => $population, 'own_paths' => $paths, 'included_source' => $included], JSON_THROW_ON_ERROR)."\n";
