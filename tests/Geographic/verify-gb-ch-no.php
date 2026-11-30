<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/**
 * Offline, independently expanded HMRC/BSV/Brreg formation assertions.
 *
 * Run: php tests/Geographic/verify-gb-ch-no.php
 * Fault controls: php tests/Geographic/verify-gb-ch-no.php --faults=/outside/repo
 * Each control changes a physical copy, reads its bytes back, requires positive
 * PHPUnit assertion failures with zero errors/skips, restores exact bytes and
 * requires the same population to pass. No authority or personal query occurs.
 */

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;

$repository = dirname(__DIR__, 2);
require $repository.'/vendor/autoload.php';
// PHPUnit's failure exporter needs its normal configuration, even though this
// standalone verifier does not load a test suite or framework host.
(new PHPUnit\TextUI\Configuration\Builder())->build([__FILE__, '--no-configuration']);
$options = getopt('', ['sources:', 'faults:']);
$sources = isset($options['sources']) && is_string($options['sources']) ? $options['sources'] : $repository.'/src';

/** @return array{code:int, result:array<string, mixed>, stderr:string} */
function geographicChild(string $sources): array
{
    $process = proc_open([PHP_BINARY, __FILE__, '--sources='.$sources], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes);
    if (! is_resource($process)) {
        throw new RuntimeException('Cannot start the independent formation verifier.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    $result = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
    if (! is_array($result) || ($result['assertions'] ?? 0) < 1 || ($result['source_files'] ?? []) === []) {
        throw new RuntimeException('The formation verifier returned no complete positive population.');
    }

    return ['code' => $code, 'result' => $result, 'stderr' => $stderr];
}

/** @return array<string, string> Relative path to actual bytes. */
function geographicFiles(string $sources): array
{
    $files = [];
    foreach (['GB', 'CH', 'NO'] as $country) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sources.'/'.$country, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $relative = $country.'/'.substr($file->getPathname(), strlen($sources.'/'.$country.'/'));
                $files[$relative] = file_get_contents($file->getPathname());
            }
        }
    }
    ksort($files);
    if (count($files) !== 13) {
        throw new RuntimeException('Unexpected GB/CH/NO source population.');
    }

    return $files;
}

