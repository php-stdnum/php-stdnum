#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Apply/read back/exact-restore bounded LEI faults in a disposable physical copy.

--package must be a complete dependency-installed copy without .git. --output
receives every actual JUnit/log/hash receipt. No production working tree is
changed. Tests run in parallel28; no syntax/bootstrap failure qualifies as RED.
"""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import xml.etree.ElementTree as ET

NATIVE = 'src/Global/Lei.php'
FAKER = 'src/Global/Internal/LeiFaker.php'
MOD = 'src/Algorithm/Iso7064Mod97_10.php'
QUALITY = 'resources/registry/faker-quality.generated.json'
MANIFEST = 'resources/registry/manifest.generated.php'
PROBE = r'''<?php
declare(strict_types=1);
use Stdnum\Global\Lei;
use Stdnum\Registry\Registry;
it('observes every independent LEI native body and residue through a guarded behavioral call', function (): void {
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_merge($data['synthetic_positives'], $data['residues'], $data['legacy_equivalents']);
    expect($rows)->toHaveCount(142);
    foreach ($rows as $row) {
        $error = null;
        try { $number = Lei::parse($row['value']); } catch (Throwable $caught) { $error = $caught; }
        expect($error)->toBeNull();
        expect($number->compact())->toBe($row['value']);
    }
});
it('observes all independent LEI Faker outputs through a guarded behavioral call', function (): void {
    $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['rows'])->toHaveCount(2008);
    foreach ($data['rows'] as [$seed, $expected]) {
        $error = null;
        try { $number = Lei::fake(seed: $seed); } catch (Throwable $caught) { $error = $caught; }
        expect($error)->toBeNull();
        expect($number->compact())->toBe($expected);
    }
});
it('observes ignored LEI clocks through a guarded behavioral call', function (): void {
    $clock = new class ('2026-11-09') extends DateTimeImmutable {
        public function getTimestamp(): int { throw new LogicException('No clock inspection allowed.'); }
    };
    $error = null;
    try { $number = Lei::fake(seed: 42, now: $clock); } catch (Throwable $caught) { $error = $caught; }
    expect($error)->toBeNull();
    $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($number->compact())->toBe($data['rows'][42][1]);
});
it('observes actual full global LEI registration through a guarded behavioral call', function (): void {
    $entries = Registry::all();
    $rows = array_values(array_filter($entries, static fn (array $entry): bool => $entry['id'] === 'global.lei'));
    expect($rows)->toHaveCount(1);
    expect($rows[0]['class'])->toBe(Lei::class)->and($rows[0]['iso'])->toBeNull();
});
it('observes actual LEI TypeError trace concealment independently of attribute reflection', function (): void {
    $old = ini_set('zend.exception_ignore_args', '0');
    try {
        foreach (['parse', 'fake'] as $method) {
            $error = null;
            try { Lei::$method(['private-lei-trace-29471608']); } catch (TypeError $caught) { $error = $caught; }
            expect($error)->toBeInstanceOf(TypeError::class);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Lei::class && ($frame['function'] ?? '') === $method));
            expect($frames)->toHaveCount(1);
            expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $old);
    }
});
'''


def digest(raw):
    return hashlib.sha256(raw).hexdigest()


def replacement(before, after):
    def change(raw):
        old, new = before.encode(), after.encode()
        if raw.count(old) != 1:
            raise ValueError('Fault replacement must be unique: ' + before)
        return raw.replace(old, new, 1)
    return change


def quality(key, value):
    def change(raw):
        data = json.loads(raw)
        rows = [row for row in data['rows'] if row['id'] == 'global.lei']
        assert len(rows) == 1
        if key == 'quality_levels':
            rows[0][key] = value
        else:
            rows[0]['assignment'][key] = value
        return (json.dumps(data, indent=2) + '\n').encode()
    return change


def faults():
    return [
        ('broken-global-registration', MANIFEST, replacement("'id' => 'global.lei'", "'id' => 'global.lei_lost'"), 'probe', 'registration'),
        ('wrong-twenty-character-width', NATIVE, replacement('strlen($normalized) !== 20', 'strlen($normalized) !== 19'), 'probe', 'native body'),
        ('unqualified-reserved00-rejection', NATIVE, replacement('$normalized = strtoupper($normalized);', "$normalized = strtoupper($normalized);\n            if (substr($normalized, 4, 2) !== '00') { throw InvalidLeiException::invalidFormat($normalized); }"), 'probe', 'native body'),
        ('unqualified-legacy-control-ban', NATIVE, replacement('$normalized = strtoupper($normalized);', "$normalized = strtoupper($normalized);\n            if (in_array(substr($normalized, -2), ['00', '01', '99'], true)) { throw InvalidLeiException::invalidFormat($normalized); }"), 'probe', 'native body'),
        ('wrong-alphanumeric-A-mapping', MOD, replacement('$mod = ($mod * 100 + ($ord - 55)) % 97;', '$mod = ($mod * 100 + ($ord - 54)) % 97;'), 'probe', 'native body'),
        ('IBAN-style-rearrangement', NATIVE, replacement('Iso7064Mod97_10::isValid($normalized)', 'Iso7064Mod97_10::isValid(substr($normalized, 4).substr($normalized, 0, 4))'), 'probe', 'native body'),
        ('reversed-MOD97-verdict', NATIVE, replacement('! Iso7064Mod97_10::isValid($normalized)', 'Iso7064Mod97_10::isValid($normalized)'), 'probe', 'native body'),
        ('lost-leading-zeroes', NATIVE, replacement('$this->value = $normalized;', "$this->value = ltrim($normalized, '0');"), 'probe', 'native body'),
        ('wrong-forward-control-subtraction', MOD, replacement("return sprintf('%02d', 98 - $checksum);", "return sprintf('%02d', 97 - $checksum);"), 'probe', 'Faker outputs'),
        ('collapsed-forward-02-98-boundaries', MOD, replacement("return sprintf('%02d', 98 - $checksum);", "return sprintf('%02d', (98 - $checksum) % 97);"), 'probe', 'Faker outputs'),
        ('wrong-fixed-prefix', FAKER, replacement("$body = '506700';", "$body = '506701';"), 'probe', 'Faker outputs'),
        ('wrong-body-alphabet-order', FAKER, replacement("$alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';", "$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';"), 'probe', 'Faker outputs'),
        ('changed-seed-normalization', FAKER, replacement('$random = Fake::rng($seed);', '$random = Fake::rng(($seed ?? 0) ^ 1);'), 'probe', 'Faker outputs'),
        ('extra-global-MT-effect', FAKER, replacement('$random = Fake::rng($seed);', 'mt_rand();\n        $random = Fake::rng($seed);'), 'faker', 'global MT'),
        ('inspected-ignored-clock', NATIVE, replacement('return new static(LeiFaker::build($seed));', '$now?->getTimestamp();\n        return new static(LeiFaker::build($seed));'), 'probe', 'ignored LEI clocks'),
        ('false-active-entity-inference', NATIVE, replacement('    public function value(): string', '    public function isActive(): bool { return true; }\n\n    public function value(): string'), 'native', 'published GLEIF identity'),
        ('unsafe-native-TypeError-argument', NATIVE, replacement('public static function parse(#[\\SensitiveParameter] string $value)', 'public static function parse(string $value)'), 'probe', 'actual LEI TypeError trace'),
        ('unsafe-Faker-TypeError-argument', NATIVE, replacement('#[\\SensitiveParameter] ?int $seed = null,', '?int $seed = null,'), 'probe', 'actual LEI TypeError trace'),
        ('unmasked-native-and-HTTP-presentation', NATIVE, replacement('LeiFormat::Masked => Mask::window($this->value, 1, 18),', 'LeiFormat::Masked => $this->value,'), 'native', 'published GLEIF identity'),
        ('wrong-Faker-quality-label', QUALITY, quality('quality_levels', ['LEXICAL_ONLY']), 'faker', 'labels LEI construction'),
        ('false-Faker-issued-guarantee', QUALITY, quality('issued', True), 'faker', 'labels LEI construction'),
        ('false-Faker-current-status-guarantee', QUALITY, quality('current_status', True), 'faker', 'labels LEI construction'),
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
    proof = subprocess.run([args.php, '-r', 'require "vendor/autoload.php"; echo json_encode([PHP_VERSION, realpath((new ReflectionClass(Stdnum\\Global\\Lei::class))->getFileName())]);'], cwd=package, text=True, capture_output=True)
    assert proof.returncode == 0
    runtime, own = json.loads(proof.stdout)
    assert own == str(package / NATIVE), 'Fault probe escaped its physical own source'
    (output / 'own-source.json').write_text(json.dumps({'php': runtime, 'source': own}, indent=2) + '\n')
    probe = package / 'tests/Global/Lei/PhysicalFaultProbeTest.php'
    assert not probe.exists()
    probe.write_text(PROBE)
    paths = {'probe': str(probe.relative_to(package)), 'native': 'tests/Global/Lei/NativeTest.php', 'faker': 'tests/Global/Lei/FakerTest.php'}

    def run(kind, label, pattern=None):
        xml, log = output / (label + '.xml'), output / (label + '.log')
        command = [args.php, 'vendor/bin/pest', paths[kind], '--parallel', '--processes=28', '--compact', '--log-junit=' + str(xml)]
        if pattern:
            command += ['--filter=' + pattern]
        with log.open('wb') as stream:
            result = subprocess.run(command, cwd=package, stdout=stream, stderr=subprocess.STDOUT, timeout=120)
        assert xml.is_file(), ('Missing actual JUnit result', label, result.returncode)
        root = ET.parse(xml).getroot()
        cases = root.findall('.//testcase')
        counts = {'exit': result.returncode, 'tests': len(cases), 'assertions': sum(int(case.get('assertions', 0)) for case in cases), 'failures': len(root.findall('.//failure')), 'errors': len(root.findall('.//error')), 'skipped': len(root.findall('.//skipped'))}
        assert counts['tests'] > 0 and counts['assertions'] > 0
        assert counts['errors'] == counts['skipped'] == 0, ('Bootstrap/error/skip cannot qualify', label, counts)
        return counts

    results = []
    for kind in paths:
        green = run(kind, 'baseline-' + kind)
        assert green['exit'] == green['failures'] == 0, ('Baseline not GREEN', kind, green)
    for name, filename, change, kind, pattern in faults():
        target = package / filename
        original = target.read_bytes()
        modified = change(original)
        assert original != modified
        record = {'name': name, 'path': filename, 'before_sha256': digest(original), 'applied_sha256': digest(modified)}
        try:
            target.write_bytes(modified)
            assert target.read_bytes() == modified, 'Fault not physically applied/read back'
            red = run(kind, name + '-red', pattern)
            assert red['exit'] != 0 and red['failures'] > 0, ('Fault survived', name, red)
            record['red'] = red
        finally:
            target.write_bytes(original)
            assert target.read_bytes() == original, 'Restoration not exact'
        green = run(kind, name + '-restored', pattern)
        assert green['exit'] == green['failures'] == 0, ('Restored GREEN failed', name, green)
        record['restored_sha256'] = digest(target.read_bytes())
        record['green'] = green
        results.append(record)
        (output / 'results.partial.json').write_text(json.dumps(results, indent=2) + '\n')
    for kind in paths:
        green = run(kind, 'final-' + kind)
        assert green['exit'] == green['failures'] == 0
    (output / 'results.json').write_text(json.dumps({'php': runtime, 'own_source': own, 'faults': results}, indent=2) + '\n')
    print(json.dumps({'php': runtime, 'faults': len(results), 'behavioral_failures': sum(row['red']['failures'] for row in results), 'exact_restored': True}))


if __name__ == '__main__':
    main()
