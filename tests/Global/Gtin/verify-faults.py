#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove bounded GTIN checks discriminate physical behavioral defects.

Requires a dependency-installed disposable package without .git. Every applied
source/fixture mutation is read back, tested with positive actual JUnit assertion
populations, restored byte/mode exact and followed by GREEN. Bootstrap, syntax,
zero-test, skipped and error populations cannot qualify. No working tree or
remote service is mutated. Broader preservation/framework controls are separate.
"""
import argparse
import hashlib
import json
from pathlib import Path
import stat
import subprocess
import xml.etree.ElementTree as ET

CHECK = 'src/Global/Internal/GtinChecksum.php'
FAKER = 'src/Global/Internal/GtinFaker.php'
QUALITY = 'resources/registry/faker-quality.generated.json'
MANIFEST = 'resources/registry/manifest.generated.php'
PRESENTER = 'src/Integration/IdentifierPresenter.php'
NATIVE = 'src/Global/Gtin{}.php'
PROBE = r'''<?php

declare(strict_types=1);

use Stdnum\Global\Gtin8;
use Stdnum\Global\Gtin12;
use Stdnum\Global\Gtin13;
use Stdnum\Global\Gtin14;
use Stdnum\Global\Internal\GtinChecksum;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Registry\Registry;

it('observes all frozen GTIN positives through guarded actual parsing', function (): void {
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['cases'])->toHaveCount(4)->and($data['official_examples'])->toHaveCount(8);
    foreach ($data['cases'] as $case) {
        $class = 'Stdnum\\Global\\Gtin'.$case['width'];
        $values = array_merge([$case['all_zero'], $case['leading_zero']], array_column($case['controls'], 'value'), array_column($case['positional'], 'value'), array_column($case['prefix_values'], 'value'));
        foreach ($values as $raw) {
            $error = null;
            try { $number = $class::parse($raw); } catch (Throwable $caught) { $error = $caught; }
            expect($error)->toBeNull();
            expect($number->compact())->toBe($raw);
        }
    }
    foreach ($data['official_examples'] as $row) {
        $class = 'Stdnum\\Global\\Gtin'.$row['width'];
        $error = null;
        try { $number = $class::parse($row['value']); } catch (Throwable $caught) { $error = $caught; }
        expect($error)->toBeNull();
        expect($number->compact())->toBe($row['value']);
    }
    foreach ($data['indicator_values'] as $raw) {
        $error = null;
        try { $number = Gtin14::parse($raw); } catch (Throwable $caught) { $error = $caught; }
        expect($error)->toBeNull();
        expect($number->compact())->toBe($raw);
    }
});

it('observes frozen GTIN generation through guarded actual construction', function (): void {
    $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['cases'])->toHaveCount(4);
    foreach ($data['cases'] as $case) {
        $class = 'Stdnum\\Global\\Gtin'.$case['width'];
        expect($case['rows'])->toHaveCount(2008);
        foreach ($case['rows'] as [$seed, $expected]) {
            $error = null;
            try { $number = $class::fake(seed: $seed); } catch (Throwable $caught) { $error = $caught; }
            expect($error)->toBeNull();
            expect($number->compact())->toBe($expected);
        }
    }
});

it('observes ignored GTIN clocks through guarded actual calls', function (): void {
    $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $clock = new class ('2026-11-09') extends DateTimeImmutable {
        public function getTimestamp(): int { throw new LogicException('A GTIN has no generation clock dependency.'); }
    };
    foreach ($data['cases'] as $case) {
        $class = 'Stdnum\\Global\\Gtin'.$case['width'];
        $error = null;
        try { $number = $class::fake(seed: 42, now: $clock); } catch (Throwable $caught) { $error = $caught; }
        expect($error)->toBeNull();
        expect($number->compact())->toBe($case['rows'][42][1]);
    }
});

it('observes actual global GTIN Registry membership without projecting context', function (): void {
    foreach ([8, 12, 13, 14] as $width) {
        $rows = array_values(array_filter(Registry::all(), static fn (array $entry): bool => $entry['id'] === 'global.gtin'.$width));
        expect($rows)->toHaveCount(1);
        expect($rows[0]['class'])->toBe('Stdnum\\Global\\Gtin'.$width)
            ->and($rows[0]['iso'])->toBeNull()->and($rows[0]['scheme'])->toBe('global')->and($rows[0]['kind'])->toBe('product');
    }
});

it('observes actual GTIN TypeError arguments independently of attribute reflection', function (): void {
    $old = ini_set('zend.exception_ignore_args', '0');
    try {
        foreach ([Gtin8::class, Gtin12::class, Gtin13::class, Gtin14::class, GtinChecksum::class] as $class) {
            $methods = $class === GtinChecksum::class ? ['checkDigit', 'isValid'] : ['parse', 'fake'];
            foreach ($methods as $method) {
                $error = null;
                try { $class::$method(['private-gtin-trace-842196']); } catch (TypeError $caught) { $error = $caught; }
                expect($error)->toBeInstanceOf(TypeError::class);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === $class && ($frame['function'] ?? '') === $method));
                expect($frames)->toHaveCount(1);
                foreach ($frames[0]['args'] as $arg) { expect($arg)->toBeInstanceOf(SensitiveParameterValue::class); }
            }
        }
    } finally { ini_set('zend.exception_ignore_args', $old); }
});

it('observes actual GTIN selected masks and canonical defaults', function (): void {
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $presenter = new IdentifierPresenter;
    foreach ($data['cases'] as $case) {
        $class = 'Stdnum\\Global\\Gtin'.$case['width'];
        $raw = $case['leading_zero'];
        $number = $class::parse($raw);
        $error = null;
        try { $masked = $presenter->present($number, 'masked'); } catch (Throwable $caught) { $error = $caught; }
        expect($error)->toBeNull();
        expect($masked)->toBe($raw[0].str_repeat('*', $case['width'] - 2).substr($raw, -1))->not->toBe($raw)
            ->and($presenter->present($number))->toBe($raw);
    }
});
'''


def digest(raw):
    return hashlib.sha256(raw).hexdigest()


def replacement(before, after):
    def change(raw):
        old, new = before.encode(), after.encode()
        if raw.count(old) != 1:
            raise ValueError('Fault anchor must occur exactly once: ' + before)
        return raw.replace(old, new, 1)
    return change


def quality(width, key, value):
    def change(raw):
        data = json.loads(raw)
        rows = [row for row in data['rows'] if row['id'] == 'global.gtin' + str(width)]
        assert len(rows) == 1
        if key == 'quality_levels':
            rows[0][key] = value
        elif key == 'first_control_grade':
            rows[0]['control_rules'][0]['evidence_grade'] = value
        else:
            rows[0]['assignment'][key] = value
        return (json.dumps(data, indent=2) + '\n').encode()
    return change


def faults():
    return [
        ('reversed-GS1-three-one-weights', CHECK, replacement('$weight = 3;', '$weight = 1;'), 'probe', 'GTIN positives'),
        ('one-width-control-parity', NATIVE.format(13), replacement('GtinChecksum::isValid($normalized)', 'GtinChecksum::isValid(strrev(substr($normalized, 0, -1)).substr($normalized, -1))'), 'probe', 'GTIN positives'),
        ('unchecked-control-digit', CHECK, replacement('self::checkDigit(substr($value, 0, -1)) === (int) substr($value, -1)', 'true'), 'native', 'frozen GS1 controls'),
        ('control-zero-becomes-ten', CHECK, replacement('return (10 - $sum % 10) % 10;', 'return 10 - $sum % 10;'), 'probe', 'GTIN positives'),
        ('lost-GTIN12-leading-zero', NATIVE.format(12), replacement('$this->value = $normalized;', '$this->value = (string) (int) $normalized;'), 'probe', 'GTIN positives'),
        ('stripped-GTIN8-leading-zero', NATIVE.format(8), replacement('$this->value = $normalized;', "$this->value = ltrim($normalized, '0');"), 'probe', 'GTIN positives'),
        ('GTIN14-zero-filler-refusal', NATIVE.format(14), replacement('$this->value = $normalized;', "if ($normalized[0] === '0') { throw InvalidGtin14Exception::invalidChecksum($normalized); }\n            $this->value = $normalized;"), 'probe', 'GTIN positives'),
        ('GTIN14-variable-indicator-refusal', NATIVE.format(14), replacement('$this->value = $normalized;', "if ($normalized[0] === '9') { throw InvalidGtin14Exception::invalidChecksum($normalized); }\n            $this->value = $normalized;"), 'probe', 'GTIN positives'),
        ('GTIN14-invalid-padding-equivalence', NATIVE.format(14), replacement('$this->value = $normalized;', "$this->value = '1'.substr($normalized, 1);"), 'probe', 'GTIN positives'),
        ('UPC-E-implicit-GTIN8-expansion', NATIVE.format(8), replacement('$this->value = $normalized;', "$this->value = $normalized === '01234558' ? '012345000058' : $normalized;"), 'native', 'UPC-E numeric ambiguity'),
        ('invented-GS1-eight-allocation-ban', NATIVE.format(8), replacement('$this->value = $normalized;', "if (str_starts_with($normalized, '000') || str_starts_with($normalized, '952')) { throw InvalidGtin8Exception::invalidChecksum($normalized); }\n            $this->value = $normalized;"), 'probe', 'GTIN positives'),
        ('unsupported-manufacturer-country-inference', NATIVE.format(13), replacement('public function value(): string', "public function country(): string { return 'RO'; }\n\n    public function value(): string"), 'native', 'exact immutable native'),
        ('input-bound-after-normalization', NATIVE.format(8), replacement('if (InputBound::exceeds($value)) {', 'if (false) {'), 'native', 'reason precedence'),
        ('Unicode-digit-tolerance', NATIVE.format(12), replacement("preg_match('/\\A[0-9]+\\z/D', $normalized)", "preg_match('/\\A\\p{N}+\\z/uD', $normalized)"), 'native', 'reason precedence'),
        ('incorrect-fixed-grouping-Faker-indicators', FAKER, replacement('nextInt(1, 8)', 'nextInt(0, 9)'), 'probe', 'GTIN generation'),
        ('incorrect-decimal-Faker-domain', FAKER, replacement('nextInt(0, 9)', 'nextInt(1, 9)'), 'probe', 'GTIN generation'),
        ('extra-local-Faker-draw', FAKER, replacement("$body = $width === 14", "$rng->nextFloat();\n        $body = $width === 14"), 'probe', 'GTIN generation'),
        ('wrong-Faker-seed', NATIVE.format(12), replacement('Fake::rng($seed)', 'Fake::rng($seed === null ? null : ($seed ^ 1))'), 'probe', 'GTIN generation'),
        ('extra-global-MT-draw', NATIVE.format(8), replacement('return new static(GtinFaker::build(8, Fake::rng($seed)));', 'mt_rand();\n        return new static(GtinFaker::build(8, Fake::rng($seed)));'), 'faker', 'preserves global MT'),
        ('unexpected-Faker-clock-inspection', NATIVE.format(14), replacement('return new static(GtinFaker::build(14, Fake::rng($seed)));', '$now?->getTimestamp();\n        return new static(GtinFaker::build(14, Fake::rng($seed)));'), 'probe', 'ignored GTIN clocks'),
        ('native-TypeError-input-leak', NATIVE.format(8), replacement('public static function parse(#[\\SensitiveParameter] string $value)', 'public static function parse(string $value)'), 'probe', 'actual GTIN TypeError'),
        ('Faker-TypeError-seed-leak', NATIVE.format(12), replacement('#[\\SensitiveParameter] ?int $seed = null,', '?int $seed = null,'), 'probe', 'actual GTIN TypeError'),
        ('arithmetic-TypeError-input-leak', CHECK, replacement('public static function checkDigit(#[\\SensitiveParameter] string $body)', 'public static function checkDigit(string $body)'), 'probe', 'actual GTIN TypeError'),
        ('native-mask-raw-disclosure', NATIVE.format(13), replacement('Gtin13Format::Masked => Mask::window($this->value, 1, 11),', 'Gtin13Format::Masked => $this->value,'), 'probe', 'selected masks'),
        ('masked-default-presentation', PRESENTER, replacement("public function present(\n        #[\\SensitiveParameter] mixed $identifier,\n        #[\\SensitiveParameter] string|UnitEnum $representation = 'canonical',", "public function present(\n        #[\\SensitiveParameter] mixed $identifier,\n        #[\\SensitiveParameter] string|UnitEnum $representation = 'masked',"), 'probe', 'selected masks'),
        ('wrong-Faker-quality-label', QUALITY, quality(8, 'quality_levels', ['LEXICAL_ONLY']), 'faker', 'withholding issuer-allocation'),
        ('false-Faker-issued-guarantee', QUALITY, quality(13, 'issued', True), 'faker', 'withholding issuer-allocation'),
        ('stale-GS1-official-example', 'tests/Global/Gtin/native.generated.json', replacement('"value": "95200002",\n      "source_url":', '"value": "95200003",\n      "source_url":'), 'native', 'attributed official numeric'),
        ('stale-GS1-observed-product', 'tests/Global/Gtin/observed-products.json', replacement('"gtin14": "00763000274412"', '"gtin14": "00763000274413"'), 'native', 'regulator-published actual'),
        ('missing-GS1-observed-source-fixture', 'tests/Global/Gtin/observed-products.json', lambda raw: None, 'native', 'regulator-published actual'),
        ('missing-new-global-registration', MANIFEST, replacement("'id' => 'global.gtin14'", "'id' => 'global.gtin14_lost'"), 'probe', 'Registry membership'),
    ]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--package', required=True, type=Path)
    parser.add_argument('--php', required=True)
    parser.add_argument('--output', required=True, type=Path)
    args = parser.parse_args()
    package, output = args.package.resolve(), args.output.resolve()
    assert not (package / '.git').exists(), 'Refusing to mutate a Git working tree'
    assert (package / 'vendor/autoload.php').is_file()
    output.mkdir(parents=True, exist_ok=True)
    classes = ['Stdnum\\Global\\Gtin' + str(width) for width in [8, 12, 13, 14]]
    classes += ['Stdnum\\Global\\Internal\\GtinChecksum', 'Stdnum\\Global\\Internal\\GtinFaker',
                'Stdnum\\Support\\Fake', 'Stdnum\\Support\\Random', 'Stdnum\\Registry\\Registry',
                'Stdnum\\Integration\\IdentifierPresenter']
    code = 'require "vendor/autoload.php"; $r=[]; foreach (json_decode($argv[1],true) as $c) {$r[$c]=realpath((new ReflectionClass($c))->getFileName());} echo json_encode([PHP_VERSION,$r]);'
    proof = subprocess.run([args.php, '-r', code, json.dumps(classes)], cwd=package, text=True, capture_output=True)
    assert proof.returncode == 0, proof.stderr
    runtime, own = json.loads(proof.stdout)
    assert len(own) == len(classes) and all(path.startswith(str(package / 'src') + '/') for path in own.values()), 'Loaded source escaped own physical tree'
    (output / 'own-source.json').write_text(json.dumps({'php': runtime, 'sources': own}, indent=2) + '\n')
    probe = package / 'tests/Global/Gtin/PhysicalFaultProbeTest.php'
    assert not probe.exists() or probe.read_text() == PROBE, 'Refusing to overwrite an unrelated probe'
    probe.write_text(PROBE)
    paths = {'probe': str(probe.relative_to(package)), 'native': 'tests/Global/Gtin/NativeTest.php', 'faker': 'tests/Global/Gtin/FakerTest.php'}
    baseline_identities = {}

    def run(kind, label, pattern=None):
        xml, log = output / (label + '.xml'), output / (label + '.log')
        command = [args.php, 'vendor/bin/pest', paths[kind], '--parallel', '--processes=28', '--compact', '--log-junit=' + str(xml)]
        if pattern:
            command += ['--filter=' + pattern]
        with log.open('wb') as stream:
            result = subprocess.run(command, cwd=package, stdout=stream, stderr=subprocess.STDOUT, timeout=120)
        assert xml.is_file(), ('No actual JUnit artifact', label, result.returncode)
        root = ET.parse(xml).getroot()
        cases = list(root.iter('testcase'))
        identities = sorted((case.get('class', ''), case.get('name', '')) for case in cases)
        key = (kind, pattern)
        if key not in baseline_identities:
            baseline_identities[key] = identities
        assert identities == baseline_identities[key], ('Changed or truncated test population', label)
        counts = {'exit': result.returncode, 'tests': len(cases), 'assertions': sum(int(case.get('assertions', 0)) for case in cases),
                  'failures': len(root.findall('.//failure')), 'errors': len(root.findall('.//error')), 'skipped': len(root.findall('.//skipped'))}
        assert counts['tests'] > 0 and counts['assertions'] > 0
        assert counts['errors'] == counts['skipped'] == 0, ('Bootstrap/error/skip cannot qualify', label, counts)
        return counts

    for kind in paths:
        green = run(kind, 'baseline-' + kind)
        assert green['exit'] == green['failures'] == 0, ('Baseline not GREEN', kind, green)
    results = []
    for name, filename, change, kind, pattern in faults():
        target = package / filename
        original, mode = target.read_bytes(), stat.S_IMODE(target.stat().st_mode)
        modified = change(original)
        assert original != modified
        record = {'name': name, 'path': filename, 'before_sha256': digest(original), 'applied_sha256': digest(modified) if modified is not None else None, 'mode': mode}
        # Establish the exact selected population GREEN before applying its source fault.
        green_before = run(kind, name + '-before', pattern)
        assert green_before['exit'] == green_before['failures'] == 0
        try:
            if modified is None:
                target.unlink()
                assert not target.exists()
            else:
                target.write_bytes(modified)
                assert target.read_bytes() == modified and stat.S_IMODE(target.stat().st_mode) == mode
            red = run(kind, name + '-red', pattern)
            assert red['exit'] != 0 and red['failures'] > 0, ('Behavioral fault survived', name, red)
            record['red'] = red
        finally:
            target.write_bytes(original)
            target.chmod(mode)
            assert target.read_bytes() == original and stat.S_IMODE(target.stat().st_mode) == mode, 'Restore not exact'
        green = run(kind, name + '-restored', pattern)
        assert green['exit'] == green['failures'] == 0, ('Restored GREEN failed', name, green)
        record['restored_sha256'], record['green'] = digest(target.read_bytes()), green
        results.append(record)
        (output / 'results.partial.json').write_text(json.dumps(results, indent=2) + '\n')
    for kind in paths:
        green = run(kind, 'final-' + kind)
        assert green['exit'] == green['failures'] == 0
    (output / 'results.json').write_text(json.dumps({'php': runtime, 'own_sources': own, 'faults': results}, indent=2) + '\n')
    print(json.dumps({'php': runtime, 'faults': len(results), 'assertion_failures': sum(row['red']['failures'] for row in results), 'exact_restored': True}))


if __name__ == '__main__':
    main()
