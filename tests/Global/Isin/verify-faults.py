#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Apply, read back and exactly restore bounded ISIN faults in a physical copy.

--package must name a dependency-installed disposable copy without .git.
The actual source paths, positive assertion populations and child exits are read.
Syntax/bootstrap errors, missing tests and skipped populations never qualify.
No production working tree or remote service is changed.
"""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import xml.etree.ElementTree as ET

NATIVE = 'src/Global/Isin.php'
CHECK = 'src/Global/Internal/IsinChecksum.php'
PREFIX = 'src/Global/Internal/IsinPrefixes.php'
FAKER = 'src/Global/Internal/IsinFaker.php'
QUALITY = 'resources/registry/faker-quality.generated.json'
QUALITY_SOURCE = 'resources/registry/faker-quality.json'
MANIFEST = 'resources/registry/manifest.generated.php'
PRESENTER = 'src/Integration/IdentifierPresenter.php'
PROBE = r'''<?php
declare(strict_types=1);
use Stdnum\Global\Isin;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Registry\Registry;
it('observes all independently frozen ISIN positives through guarded real native calls', function (): void {
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_merge($data['synthetic_positives'], $data['controls'], $data['approved_prefixes']);
    expect($rows)->toHaveCount(315);
    foreach ($rows as $row) {
        $error = null;
        try { $number = Isin::parse($row['value']); } catch (Throwable $caught) { $error = $caught; }
        expect($error)->toBeNull();
        expect($number->compact())->toBe($row['value']);
    }
});
it('observes every independently frozen ISIN Faker output through guarded real calls', function (): void {
    $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['rows'])->toHaveCount(2008)->and($data['endpoints'])->toHaveCount(2);
    foreach (array_merge($data['rows'], $data['endpoints']) as [$seed, $expected]) {
        $error = null;
        try { $number = Isin::fake(seed: $seed); } catch (Throwable $caught) { $error = $caught; }
        expect($error)->toBeNull();
        expect($number->compact())->toBe($expected);
    }
});
it('observes ignored ISIN clocks through guarded real calls', function (): void {
    $clock = new class ('2026-11-09') extends DateTimeImmutable {
        public function getTimestamp(): int { throw new LogicException('Clock dependence is not permitted.'); }
    };
    $error = null;
    try { $number = Isin::fake(seed: 42, now: $clock); } catch (Throwable $caught) { $error = $caught; }
    expect($error)->toBeNull();
    expect($number->compact())->toBe('DE0006011034');
});
it('observes actual global ISIN registration without projecting its Registry context', function (): void {
    $rows = array_values(array_filter(Registry::all(), static fn (array $entry): bool => $entry['id'] === 'global.isin'));
    expect($rows)->toHaveCount(1);
    expect($rows[0]['class'])->toBe(Isin::class)->and($rows[0]['iso'])->toBeNull()
        ->and($rows[0]['scheme'])->toBe('global')->and($rows[0]['kind'])->toBe('security');
});
it('observes actual ISIN TypeError arguments independently of attribute reflection', function (): void {
    $old = ini_set('zend.exception_ignore_args', '0');
    try {
        foreach (['parse', 'fake'] as $method) {
            $error = null;
            try {
                $method === 'parse' ? Isin::parse(['private-isin-trace-842196']) : Isin::fake(seed: ['private-isin-trace-842196']);
            } catch (TypeError $caught) { $error = $caught; }
            expect($error)->toBeInstanceOf(TypeError::class);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Isin::class && ($frame['function'] ?? '') === $method));
            expect($frames)->toHaveCount(1);
            foreach ($frames[0]['args'] as $arg) { expect($arg)->toBeInstanceOf(SensitiveParameterValue::class); }
        }
    } finally { ini_set('zend.exception_ignore_args', $old); }
});
it('observes actual ISIN selected masks and canonical defaults', function (): void {
    $number = Isin::parse('DE0001234565');
    $presenter = new IdentifierPresenter;
    $error = null;
    try { $masked = $presenter->present($number, 'masked'); } catch (Throwable $caught) { $error = $caught; }
    expect($error)->toBeNull();
    expect($masked)->toBe('D**********5')->not->toBe($number->compact())
        ->and($presenter->present($number))->toBe('DE0001234565');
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
        rows = [row for row in data['rows'] if row['id'] == 'global.isin']
        assert len(rows) == 1
        if key == 'quality_levels':
            rows[0][key] = value
        elif key == 'first_formation_grade':
            assert rows[0]['formation_rules']
            rows[0]['formation_rules'][0]['evidence_grade'] = value
        else:
            rows[0]['assignment'][key] = value
        return (json.dumps(data, indent=2) + '\n').encode()
    return change


def faults():
    cusip = """if (substr($normalized, 0, 2) === 'US') {
                $part = substr($normalized, 2, 9); $sum = 0;
                for ($i = 0; $i < 8; $i++) {
                    $digit = ctype_digit($part[$i]) ? (int) $part[$i] : ord($part[$i]) - 55;
                    $product = $digit * ($i % 2 === 1 ? 2 : 1);
                    $sum += intdiv($product, 10) + $product % 10;
                }
                if ((10 - $sum % 10) % 10 !== (int) $part[8]) { throw InvalidIsinException::invalidChecksum($normalized); }
            }
            $this->value = $normalized;"""
    sedol = """if (substr($normalized, 0, 2) === 'GB') {
                $part = substr($normalized, 4, 7); $sum = 0;
                foreach ([1, 3, 1, 7, 3, 9] as $i => $weight) {
                    $digit = ctype_digit($part[$i]) ? (int) $part[$i] : ord($part[$i]) - 55;
                    $sum += $digit * $weight;
                }
                if ((10 - $sum % 10) % 10 !== (int) $part[6]) { throw InvalidIsinException::invalidChecksum($normalized); }
            }
            $this->value = $normalized;"""
    return [
        ('missing-global-ISIN-registration', MANIFEST, replacement("'id' => 'global.isin'", "'id' => 'global.isin_lost'"), 'probe', 'registration'),
        ('incorrect-national-prefix-eligibility', PREFIX, replacement('($iso !== null && $iso !== Iso::EU)', "($iso !== null && $iso !== Iso::EU && $prefix !== 'US')"), 'probe', 'ISIN positives'),
        ('missing-special-ANNA-XS-prefix', PREFIX, replacement("'XK', 'XS', 'XT'", "'XK', 'XT'"), 'probe', 'ISIN positives'),
        ('blanket-arbitrary-X-prefix', PREFIX, replacement('return ($iso !== null', "return str_starts_with($prefix, 'X') || ($iso !== null"), 'native', 'finite unqualified prefix'),
        ('incorrect-twelve-character-width', NATIVE, replacement('strlen($normalized) !== 12', 'strlen($normalized) !== 11'), 'probe', 'ISIN positives'),
        ('incorrect-NSIN-alphanumeric-class', NATIVE, replacement('[A-Z]{2}[A-Z0-9]{9}[0-9]', '[A-Z]{2}[0-9]{9}[0-9]'), 'probe', 'ISIN positives'),
        ('incorrect-letter-decimal-expansion', CHECK, replacement('(ord($character) - 55)', '(ord($character) - 54)'), 'probe', 'ISIN positives'),
        ('reversed-letter-decimal-digit-order', CHECK, replacement('(string) (ord($character) - 55)', 'strrev((string) (ord($character) - 55))'), 'probe', 'ISIN positives'),
        ('reversed-expanded-Luhn-parity', CHECK, replacement('Luhn::isValid(self::expand($value))', "Luhn::isValid(self::expand($value).'0')"), 'probe', 'ISIN positives'),
        ('unchecked-last-decimal-control', CHECK, replacement('Luhn::isValid(self::expand($value))', 'true'), 'native', 'all ten controls'),
        ('wrong-generated-last-control', CHECK, replacement('return Luhn::checkDigit(self::expand($body));', 'return (Luhn::checkDigit(self::expand($body)) + 1) % 10;'), 'probe', 'ISIN Faker output'),
        ('invented-universal-CUSIP-control', NATIVE, replacement('$this->value = $normalized;', cusip), 'probe', 'ISIN positives'),
        ('invented-universal-SEDOL-control', NATIVE, replacement('$this->value = $normalized;', sedol), 'probe', 'ISIN positives'),
        ('lost-national-leading-zeros', NATIVE, replacement('$this->value = $normalized;', "$this->value = substr($normalized, 0, 2).ltrim(substr($normalized, 2), '0');"), 'probe', 'ISIN positives'),
        ('incorrect-Faker-numeric-domain', FAKER, replacement('nextInt(0, 999999)', 'nextInt(1, 999999)'), 'probe', 'ISIN Faker output'),
        ('incorrect-Faker-national-padding', FAKER, replacement("$body = 'DE000'", "$body = 'DE001'"), 'probe', 'ISIN Faker output'),
        ('extra-global-MT-draw', FAKER, replacement('$random = Fake::rng($seed);', 'mt_rand();\n        $random = Fake::rng($seed);'), 'faker', 'preserves global MT'),
        ('unapproved-Faker-clock-dependence', NATIVE, replacement('return new static(IsinFaker::build($country, $seed));', '$now?->getTimestamp();\n        return new static(IsinFaker::build($country, $seed));'), 'probe', 'ignored ISIN clocks'),
        ('native-TypeError-input-leak', NATIVE, replacement('public static function parse(#[\\SensitiveParameter] string $value)', 'public static function parse(string $value)'), 'probe', 'actual ISIN TypeError'),
        ('Faker-TypeError-seed-leak', NATIVE, replacement('#[\\SensitiveParameter] ?int $seed = null,', '?int $seed = null,'), 'probe', 'actual ISIN TypeError'),
        ('raw-native-mask-disclosure', NATIVE, replacement('IsinFormat::Masked => Mask::window($this->value, 1, 10),', 'IsinFormat::Masked => $this->value,'), 'probe', 'selected masks'),
        ('masked-default-presentation', PRESENTER, replacement("public function present(\n        #[\\SensitiveParameter] mixed $identifier,\n        #[\\SensitiveParameter] string|UnitEnum $representation = 'canonical',", "public function present(\n        #[\\SensitiveParameter] mixed $identifier,\n        #[\\SensitiveParameter] string|UnitEnum $representation = 'masked',"), 'probe', 'selected masks'),
        ('wrong-Faker-quality-level', QUALITY, quality('quality_levels', ['LEXICAL_ONLY']), 'faker', 'construction dimensions'),
        ('wrong-Faker-source-grade', QUALITY_SOURCE, quality('first_formation_grade', 'UNSOURCED'), 'policy', 'source scope'),
        ('false-issued-Faker-guarantee', QUALITY, quality('issued', True), 'faker', 'construction dimensions'),
        ('false-current-status-Faker-guarantee', QUALITY, quality('current_status', True), 'faker', 'construction dimensions'),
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
    classes = ['Stdnum\\Global\\Isin', 'Stdnum\\Global\\Internal\\IsinChecksum', 'Stdnum\\Global\\Internal\\IsinPrefixes',
               'Stdnum\\Global\\Internal\\IsinFaker', 'Stdnum\\Algorithm\\Luhn', 'Stdnum\\Support\\Fake',
               'Stdnum\\Support\\Random', 'Stdnum\\Registry\\Registry', 'Stdnum\\Integration\\IdentifierPresenter']
    code = 'require "vendor/autoload.php"; $r=[]; foreach (json_decode($argv[1],true) as $c) {$r[$c]=realpath((new ReflectionClass($c))->getFileName());} echo json_encode([PHP_VERSION,$r]);'
    proof = subprocess.run([args.php, '-r', code, json.dumps(classes)], cwd=package, text=True, capture_output=True)
    assert proof.returncode == 0, proof.stderr
    runtime, own = json.loads(proof.stdout)
    assert len(own) == len(classes) and all(path.startswith(str(package / 'src') + '/') for path in own.values()), 'Physical source escaped its own copy'
    (output / 'own-source.json').write_text(json.dumps({'php': runtime, 'source': own}, indent=2) + '\n')
    probe = package / 'tests/Global/Isin/PhysicalFaultProbeTest.php'
    assert not probe.exists()
    probe.write_text(PROBE)
    paths = {'probe': str(probe.relative_to(package)), 'native': 'tests/Global/Isin/NativeTest.php', 'faker': 'tests/Global/Isin/FakerTest.php', 'policy': 'tests/Global/Isin/PolicyTest.php'}

    def run(kind, label, pattern=None):
        xml, log = output / (label + '.xml'), output / (label + '.log')
        if kind == 'drift':
            command = [args.php, 'bin/generate-faker-quality', '--check']
        else:
            command = [args.php, 'vendor/bin/pest', paths[kind], '--parallel', '--processes=28', '--compact', '--log-junit=' + str(xml)]
            if pattern:
                command += ['--filter=' + pattern]
        with log.open('wb') as stream:
            result = subprocess.run(command, cwd=package, stdout=stream, stderr=subprocess.STDOUT, timeout=120)
        if kind == 'drift':
            text = log.read_text()
            assert not any(token in text for token in ['Parse error', 'Fatal error', 'Uncaught']), ('Bootstrap cannot qualify', label)
            return {'exit': result.returncode, 'strict_drift_rejection': result.returncode != 0 and 'drift' in text.lower()}
        assert xml.is_file(), ('Missing actual JUnit result', label, result.returncode)
        root = ET.parse(xml).getroot()
        cases = list(root.iter('testcase'))
        counts = {'exit': result.returncode, 'tests': len(cases), 'assertions': sum(int(case.get('assertions', 0)) for case in cases),
                  'failures': len(root.findall('.//failure')), 'errors': len(root.findall('.//error')), 'skipped': len(root.findall('.//skipped'))}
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
            assert red['exit'] != 0 and (red.get('failures', 0) > 0 or red.get('strict_drift_rejection')), ('Fault survived', name, red)
            record['red'] = red
        finally:
            target.write_bytes(original)
            assert target.read_bytes() == original, 'Restoration was not exact'
        green = run(kind, name + '-restored', pattern)
        assert green['exit'] == green.get('failures', 0) == 0, ('Restored GREEN failed', name, green)
        record['restored_sha256'] = digest(target.read_bytes())
        record['green'] = green
        results.append(record)
        (output / 'results.partial.json').write_text(json.dumps(results, indent=2) + '\n')
    for kind in paths:
        green = run(kind, 'final-' + kind)
        assert green['exit'] == green['failures'] == 0
    (output / 'results.json').write_text(json.dumps({'php': runtime, 'own_sources': own, 'faults': results}, indent=2) + '\n')
    print(json.dumps({'php': runtime, 'faults': len(results), 'behavioral_failures': sum(row['red'].get('failures', 0) for row in results),
                      'strict_artifact_rejections': sum(bool(row['red'].get('strict_drift_rejection')) for row in results), 'exact_restored': True}))


if __name__ == '__main__':
    main()
