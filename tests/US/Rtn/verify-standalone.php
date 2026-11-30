<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Numeric and seed expectations were authored before the production type.
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\US\Rtn;
use Stdnum\US\RtnFormat;
use Stdnum\US\RtnSeries;

$root = realpath($argv[1] ?? dirname(__DIR__, 3));
$surface = $argv[2] ?? 'native';
if ($root === false || ! in_array($surface, ['native', 'runtime'], true)) {
    throw new RuntimeException('Missing ABA source tree or checker surface.');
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
        throw new RuntimeException('ABA independent '.$surface.' check failed: '.$label);
    }
};
$paths = [];
try {
    if ($surface === 'native') {
        $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['official_examples']) === 11 && count($data['prefixes']) === 300 && count($data['controls']) === 10 && count($data['positional']) === 60, 'complete independent native populations');
        $values = array_merge(array_column($data['official_examples'], 'value'), $data['controls'], $data['positional'], $data['leading_zero']);
        foreach ($values as $raw) {
            $number = Rtn::parse($raw);
            $assert($number->compact() === $raw && $number->value === $raw && $number->value() === $raw, 'retained nine bytes and leading zeros');
            $assert($number->getBody() === substr($raw, 0, 8) && $number->getPrefix() === substr($raw, 0, 2) && $number->getCheckDigit() === substr($raw, 8), 'textual body prefix and check digit');
            $assert($number->getFederalReserveRoutingSymbol() === substr($raw, 0, 4) && $number->getInstitutionIdentifier() === substr($raw, 4, 4), 'four plus four plus one fields');
            $assert($number->format() === $raw && $number->format(RtnFormat::Raw) === $raw && $number->format(RtnFormat::Masked) === '*********', 'canonical and fully masked presentation');
            $assert((string) $number === $raw && $number->jsonSerialize() === $raw && json_encode($number) === json_encode($raw), 'canonical scalar serialization');
            $assert(Rtn::check($raw) === null && Rtn::isValid($raw) && Rtn::tryParse($raw)?->compact() === $raw, 'nonthrowing contract');
        }
        foreach ($data['prefixes'] as $row) {
            $assert(Rtn::check($row['value']) === ($row['valid'] ? null : GenericInvalidReason::InvalidComponent), 'all hundred prefix boundaries');
            if ($row['valid']) {
                $assert(Rtn::parse($row['value'])->getSeries()->name === $row['series'], 'sourced prefix classification');
            }
        }
        foreach ($data['controls'] as $raw) {
            foreach (range(0, 9) as $digit) {
                $assert(Rtn::check(substr($raw, 0, 8).$digit) === ((string) $digit === $raw[8] ? null : GenericInvalidReason::InvalidChecksum), 'each of ten independently selected check digits');
            }
        }
        foreach (['', ' ', ' 076401251', '076401251 ', '0764 0125 1', '0764-0125-1', 'US076401251', "076401251\n", '０76401251', '٠76401251', '0764A1251', "07640125\0"] as $bad) {
            $assert(Rtn::check($bad) === GenericInvalidReason::InvalidFormat, 'strict ASCII canonical input');
        }
        foreach (['0', '07640125', '0076401251', str_repeat('0', 128)] as $bad) {
            $assert(Rtn::check($bad) === GenericInvalidReason::InvalidLength, 'exact nine-digit width');
        }
        $assert(Rtn::check(str_repeat('0', 129)) === InputRejection::TooLarge, 'original input bound');
        $assert(Rtn::corroboration() === [Corroboration::Checksum], 'checksum-only corroboration');
        foreach (['exists', 'isAssigned', 'isUnique', 'isActive', 'isAchEligible', 'isFedwireEligible', 'getBank', 'getAccount'] as $method) {
            $assert(! method_exists(Rtn::class, $method), 'no unsourced assignment or transaction claim');
        }
        $population = count($values);
    } else {
        $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['rows']) === 2008 && $data['prefix_range'] === [1, 12], 'complete independent seed population');
        foreach ($data['rows'] as $row) {
            $raw = Rtn::fake(seed: $row['seed'], now: new DateTimeImmutable('1800-01-01'))->compact();
            $assert($raw === $row['value'], 'independent positional MOD10 and two-draw seed expectation');
            $assert(Rtn::fake($row['seed'])->compact() === $raw && Rtn::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact() === $raw, 'uint32 and positional mapping');
            $assert(Rtn::parse($raw)->getSeries() === RtnSeries::Regular, 'generation is limited to ordinary01..12');
            mt_srand(491738);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(491738);
            Rtn::fake(seed: $row['seed']);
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
            $assert(Rtn::fake(seed: 42, now: $now)->compact() === $data['rows'][42]['value'], 'clock ignored');
        }
        foreach ([[], ['seed' => null], [null, null], ['now' => $clock]] as $arguments) {
            mt_srand(491738);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(491738);
            $raw = Rtn::fake(...$arguments)->compact();
            $assert([mt_rand(), mt_rand()] === $expected && $raw === Rtn::fake(seed: $seed)->compact(), 'null seed consumes one global draw');
        }
        $population = count($data['rows']);
    }
    foreach ([Rtn::class, RtnFormat::class, RtnSeries::class] as $class) {
        $path = (new ReflectionClass($class))->getFileName();
        $assert(is_string($path) && str_starts_with(realpath($path), $root.'/src/'), 'actual source identity');
        $paths[$class] = $path;
    }
} catch (Throwable $error) {
    if (str_starts_with($error->getMessage(), 'ABA independent '.$surface.' check failed:')) {
        throw $error;
    }
    throw new RuntimeException('ABA independent '.$surface.' check failed: unexpected '.get_class($error), previous: $error);
}
$included = array_values(array_filter(get_included_files(), static fn (string $path): bool => str_starts_with($path, $root.'/src/')));
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'root' => $root, 'surface' => $surface, 'checks' => $checks, 'population' => $population, 'own_paths' => $paths, 'included_source' => $included], JSON_THROW_ON_ERROR)."\n";
