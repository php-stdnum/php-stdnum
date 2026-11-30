<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Numeric expectations are frozen independently before the validator existed.
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Internal\RfCreditorReferenceFaker;
use Stdnum\Global\RfCreditorReference;
use Stdnum\Global\RfCreditorReferenceFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Random;

$root = realpath($argv[1] ?? dirname(__DIR__, 3));
$surface = $argv[2] ?? 'native';
if ($root === false || ! in_array($surface, ['native', 'runtime'], true)) {
    throw new RuntimeException('Missing RF source tree or checker surface.');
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
        throw new RuntimeException('RF independent '.$surface.' check failed: '.$label);
    }
};
$paths = [];
try {
    if ($surface === 'native') {
        $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['official_examples']) === 5 && count($data['controls']) === 97 && count($data['positional']) === 1302 && count($data['lengths']) === 21, 'complete independent native populations');
        $values = array_merge(array_column($data['official_examples'], 'value'), array_column($data['controls'], 'value'), $data['positional'], $data['lengths'], $data['endpoints'], $data['mixed_class_collision']);
        foreach ($values as $raw) {
            $grouped = implode(' ', str_split($raw, 4));
            foreach ([$raw, $grouped, " \t\r\n\v\f".$raw."\f\v\n\r\t "] as $input) {
                $number = RfCreditorReference::parse($input);
                $assert($number->compact() === $raw && $number->value === $raw && $number->value() === $raw, 'retained reference bytes and zeros');
                $assert($number->getReference() === substr($raw, 4) && $number->getCheckDigits() === substr($raw, 2, 2), 'opaque reference and textual control getters');
                $assert($number->format() === $raw && $number->format(RfCreditorReferenceFormat::Separated) === $grouped && $number->format(RfCreditorReferenceFormat::Masked) === str_repeat('*', strlen($raw)), 'raw printed and fully masked presentation');
                $assert((string) $number === $raw && $number->jsonSerialize() === $raw && json_encode($number) === json_encode($raw), 'raw scalar serialization');
                $assert(RfCreditorReference::check($input) === null && RfCreditorReference::isValid($input) && RfCreditorReference::tryParse($input)?->compact() === $raw, 'nonthrowing contract');
            }
        }
        foreach ($data['controls'] as $row) {
            foreach (range(0, 99) as $n) {
                $digits = sprintf('%02d', $n);
                $assert(RfCreditorReference::check('RF'.$digits.$row['body']) === (in_array($digits, $row['valid_controls'], true) ? null : GenericInvalidReason::InvalidChecksum), 'all hundred controls including congruent aliases');
            }
        }
        foreach (['', ' ', '0', '123', 'rf712348231', 'Rf712348231', 'RF71 234 8231', 'RF71 2348  231', 'RF71-2348-231', "RF71\t2348231", "RF71\u{00A0}2348231", 'RF7A2348231', 'RF７12348231', 'RF71é2348231', 'RF71A_B', 'SI0519-1235-84503'] as $bad) {
            $assert(RfCreditorReference::check($bad) === GenericInvalidReason::InvalidFormat, 'strict RF ASCII and printed envelope');
        }
        foreach (['RF18', 'RF1', 'RF18'.str_repeat('0', 22)] as $bad) {
            $assert(RfCreditorReference::check($bad) === GenericInvalidReason::InvalidLength, 'body1 through21 length');
        }
        $assert(RfCreditorReference::check($data['source_discrepancies'][0]['printed']) === GenericInvalidReason::InvalidChecksum, 'literal public facsimile discrepancy');
        $assert(RfCreditorReference::check(str_repeat(' ', 129 - 11).'RF712348231') === InputRejection::TooLarge, 'original input guard');
        $assert(RfCreditorReference::parse(str_repeat(' ', 128 - 11).'RF712348231')->compact() === 'RF712348231', 'original input budget seam');
        $assert(RfCreditorReference::corroboration() === [Corroboration::Checksum], 'checksum-only corroboration');
        foreach (['exists', 'isAssigned', 'isUnique', 'isPaid', 'isAllocated', 'getInvoice', 'getAccount', 'getPaymentStatus'] as $method) {
            $assert(! method_exists(RfCreditorReference::class, $method), 'no unsupported business claim');
        }
        $population = count($values);
    } else {
        $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['rows']) === 2008 && $data['length_range'] === [1, 21], 'complete independent seed population');
        foreach ($data['rows'] as $row) {
            $raw = RfCreditorReference::fake(seed: $row['seed'], now: new DateTimeImmutable('1800-01-01'))->compact();
            $assert($raw === $row['value'], 'independent bigint seeded expectation');
            $assert(RfCreditorReference::fake($row['seed'])->compact() === $raw && RfCreditorReference::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact() === $raw, 'uint32 and positional mapping');
            $reference = new Random($row['seed']);
            foreach ($row['draws_u32'] as $word) {
                $assert($reference->nextFloat() === $word / 4294967296, 'every independent PRNG word');
            }
            $actual = new Random($row['seed']);
            $assert(RfCreditorReferenceFaker::build($actual) === $raw && $actual->nextFloat() === $reference->nextFloat(), 'exact local draw count');
            mt_srand(491738);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(491738);
            RfCreditorReference::fake(seed: $row['seed']);
            $assert([mt_rand(), mt_rand()] === $expected, 'explicit seed keeps global MT');
        }
        $clock = new class ('2026-11-11') extends DateTimeImmutable {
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
            $assert(RfCreditorReference::fake(seed: 42, now: $now)->compact() === $data['rows'][42]['value'], 'clock ignored');
        }
        foreach ([[], ['seed' => null], [null, null], ['now' => $clock]] as $arguments) {
            mt_srand(491738);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(491738);
            $raw = RfCreditorReference::fake(...$arguments)->compact();
            $assert([mt_rand(), mt_rand()] === $expected && $raw === RfCreditorReference::fake(seed: $seed)->compact(), 'null seed consumes one global draw');
        }
        $population = count($data['rows']);
    }
    foreach ([RfCreditorReference::class, RfCreditorReferenceFaker::class, Random::class] as $class) {
        $path = (new ReflectionClass($class))->getFileName();
        $assert(is_string($path) && str_starts_with(realpath($path), $root.'/src/'), 'actual source identity');
        $paths[$class] = $path;
    }
} catch (Throwable $error) {
    if (str_starts_with($error->getMessage(), 'RF independent '.$surface.' check failed:')) {
        throw $error;
    }
    throw new RuntimeException('RF independent '.$surface.' check failed: unexpected '.get_class($error), previous: $error);
}
$included = array_values(array_filter(get_included_files(), static fn (string $path): bool => str_starts_with($path, $root.'/src/')));
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'root' => $root, 'surface' => $surface, 'checks' => $checks, 'population' => $population, 'own_paths' => $paths, 'included_source' => $included], JSON_THROW_ON_ERROR)."\n";