if (isset($options['faults']) && is_string($options['faults'])) {
    $out = rtrim($options['faults'], '/');
    if (! is_dir($out) && ! mkdir($out, 0777, true)) {
        throw new RuntimeException('Cannot create the external evidence directory.');
    }
    $copy = $out.'/physical-sources-'.getmypid();
    if (file_exists($copy) || ! mkdir($copy)) {
        throw new RuntimeException('The physical source directory must be new.');
    }
    $baselineFiles = geographicFiles($sources);
    foreach ($baselineFiles as $relative => $bytes) {
        $target = $copy.'/'.$relative;
        if (! is_dir(dirname($target))) {
            mkdir(dirname($target), 0777, true);
        }
        if (file_put_contents($target, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('A source-copy write failed.');
        }
    }
    if (geographicFiles($copy) !== $baselineFiles) {
        throw new RuntimeException('The physical baseline does not equal its source.');
    }
    $baseline = geographicChild($copy);
    if ($baseline['code'] !== 0 || $baseline['result']['failures'] !== 0 || $baseline['result']['errors'] !== 0 || $baseline['result']['skips'] !== 0) {
        throw new RuntimeException('Physical-copy baseline must pass before fault controls.');
    }

    $faults = [
        'ahv-parity' => ['CH/Internal/AhvCheckDigit.php', '[1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3]', '[3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1]'],
        'ahv-prefix-bypass' => ['CH/Ahv.php', "if (! str_starts_with(\$normalized, '756'))", "if (false && ! str_starts_with(\$normalized, '756'))"],
        'ahv-checksum-bypass' => ['CH/Ahv.php', 'if (AhvCheckDigit::calculate(', 'if (false && AhvCheckDigit::calculate('],
        'no-coupled-weight' => ['NO/Internal/OrganisationCheckDigit.php', '[3, 2, 7, 6, 5, 4, 3, 2]', '[4, 2, 7, 6, 5, 4, 3, 2]'],
        'no-zero-residue' => ['NO/Internal/OrganisationCheckDigit.php', '0 => 0,', '0 => 1,'],
        'no-unusable-residue' => ['NO/Internal/OrganisationCheckDigit.php', '1 => null,', '1 => 0,'],
        'no-leading-zero-ban' => ['NO/Organisasjonsnummer.php', 'if (OrganisationCheckDigit::calculate(', "if (\$normalized[0] === '0') { throw InvalidOrganisasjonsnummerException::invalidChecksum(\$normalized); }\n            if (OrganisationCheckDigit::calculate("],
        'nino-positional-o' => ['GB/Internal/NinoComponents.php', "\$number[1] !== 'O'", "\$number[0] !== 'O'"],
        'nino-prohibited-pair' => ['GB/Internal/NinoComponents.php', "['BG', 'GB', 'KN', 'NK', 'NT', 'TN', 'ZZ']", "['GB', 'KN', 'NK', 'NT', 'TN', 'ZZ']"],
        'nino-width' => ['GB/Nino.php', 'strlen($normalized) !== 9', 'strlen($normalized) !== 8'],
    ];
    $receipts = [];
    foreach ($faults as $name => [$relative, $before, $after]) {
        $original = $baselineFiles[$relative];
        $mutated = str_replace($before, $after, $original, $replacements);
        if ($replacements !== 1 || $mutated === $original) {
            throw new RuntimeException('A declared defect did not match exactly once: '.$name);
        }
        $path = $copy.'/'.$relative;
        try {
            file_put_contents($path, $mutated);
            $readback = file_get_contents($path);
            if ($readback !== $mutated || hash('sha256', $readback) === hash('sha256', $original)) {
                throw new RuntimeException('The defect was not proven applied: '.$name);
            }
            $red = geographicChild($copy);
            file_put_contents($out.'/'.$name.'-attempt.json', json_encode($red, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
            if ($red['code'] !== 1 || $red['result']['failures'] < 1 || $red['result']['errors'] !== 0 || $red['result']['skips'] !== 0) {
                throw new RuntimeException('The defect did not produce assertion-only RED: '.$name);
            }
            $receipts[$name] = ['path' => $relative, 'original_sha256' => hash('sha256', $original), 'applied_sha256' => hash('sha256', $readback), 'red' => $red];
        } finally {
            file_put_contents($path, $original);
        }
        if (geographicFiles($copy) !== $baselineFiles) {
            throw new RuntimeException('The source did not restore byte-identically: '.$name);
        }
        $green = geographicChild($copy);
        if ($green['code'] !== 0 || $green['result']['failures'] !== 0 || $green['result']['errors'] !== 0 || $green['result']['skips'] !== 0 || $green['result']['assertions'] !== $baseline['result']['assertions']) {
            throw new RuntimeException('Restored GREEN did not preserve the baseline population: '.$name);
        }
        $receipts[$name]['restored_sha256'] = hash_file('sha256', $path);
        $receipts[$name]['green'] = $green;
    }
    $evidence = ['php' => PHP_VERSION, 'source_root' => realpath($sources), 'physical_copy' => realpath($copy), 'baseline' => $baseline, 'controls' => $receipts];
    $json = json_encode($evidence, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
    if (file_put_contents($out.'/native-controls.json', $json) !== strlen($json)) {
        throw new RuntimeException('The evidence write failed.');
    }
    echo json_encode(['controls' => count($receipts), 'baseline_assertions' => $baseline['result']['assertions'], 'errors' => 0, 'skips' => 0, 'restored' => true], JSON_THROW_ON_ERROR), "\n";
    exit(0);
}

$sources = realpath($sources) ?: throw new RuntimeException('Source root does not exist.');
spl_autoload_register(static function (string $class) use ($sources): void {
    foreach (['Stdnum\\GB\\', 'Stdnum\\CH\\', 'Stdnum\\NO\\'] as $prefix) {
        if (str_starts_with($class, $prefix)) {
            $path = $sources.'/'.str_replace('\\', '/', substr($class, strlen('Stdnum\\'))).'.php';
            if (is_file($path)) {
                require $path;
            }

            return;
        }
    }
}, prepend: true);

$failures = [];
$errors = [];
$assertions = 0;
$sourceFiles = [];
$same = static function (mixed $actual, mixed $expected, string $label) use (&$assertions, &$failures): void {
    $assertions++;
    try {
        Assert::assertSame($expected, $actual, $label);
    } catch (AssertionFailedError) {
        $failures[] = $label;
    }
};

try {
    $types = [
        'gb.nino' => [Stdnum\GB\Nino::class, Stdnum\Tests\GB\Nino\TestVectors::class],
        'ch.ahv' => [Stdnum\CH\Ahv::class, Stdnum\Tests\CH\Ahv\TestVectors::class],
        'no.organisasjonsnummer' => [Stdnum\NO\Organisasjonsnummer::class, Stdnum\Tests\NO\Organisasjonsnummer\TestVectors::class],
    ];
    foreach ($types as $id => [$class, $vectors]) {
        $file = (new ReflectionClass($class))->getFileName();
        $expectedFile = realpath($sources.'/'.str_replace('\\', '/', substr($class, strlen('Stdnum\\'))).'.php');
        $same($file, $expectedFile, $id.' executes its selected physical source');
        $sourceFiles[$class] = ['path' => $file, 'sha256' => hash_file('sha256', $file)];
        foreach ($vectors::VALID as $value) {
            $same($class::isValid($value), true, $id.' frozen valid vector');
            $number = $class::tryParse($value);
            if ($number !== null) {
                $same($number->compact(), $value, $id.' exact frozen roundtrip');
                $same($number->jsonSerialize(), $value, $id.' raw core JSON');
            }
        }
        foreach (['FORMAT', 'LENGTH', 'COMPONENT', 'CHECKSUM'] as $kind) {
            $constants = (new ReflectionClass($vectors))->getConstants();
            $expected = constant(GenericInvalidReason::class.'::Invalid'.ucfirst(strtolower($kind)));
            foreach ($constants['INVALID_'.$kind] ?? [] as $value) {
                $same($class::check($value), $expected, $id.' frozen invalid '.$kind);
            }
        }
        $same($class::corroboration(), $id === 'gb.nino' ? [] : [Corroboration::Checksum], $id.' actual corroboration');
    }

    // HMRC's two independently enumerated positional domains, not the native
    // exclusion constant or its helper. PY/PZ follow its ordinary-prefix rule.
    $firstLetters = str_split('ABCEGHJKLMNOPRSTWXYZ');
    $secondLetters = str_split('ABCEGHJKLMNPRSTWXYZ');
    foreach (range('A', 'Z') as $first) {
        foreach (range('A', 'Z') as $second) {
            $permitted = in_array($first, $firstLetters, true)
                && in_array($second, $secondLetters, true)
                && ! in_array($first.$second, ['BG', 'GB', 'KN', 'NK', 'NT', 'TN', 'ZZ'], true);
            foreach (['A', 'D', 'E'] as $suffix) {
                $same(Stdnum\GB\Nino::isValid($first.$second.'000000'.$suffix), $permitted && $suffix !== 'E', 'HMRC positional alphabet/pair/suffix');
            }
        }
    }
    foreach (['0', '9', str_repeat('1', 64)] as $value) {
        $same(Stdnum\GB\Nino::check($value), GenericInvalidReason::InvalidLength, 'NINO alphabet precedes independent width');
    }
    $same(Stdnum\GB\Nino::check('A1123456A'), GenericInvalidReason::InvalidComponent, 'NINO fixed positions are components');
    $same(Stdnum\GB\Nino::tryParse(" ab 12 34 56 a\n")?->compact(), 'AB123456A', 'NINO whitespace/case normalization');
    $same(Stdnum\CH\Ahv::tryParse(" 756.0000.0000.02\n")?->compact(), '7560000000002', 'AHV dot/whitespace normalization');
    $same(Stdnum\NO\Organisasjonsnummer::tryParse(" 100 000 008\n")?->compact(), '100000008', 'orgno whitespace normalization');

    // BSV Annex7 is expanded independently: individual body characters with
    // odd/even positional coefficients. The zero-check anchor sums to40.
    $ahvControl = static function (string $body): int {
        $sum = (int) $body[0] + 3 * (int) $body[1] + (int) $body[2] + 3 * (int) $body[3]
            + (int) $body[4] + 3 * (int) $body[5] + (int) $body[6] + 3 * (int) $body[7]
            + (int) $body[8] + 3 * (int) $body[9] + (int) $body[10] + 3 * (int) $body[11];

        return (1000 - $sum) % 10;
    };
    $same(Stdnum\CH\Ahv::isValid('7560000000040'), true, 'BSV multiple-of-ten gives check zero');
    foreach (['000', '001', '755', '757', '999'] as $prefix) {
        $body = $prefix.'000000000';
        $same(Stdnum\CH\Ahv::check($body.$ahvControl($body)), GenericInvalidReason::InvalidComponent, 'AHV wrong prefix with correct independent checksum');
    }
    for ($serial = 0; $serial < 2000; $serial++) {
        $body = '756'.sprintf('%09d', $serial);
        $control = $ahvControl($body);
        for ($digit = 0; $digit <= 9; $digit++) {
            $same(Stdnum\CH\Ahv::isValid($body.$digit), $digit === $control, 'BSV independent body/control sweep');
        }
    }
    $same(method_exists(Stdnum\CH\Ahv::class, 'fake'), false, 'AHV has no generation method');
    $same(is_a(Stdnum\CH\Ahv::class, Fakeable::class, true), false, 'AHV has no generation marker');

    // Brreg's original image places3 under its FIRST digit. No native helper or
    // weight table supplies these independently expanded eight products.
    $orgResidue = static function (string $body): int {
        return (3 * (int) $body[0] + 2 * (int) $body[1] + 7 * (int) $body[2] + 6 * (int) $body[3]
            + 5 * (int) $body[4] + 4 * (int) $body[5] + 3 * (int) $body[6] + 2 * (int) $body[7]) % 11;
    };
    $residues = [];
    for ($serial = 0; $serial < 2000; $serial++) {
        $body = sprintf('%08d', $serial);
        $residue = $orgResidue($body);
        $residues[$residue] = true;
        for ($digit = 0; $digit <= 9; $digit++) {
            $expected = $residue !== 1 && ($residue + $digit) % 11 === 0;
            $same(Stdnum\NO\Organisasjonsnummer::isValid($body.$digit), $expected, 'Brreg all residues, controls and leading-zero bodies');
        }
    }
    $same(count($residues), 11, 'Brreg independent sweep reaches every residue');

    $now = new DateTimeImmutable('2026-06-15 12:00:00 UTC');
    $other = new DateTimeImmutable('1800-01-01 UTC');
    foreach (['gb.nino', 'no.organisasjonsnummer'] as $id) {
        $class = $types[$id][0];
        for ($seed = 0; $seed < 2000; $seed++) {
            try {
                $value = $class::fake(seed: $seed, now: $now)->compact();
            } catch (Stdnum\InvalidNumberException) {
                $same(false, true, $id.' Faker constructs its sourced domain');

                continue;
            }
            $same(strlen($value), 9, $id.' Faker fixed width');
            $same($class::fake(seed: $seed, now: $now)->compact(), $value, $id.' Faker determinism');
            $same($class::fake(seed: $seed, now: $other)->compact(), $value, $id.' Faker ignores now');
            $same($class::fake(seed: $seed + 4294967296)->compact(), $value, $id.' Faker uses shared uint32 seed');
            if ($id === 'gb.nino') {
                $same(substr($value, 0, 2), 'AB', 'NINO Faker chosen prefix subset');
                $same(ctype_digit(substr($value, 2, 6)), true, 'NINO Faker six decimal digits');
                $same(in_array($value[8], ['A', 'B', 'C', 'D'], true), true, 'NINO Faker allowed suffix');
            } else {
                $same(ctype_digit($value), true, 'orgno Faker decimal string');
                $residue = $orgResidue(substr($value, 0, 8));
                $same($residue !== 1, true, 'orgno Faker excludes unusable residue');
                $same(($residue + (int) $value[8]) % 11, 0, 'orgno Faker independent arithmetic');
            }
        }
    }
} catch (Throwable $error) {
    $errors[] = $error::class.': '.$error->getMessage();
}

$result = ['php' => PHP_VERSION, 'assertions' => $assertions, 'failures' => count($failures), 'errors' => count($errors), 'skips' => 0,
    'failure_labels' => array_slice(array_values(array_unique($failures)), 0, 20), 'error_messages' => $errors, 'source_files' => $sourceFiles];
echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), "\n";
exit($failures === [] && $errors === [] ? 0 : 1);
