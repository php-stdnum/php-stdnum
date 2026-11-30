<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Numeric and seed expectations were authored before the production type.
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\MX\Clabe;
use Stdnum\MX\ClabeFormat;

$root = realpath($argv[1] ?? dirname(__DIR__, 3));
$surface = $argv[2] ?? 'native';
if ($root === false || ! in_array($surface, ['native', 'runtime'], true)) {
    throw new RuntimeException('Missing CLABE source tree or checker surface.');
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
        throw new RuntimeException('CLABE independent '.$surface.' check failed: '.$label);
    }
};
$paths = [];
try {
    if ($surface === 'native') {
        $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['official_examples']) === 1 && count($data['fields']) === 2000 && count($data['controls']) === 10 && count($data['positional']) === 170, 'complete independent native populations');
        $values = array_merge(array_column($data['official_examples'], 'value'), $data['controls'], $data['positional'], $data['leading_zero']);
        foreach ($values as $raw) {
            $assert(Clabe::check($raw) === null, 'positive independently enumerated CLABE');
            $number = Clabe::parse($raw);
            $assert($number->compact() === $raw && $number->value === $raw && $number->value() === $raw, 'retained eighteen bytes and leading zeros');
            $assert($number->getBody() === substr($raw, 0, 17) && $number->getInstitutionCode() === substr($raw, 0, 3) && $number->getCheckDigit() === substr($raw, 17), 'textual body institution and check digit');
            $assert($number->getPlazaOrProductCode() === substr($raw, 3, 3) && $number->getAccountReference() === substr($raw, 6, 11), 'three plus three plus eleven plus one fields');
            $assert($number->format() === $raw && $number->format(ClabeFormat::Raw) === $raw && $number->format(ClabeFormat::Masked) === '******************', 'canonical and fully masked presentation');
            $assert((string) $number === $raw && $number->jsonSerialize() === $raw && json_encode($number) === json_encode($raw), 'canonical scalar serialization');
            $assert(Clabe::check($raw) === null && Clabe::isValid($raw) && Clabe::tryParse($raw)?->compact() === $raw, 'nonthrowing contract');
        }
        foreach ($data['fields'] as $raw) {
            $assert(Clabe::check($raw) === null, 'arbitrary institution and plaza or product structural fields');
        }
        foreach ($data['controls'] as $raw) {
            foreach (range(0, 9) as $digit) {
                $assert(Clabe::check(substr($raw, 0, 17).$digit) === ((string) $digit === $raw[17] ? null : GenericInvalidReason::InvalidChecksum), 'each of ten independently selected check digits');
            }
        }
        foreach (['', ' ', ' 002180032240946700', '002180032240946700 ', '002 180 03224094670 0', '002-180-03224094670-0', 'MX002180032240946700', "002180032240946700\n", '０02180032240946700', '٠02180032240946700', '00218003224094670A', "00218003224094670\0"] as $bad) {
            $assert(Clabe::check($bad) === GenericInvalidReason::InvalidFormat, 'strict ASCII canonical input');
        }
        foreach (['0', '00218003224094670', '0002180032240946700', str_repeat('0', 128)] as $bad) {
            $assert(Clabe::check($bad) === GenericInvalidReason::InvalidLength, 'exact eighteen-digit width');
        }
        $assert(Clabe::check(str_repeat('0', 129)) === InputRejection::TooLarge, 'original input bound');
        $assert(Clabe::corroboration() === [Corroboration::Checksum], 'checksum-only corroboration');
        foreach (['exists', 'isAssigned', 'isUnique', 'isActive', 'isPaymentEligible', 'getHolder', 'getBank', 'getAccount'] as $method) {
            $assert(! method_exists(Clabe::class, $method), 'no unsourced assignment or transaction claim');
        }
        $population = count($values);
    } else {
        $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['rows']) === 2008 && $data['draws'] === 17, 'complete independent seed population');
        foreach ($data['rows'] as $row) {
            $raw = Clabe::fake(seed: $row['seed'], now: new DateTimeImmutable('1800-01-01'))->compact();
            $assert($raw === $row['value'], 'independent positional MOD10 and seventeen-draw seed expectation');
            $assert(Clabe::fake($row['seed'])->compact() === $raw && Clabe::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact() === $raw, 'uint32 and positional mapping');
            mt_srand(491738);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(491738);
            Clabe::fake(seed: $row['seed']);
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
            $assert(Clabe::fake(seed: 42, now: $now)->compact() === $data['rows'][42]['value'], 'clock ignored');
        }
        foreach ([[], ['seed' => null], [null, null], ['now' => $clock]] as $arguments) {
            mt_srand(491738);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(491738);
            $raw = Clabe::fake(...$arguments)->compact();
            $assert([mt_rand(), mt_rand()] === $expected && $raw === Clabe::fake(seed: $seed)->compact(), 'null seed consumes one global draw');
        }
        $population = count($data['rows']);
    }
    foreach ([Clabe::class, ClabeFormat::class] as $class) {
        $path = (new ReflectionClass($class))->getFileName();
        $assert(is_string($path) && str_starts_with(realpath($path), $root.'/src/'), 'actual source identity');
        $paths[$class] = $path;
    }
} catch (Throwable $error) {
    if (str_starts_with($error->getMessage(), 'CLABE independent '.$surface.' check failed:')) {
        throw $error;
    }
    throw new RuntimeException('CLABE independent '.$surface.' check failed: unexpected '.get_class($error), previous: $error);
}
$included = array_values(array_filter(get_included_files(), static fn (string $path): bool => str_starts_with($path, $root.'/src/')));
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'root' => $root, 'surface' => $surface, 'checks' => $checks, 'population' => $population, 'own_paths' => $paths, 'included_source' => $included], JSON_THROW_ON_ERROR)."\n";
