<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Independent fixtures, exercised without Composer or vendor.
use Stdnum\BE\Internal\OgmVcsFaker;
use Stdnum\BE\OgmVcs;
use Stdnum\BE\OgmVcsFormat;
use Stdnum\CH\Internal\QrReferenceFaker;
use Stdnum\CH\QrReference;
use Stdnum\CH\QrReferenceFormat;
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Random;

$root = realpath($argv[1] ?? dirname(__DIR__, 2));
$surface = $argv[2] ?? 'native';
if ($root === false || ! in_array($surface, ['native', 'runtime', 'zero-draws'], true)) {
    throw new RuntimeException('Missing payment-reference source tree or checker surface.');
}
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'Stdnum\\')) {
        require $root.'/src/'.str_replace('\\', '/', substr($class, 7)).'.php';
    }
});
require $root.'/src/Support/functions.php';
$checks = 0;
$assert = static function (bool $condition, string $label) use (&$checks, $surface): void {
    $checks++;
    if (! $condition) {
        throw new RuntimeException('Payment independent '.$surface.' check failed: '.$label);
    }
};
$definitions = [
    ['BE/OgmVcs', OgmVcs::class, OgmVcsFormat::class, OgmVcsFaker::class, 10, 'getCheckDigits', 207, 208],
    ['CH/QrReference', QrReference::class, QrReferenceFormat::class, QrReferenceFaker::class, 26, 'getCheckDigit', 348, 264],
];
$population = [];
$paths = [];
try {
    if ($surface === 'zero-draws') {
        // This surface runs only after a read-back-qualified physical nextInt=0
        // setup. The expected references follow Febelfin/SIX directly.
        $assert(OgmVcsFaker::build(new Random(42)) === '000000000097', 'OGM zero body retains control97');
        $assert(QrReferenceFaker::build(new Random(42)) === str_repeat('0', 25).'11', 'SIX zero body maps last body digit to1 then control1');
        $assert(QrReference::fake(seed: 42)->compact() === str_repeat('0', 25).'11', 'public QR Faker honors independently expected zero fallback');
        $population = ['forced_zero_bodies' => 2];
    } else {
        foreach ($definitions as [$directory, $class, $format, $faker, $width, $controlGetter, $nativeSize, $seedSize]) {
            $data = json_decode(file_get_contents($root.'/tests/'.$directory.'/'.($surface === 'native' ? 'native' : 'faker').'.generated.json'), true, flags: JSON_THROW_ON_ERROR);
            if ($surface === 'native') {
                $controls = $width === 10 ? array_column($data['controls'], 'value') : $data['controls'];
                $values = array_merge(array_column($data['official_examples'], 'value'), $controls, $data['positional'], $data['endpoints'], array_column($data['matrix_transitions'] ?? [], 'value'));
                $assert(count($values) === $nativeSize, 'complete independent native population');
                foreach ($values as $raw) {
                    $grouped = $width === 10 ? '+++'.substr($raw, 0, 3).'/'.substr($raw, 3, 4).'/'.substr($raw, 7).'+++' : substr($raw, 0, 2).' '.implode(' ', str_split(substr($raw, 2), 5));
                    foreach ([$raw, $grouped, " \t\r\n\v\f".$raw."\f\v\n\r\t "] as $input) {
                        $number = $class::parse($input);
                        $assert($number->compact() === $raw && $number->value === $raw && $number->value() === $raw, 'canonical bytes and significant zeros');
                        $assert($number->getReference() === substr($raw, 0, $width) && $number->$controlGetter() === substr($raw, $width), 'typed reference and textual control');
                        $assert($number->format() === $raw && $number->format($format::Separated) === $grouped && $number->format($format::Masked) === str_repeat('*', strlen($raw)), 'raw printed and fully masked presentation');
                        $assert((string) $number === $raw && $number->jsonSerialize() === $raw && json_encode($number) === json_encode($raw), 'canonical scalar serialization');
                        $assert($class::check($input) === null && $class::isValid($input) && $class::tryParse($input)?->compact() === $raw, 'nonthrowing success contract');
                    }
                }
                foreach ($controls as $raw) {
                    foreach (range(0, $width === 10 ? 99 : 9) as $n) {
                        $digits = $width === 10 ? sprintf('%02d', $n) : (string) $n;
                        $assert($class::check(substr($raw, 0, $width).$digits) === ($digits === substr($raw, $width) ? null : GenericInvalidReason::InvalidChecksum), 'every control alternative');
                    }
                }
                $example = $data['official_examples'][0]['value'];
                $malformed = $width === 10 ? ['++010/8068/17183++', '010/8068/17183', '+++010//8068/17183+++'] : ['21  00000 00003 13947 14300 09017', '18 78583', '21-00000-00003-13947-14300-09017'];
                foreach (array_merge(['', ' ', 'RF18539007547034', "\u{00A0}".$example, $example."\0"], $malformed) as $bad) {
                    $assert($class::check($bad) === GenericInvalidReason::InvalidFormat, 'ASCII and exact printed envelope');
                }
                foreach (['1', substr($example, 0, -1), $example.'0'] as $bad) {
                    $assert($class::check($bad) === GenericInvalidReason::InvalidLength, 'fixed compact width');
                }
                $assert($class::check(str_repeat('0', $width + ($width === 10 ? 2 : 1))) === ($width === 10 ? GenericInvalidReason::InvalidChecksum : GenericInvalidReason::InvalidComponent), 'distinct zero reference rules');
                $assert($class::check(str_repeat(' ', 129 - strlen($example)).$example) === InputRejection::TooLarge, 'original input guard');
                $assert($class::parse(str_repeat(' ', 128 - strlen($example)).$example)->compact() === $example, 'original input budget seam');
                $assert($class::corroboration() === [Corroboration::Checksum], 'local checksum corroboration only');
                $population[$directory] = count($values);
            } else {
                $assert(count($data['rows']) === $seedSize, 'complete independent seed population');
                foreach ($data['rows'] as $row) {
                    $raw = $class::fake(seed: $row['seed'], now: new DateTimeImmutable('1800-01-01'))->compact();
                    $assert($raw === $row['value'], 'independent seeded expected reference');
                    $assert($class::fake($row['seed'])->compact() === $raw && $class::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact() === $raw, 'uint32 signed and positional seed contract');
                    $reference = new Random($row['seed']);
                    foreach ($row['draws_u32'] as $word) {
                        $assert($reference->nextFloat() === $word / 4294967296, 'every independent PRNG word');
                    }
                    $actual = new Random($row['seed']);
                    $assert($faker::build($actual) === $raw && $actual->nextFloat() === $reference->nextFloat(), 'exact local draw count');
                    mt_srand(491738);
                    $expected = [mt_rand(), mt_rand()];
                    mt_srand(491738);
                    $class::fake(seed: $row['seed']);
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
                };
                $assert($class::fake(seed: 42, now: $clock)->compact() === $data['rows'][42]['value'], 'clock remains uninspected');
                foreach ([[], ['seed' => null], [null, null], ['now' => $clock]] as $arguments) {
                    mt_srand(491738);
                    $seed = mt_rand(0, 0x7FFFFFFF);
                    $expected = [mt_rand(), mt_rand()];
                    mt_srand(491738);
                    $raw = $class::fake(...$arguments)->compact();
                    $assert([mt_rand(), mt_rand()] === $expected && $raw === $class::fake(seed: $seed)->compact(), 'null seed consumes one global draw');
                }
                $population[$directory] = count($data['rows']);
            }
        }
    }
    foreach ([OgmVcs::class, QrReference::class, Random::class] as $class) {
        $path = (new ReflectionClass($class))->getFileName();
        $assert(is_string($path) && str_starts_with(realpath($path), $root.'/src/'), 'actual source identity');
        $paths[$class] = $path;
    }
} catch (Throwable $error) {
    if (str_starts_with($error->getMessage(), 'Payment independent '.$surface.' check failed:')) {
        throw $error;
    }
    throw new RuntimeException('Payment independent '.$surface.' check failed: unexpected '.get_class($error), previous: $error);
}
$included = array_values(array_filter(get_included_files(), static fn (string $path): bool => str_starts_with($path, $root.'/src/')));
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'root' => $root, 'surface' => $surface, 'checks' => $checks, 'population' => $population, 'own_paths' => $paths, 'included_source' => $included], JSON_THROW_ON_ERROR)."\n";
