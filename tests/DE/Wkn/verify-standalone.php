<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Source-only observer used by the established focused physical-fault procedure.
use Stdnum\DE\Wkn;
use Stdnum\DE\WknFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;

$root = realpath($argv[1] ?? dirname(__DIR__, 3));
$surface = $argv[2] ?? 'native';
if ($root === false || ! in_array($surface, ['native', 'runtime'], true)) {
    throw new RuntimeException('Missing WKN source tree or observer surface.');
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
        throw new RuntimeException('WKN independent '.$surface.' check failed: '.$label);
    }
};
try {
    if ($surface === 'native') {
        $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['official_examples']) === 7 && count($data['positions']) === 204 && count($data['legacy']) === 12 && count($data['broad_lexical']) === 6, 'complete native population');
        $values = array_merge($data['official_examples'], array_column($data['positions'], 'value'), $data['legacy'], $data['broad_lexical']);
        foreach ($values as $raw) {
            $assert(Wkn::check($raw) === null, 'independent positive lexical value');
            $number = Wkn::parse($raw);
            $assert($number->compact() === $raw && $number->value() === $raw && $number->value === $raw, 'retained six significant characters');
            $assert($number->format() === $raw && $number->format(WknFormat::Raw) === $raw && $number->format(WknFormat::Masked) === '******', 'raw and fully masked presentation');
            $assert((string) $number === $raw && $number->jsonSerialize() === $raw && json_encode($number) === json_encode($raw), 'canonical serialization');
            $assert(Wkn::isValid($raw) && Wkn::tryParse($raw)?->compact() === $raw, 'nonthrowing public contract');
        }
        foreach (range(0, 5) as $position) {
            foreach (str_split('IOabcdefghijklmnopqrstuvwxyz') as $character) {
                $assert(Wkn::check(substr_replace('A01234', $character, $position, 1)) === GenericInvalidReason::InvalidFormat, 'excluded letters and lowercase');
            }
        }
        foreach (['', 'I', 'O', 'IO', 'I000000', '000000O', ' PAG911', 'PAG911 ', "PAG911\n", 'PAG-911', 'PAG９11', 'PAG١11'] as $raw) {
            $assert(Wkn::check($raw) === GenericInvalidReason::InvalidFormat, 'bare ASCII uppercase only');
        }
        foreach (['PAG91', 'PAG9111', str_repeat('1', 128)] as $raw) {
            $assert(Wkn::check($raw) === GenericInvalidReason::InvalidLength, 'fixed width');
        }
        $assert(Wkn::check(str_repeat('1', 129)) === InputRejection::TooLarge, 'original input bound');
        $assert(Wkn::corroboration() === [], 'format only evidence');
        $population = count($values);
    } else {
        $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $assert(count($data['rows']) === 72 && $data['draws'] === 6, 'complete seed population');
        foreach ($data['rows'] as $row) {
            $raw = Wkn::fake(seed: $row['seed'])->compact();
            $assert($raw === $row['value'], 'independent six draw seed expectation');
            $assert(Wkn::fake($row['seed'])->compact() === $raw && Wkn::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact() === $raw, 'uint32 equivalence');
            mt_srand(712349);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(712349);
            Wkn::fake(seed: $row['seed']);
            $assert([mt_rand(), mt_rand()] === $expected, 'explicit seed global MT isolation');
        }
        $clock = new class ('2026-11-12') extends DateTimeImmutable {
            public function format(string $format): string
            {
                throw new LogicException('WKN clock was inspected.');
            }

            public function getTimestamp(): int
            {
                throw new LogicException('WKN clock was inspected.');
            }
        };
        foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31'), $clock] as $now) {
            $assert(Wkn::fake(seed: 42, now: $now)->compact() === $data['rows'][42]['value'], 'ignored clock');
        }
        mt_srand(712349);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand()];
        mt_srand(712349);
        $raw = Wkn::fake()->compact();
        $assert([mt_rand(), mt_rand()] === $expected && $raw === Wkn::fake(seed: $seed)->compact(), 'single omitted global seed draw');
        $population = count($data['rows']);
    }
    $paths = array_values(array_filter(get_included_files(), static fn (string $path): bool => str_starts_with($path, $root.'/src/')));
    echo json_encode(['status' => 'PASS', 'root' => $root, 'php' => PHP_VERSION, 'surface' => $surface, 'checks' => $checks, 'population' => $population, 'included_source' => $paths], JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
