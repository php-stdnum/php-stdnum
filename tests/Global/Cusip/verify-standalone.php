<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Source-only observer for the existing focused fault-control procedure.
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Cusip;
use Stdnum\Global\CusipFormat;
use Stdnum\Global\InvalidCusipException;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

$root = realpath($argv[1] ?? dirname(__DIR__, 3));
$surface = $argv[2] ?? 'native';
if ($root === false || ! in_array($surface, ['native', 'runtime'], true)) {
    throw new RuntimeException('Missing CUSIP source tree or checker surface.');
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
        throw new RuntimeException('CUSIP independent '.$surface.' check failed: '.$label);
    }
};
$paths = [];
try {
    if ($surface === 'native') {
        $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['official']) === 5 && count($data['positions']) === 297 && count($data['controls']) === 10 && count($data['legacy']) === 12 && count($data['edges']) === 4 && count($data['forbidden_symbol_positions']) === 15 && count($data['cins_overlap']) === 2, 'complete independent native populations');
        $values = array_merge($data['official'], array_column($data['positions'], 'value'), $data['controls'], $data['legacy'], $data['edges'], $data['cins_overlap']);
        foreach ($values as $raw) {
            $assert(Cusip::check($raw) === null, 'positive independently enumerated CUSIP');
            $number = Cusip::parse($raw);
            $assert($number->compact() === $raw && $number->value === $raw && $number->value() === $raw, 'retained nine significant characters');
            $assert($number->getBody() === substr($raw, 0, 8), 'textual eight character body');
            $assert($number->getIssuerIdentifier() === substr($raw, 0, 6) && $number->getIssueIdentifier() === substr($raw, 6, 2), 'textual issuer and issue');
            $assert($number->getCheckDigit() === $raw[8], 'textual control');
            $assert($number->format() === $raw && $number->format(CusipFormat::Raw) === $raw && $number->format(CusipFormat::Masked) === '*********', 'canonical and fully masked presentation');
            $assert((string) $number === $raw && $number->jsonSerialize() === $raw && json_encode($number) === json_encode($raw), 'canonical scalar serialization');
            $assert(Cusip::isValid($raw) && Cusip::tryParse($raw)?->compact() === $raw, 'nonthrowing contract');
        }
        foreach ($data['controls'] as $raw) {
            foreach (range(0, 9) as $digit) {
                $assert(Cusip::check(substr($raw, 0, 8).$digit) === ((string) $digit === $raw[8] ? null : GenericInvalidReason::InvalidChecksum), 'independently selected full code controls');
            }
        }
        foreach ($data['forbidden_symbol_positions'] as $raw) {
            $assert(Cusip::check($raw) === GenericInvalidReason::InvalidFormat, 'private placement compatible symbols only at positions six to eight');
        }
        foreach (['', ' ', '@', '#', '*', ' 303075105', '303075105 ', '303075-10-5', "303075105\n", '392690qt3', '392690Qt3', '３03075105', '30307510５', '30307510٥', '30307510*', '30307510A', "303075105\0"] as $bad) {
            $assert(Cusip::check($bad) === GenericInvalidReason::InvalidFormat, 'strict ASCII canonical input');
        }
        foreach (['3', '30307510', '3030751055', str_repeat('0', 128)] as $bad) {
            $assert(Cusip::check($bad) === GenericInvalidReason::InvalidLength, 'exact nine character width');
        }
        $assert(Cusip::check(str_repeat('0', 129)) === InputRejection::TooLarge, 'original input bound');
        $assert(Cusip::corroboration() === [Corroboration::Checksum], 'checksum only corroboration');
        foreach (['303075104', '837649129', '000000001'] as $bad) {
            $assert(Cusip::check($bad) === GenericInvalidReason::InvalidChecksum && Cusip::tryParse($bad) === null && ! Cusip::isValid($bad), 'bad control rejected through every nonthrowing view');
            try {
                new Cusip($bad);
                $assert(false, 'constructor must reject invalid controls');
            } catch (InvalidCusipException $error) {
                $assert($error->reason === GenericInvalidReason::InvalidChecksum && $error->value === Redact::label($bad), 'typed redacted exception');
            }
        }
        $population = count($values) + count($data['forbidden_symbol_positions']);
    } else {
        $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['rows']) === 72 && $data['draws'] === 8, 'complete independent seed population');
        foreach ($data['rows'] as $row) {
            $raw = Cusip::fake(seed: $row['seed'], now: new DateTimeImmutable('1800-01-01'))->compact();
            $assert($raw === $row['value'], 'independent character values and eight draw seed expectation');
            $assert(Cusip::fake($row['seed'])->compact() === $raw && Cusip::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact() === $raw, 'uint32 and positional mapping');
            mt_srand(491738);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(491738);
            Cusip::fake(seed: $row['seed']);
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
            $assert(Cusip::fake(seed: 42, now: $now)->compact() === $data['rows'][42]['value'], 'clock ignored');
        }
        foreach ([[], ['seed' => null], [null, null], ['now' => $clock]] as $arguments) {
            mt_srand(491738);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(491738);
            $raw = Cusip::fake(...$arguments)->compact();
            $assert([mt_rand(), mt_rand()] === $expected && $raw === Cusip::fake(seed: $seed)->compact(), 'null seed consumes one global draw');
        }
        $population = count($data['rows']);
    }
    foreach ([Cusip::class, CusipFormat::class] as $class) {
        $path = (new ReflectionClass($class))->getFileName();
        $assert(is_string($path) && str_starts_with(realpath($path), $root.'/src/'), 'actual source identity');
        $paths[$class] = $path;
    }
} catch (Throwable $error) {
    if (str_starts_with($error->getMessage(), 'CUSIP independent '.$surface.' check failed:')) {
        throw $error;
    }
    throw new RuntimeException('CUSIP independent '.$surface.' check failed: unexpected '.get_class($error), previous: $error);
}
$included = array_values(array_filter(get_included_files(), static fn (string $path): bool => str_starts_with($path, $root.'/src/')));
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'root' => $root, 'surface' => $surface, 'checks' => $checks, 'population' => $population, 'own_paths' => $paths, 'included_source' => $included], JSON_THROW_ON_ERROR)."\n";
