#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove new GS1 key behavior and fixture instrumentation discriminate defects.

Requires an independent dependency-installed physical package without.git.
Every fault is actually applied/read back, produces a positive JUnit assertion
failure without errors/skips, restores exact bytes/modes and reruns GREEN.
No source in the Git worktree is mutated and no network is used.
"""
import argparse
import hashlib
import json
from pathlib import Path
import stat
import subprocess
import xml.etree.ElementTree as ET

CHECK = 'src/Global/Internal/Gs1KeyChecksum.php'
FAKER = 'src/Global/Internal/Gs1KeyFaker.php'
GLN = 'src/Global/Gln.php'
SSCC = 'src/Global/Sscc.php'
PROBE = r'''<?php

declare(strict_types=1);

use Stdnum\Global\Gln;
use Stdnum\Global\GlnFormat;
use Stdnum\Global\Sscc;
use Stdnum\Global\SsccFormat;
use Stdnum\Global\Internal\Gs1KeyChecksum;
use Stdnum\Integration\IdentifierPresenter;

it('observes GS1 key positives through guarded actual parsers', function (): void {
    $data=json_decode(file_get_contents(__DIR__.'/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);
    expect($data['cases'])->toHaveCount(2);
    foreach($data['cases'] as $case){
        $class=$case['width']===13?Gln::class:Sscc::class;
        $values=array_merge([$case['all_zero'],$case['leading_zero'],$case['all_nine_body']],array_column($case['controls'],'value'),array_column($case['positional'],'value'),$case['prefix_samples'],$case['extension_values']);
        foreach($values as $raw){
            $error=null;
            try{$number=$class::parse($raw);}catch(Throwable $caught){$error=$caught;}
            expect($error)->toBeNull();expect($number->compact())->toBe($raw);
        }
    }
});

it('observes GS1 key generation through guarded actual constructors', function (): void {
    $data=json_decode(file_get_contents(__DIR__.'/faker.generated.json'),true,flags:JSON_THROW_ON_ERROR);
    expect($data['cases'])->toHaveCount(2);
    foreach($data['cases'] as $case){
        $class=$case['width']===13?Gln::class:Sscc::class;
        expect($case['rows'])->toHaveCount(2008);
        foreach($case['rows'] as [$seed,$expected]){
            $error=null;
            try{$number=$class::fake(seed:$seed);}catch(Throwable $caught){$error=$caught;}
            expect($error)->toBeNull();expect($number->compact())->toBe($expected);
        }
    }
});

it('observes GS1 key ignored supplied clocks', function (): void {
    $clock=new class('2026-11-10')extends DateTimeImmutable{public function getTimestamp():int{throw new LogicException('Clock inspection detected.');}};
    foreach([Gln::class,Sscc::class]as$class){
        $expected=$class::fake(seed:42)->compact();$error=null;
        try{$number=$class::fake(seed:42,now:$clock);}catch(Throwable$caught){$error=$caught;}
        expect($error)->toBeNull();expect($number->compact())->toBe($expected);
    }
});

it('observes GS1 key actual private TypeError arguments', function (): void {
    $old=ini_set('zend.exception_ignore_args','0');
    try{
        foreach([Gln::class,Sscc::class,Gs1KeyChecksum::class]as$class){
            foreach($class===Gs1KeyChecksum::class?['checkDigit','isValid']:['parse','fake']as$method){
                $error=null;
                try{$class::$method(['private-gs1-marker-743902']);}catch(TypeError$caught){$error=$caught;}
                expect($error)->toBeInstanceOf(TypeError::class);
                $frames=array_values(array_filter($error->getTrace(),static fn(array$f):bool=>($f['class']??'')===$class&&($f['function']??'')===$method));
                expect($frames)->toHaveCount(1);foreach($frames[0]['args']as$arg){expect($arg)->toBeInstanceOf(SensitiveParameterValue::class);}
            }
        }
    }finally{ini_set('zend.exception_ignore_args',$old);}
});

it('observes GS1 key selected masks and canonical defaults', function (): void {
    $data=json_decode(file_get_contents(__DIR__.'/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);$presenter=new IdentifierPresenter;
    foreach($data['cases']as$case){
        $class=$case['width']===13?Gln::class:Sscc::class;$raw=$case['leading_zero'];$number=$class::parse($raw);
        $format=$case['width']===13?GlnFormat::class:SsccFormat::class;
        $masked=$raw[0].str_repeat('*',$case['width']-2).substr($raw,-1);
        expect($number->format($format::Masked))->toBe($masked);
        expect($presenter->present($number, 'masked'))->toBe($masked)->not->toBe($raw)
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


def faults():
    return [
        ('wrong-GLN-parity', CHECK, replacement('[1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3]', '[3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1]'), 'probe', 'key positives'),
        ('wrong-SSCC-parity', CHECK, replacement('[3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3]', '[1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1]'), 'probe', 'key positives'),
        ('unchecked-control-digit', CHECK, replacement('self::checkDigit(substr($value, 0, -1)) === (int) substr($value, -1)', 'true'), 'gln', 'all ten'),
        ('zero-control-becomes-ten', CHECK, replacement('return (10 - Weighted::sum($body, $weights) % 10) % 10;', 'return 10 - Weighted::sum($body, $weights) % 10;'), 'probe', 'key positives'),
        ('GLN-leading-zero-loss', GLN, replacement('$this->value = $normalized;', '$this->value = (string) (int) $normalized;'), 'probe', 'key positives'),
        ('SSCC-leading-zero-loss', SSCC, replacement('$this->value = $normalized;', "$this->value = ltrim($normalized, '0');"), 'probe', 'key positives'),
        ('invented-GLN-prefix-ban', GLN, replacement('$this->value = $normalized;', "if (str_starts_with($normalized, '0') || str_starts_with($normalized, '952')) { throw InvalidGlnException::invalidChecksum($normalized); }\n            $this->value = $normalized;"), 'probe', 'key positives'),
        ('SSCC-zero-extension-ban', SSCC, replacement('$this->value = $normalized;', "if ($normalized[0] === '0') { throw InvalidSsccException::invalidChecksum($normalized); }\n            $this->value = $normalized;"), 'probe', 'key positives'),
        ('SSCC-nine-extension-ban', SSCC, replacement('$this->value = $normalized;', "if ($normalized[0] === '9') { throw InvalidSsccException::invalidChecksum($normalized); }\n            $this->value = $normalized;"), 'probe', 'key positives'),
        ('invented-GLN-prefix-getter', GLN, replacement('public function value(): string', "public function companyPrefix(): string { return substr($this->value, 0, 7); }\n\n    public function value(): string"), 'gln', 'native digits'),
        ('GLN-original-bound-lost', GLN, replacement('if (InputBound::exceeds($value)) {', 'if (false) {'), 'gln', 'malformed'),
        ('SSCC-original-bound-lost', SSCC, replacement('if (InputBound::exceeds($value)) {', 'if (false) {'), 'sscc', 'malformed'),
        ('SSCC-Unicode-digit-admission', SSCC, replacement("preg_match('/\\A[0-9]+\\z/D', $normalized)", "preg_match('/\\A\\p{N}+\\z/uD', $normalized)"), 'sscc', 'malformed'),
        ('GLN-internal-space-stripping', GLN, replacement('$normalized = trim($value, " \\t\\n\\r\\v\\f");', '$normalized = str_replace(" ", "", trim($value, " \\t\\n\\r\\v\\f"));'), 'gln', 'malformed'),
        ('wrong-Faker-digit-domain', FAKER, replacement('nextInt(0, 9)', 'nextInt(1, 9)'), 'probe', 'key generation'),
        ('extra-local-Faker-draw', FAKER, replacement("$body = '';", "$rng->nextFloat();\n        $body = '';"), 'probe', 'key generation'),
        ('wrong-GLN-seed', GLN, replacement('Fake::rng($seed)', 'Fake::rng($seed === null ? null : ($seed ^ 1))'), 'probe', 'key generation'),
        ('extra-SSCC-global-draw', SSCC, replacement('return new static(Gs1KeyFaker::build(18, Fake::rng($seed)));', 'mt_rand();\n        return new static(Gs1KeyFaker::build(18, Fake::rng($seed)));'), 'faker', 'preserves global MT'),
        ('unexpected-SSCC-clock-inspection', SSCC, replacement('return new static(Gs1KeyFaker::build(18, Fake::rng($seed)));', '$now?->getTimestamp();\n        return new static(Gs1KeyFaker::build(18, Fake::rng($seed)));'), 'probe', 'ignored supplied clocks'),
        ('GLN-native-TypeError-leak', GLN, replacement('public static function parse(#[\\SensitiveParameter] string $value)', 'public static function parse(string $value)'), 'probe', 'actual private TypeError'),
        ('SSCC-Faker-TypeError-leak', SSCC, replacement('#[\\SensitiveParameter] ?int $seed = null,', '?int $seed = null,'), 'probe', 'actual private TypeError'),
        ('checksum-TypeError-leak', CHECK, replacement('public static function checkDigit(#[\\SensitiveParameter] string $body)', 'public static function checkDigit(string $body)'), 'probe', 'actual private TypeError'),
        ('GLN-mask-raw-leak', GLN, replacement('GlnFormat::Masked => Mask::window($this->value, 1, 11),', 'GlnFormat::Masked => $this->value,'), 'probe', 'selected masks'),
        ('SSCC-mask-raw-leak', SSCC, replacement('SsccFormat::Masked => Mask::window($this->value, 1, 16),', 'SsccFormat::Masked => $this->value,'), 'probe', 'selected masks'),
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
    classes = ['Stdnum\\Global\\Gln', 'Stdnum\\Global\\Sscc']
    classes += ['Stdnum\\Global\\Internal\\Gs1KeyChecksum', 'Stdnum\\Global\\Internal\\Gs1KeyFaker',
                'Stdnum\\Support\\Fake', 'Stdnum\\Support\\Random', 'Stdnum\\Registry\\Registry',
                'Stdnum\\Integration\\IdentifierPresenter']
    code = 'require "vendor/autoload.php"; $r=[]; foreach (json_decode($argv[1],true) as $c) {$r[$c]=realpath((new ReflectionClass($c))->getFileName());} echo json_encode([PHP_VERSION,$r]);'
    proof = subprocess.run([args.php, '-r', code, json.dumps(classes)], cwd=package, text=True, capture_output=True)
    assert proof.returncode == 0, proof.stderr
    runtime, own = json.loads(proof.stdout)
    assert len(own) == len(classes) and all(path.startswith(str(package / 'src') + '/') for path in own.values()), 'Loaded source escaped own physical tree'
    (output / 'own-source.json').write_text(json.dumps({'php': runtime, 'sources': own}, indent=2) + '\n')
    probe = package / 'tests/Global/Gs1Keys/PhysicalFaultProbeTest.php'
    assert not probe.exists() or probe.read_text() == PROBE, 'Refusing to overwrite an unrelated probe'
    probe.write_text(PROBE)
    paths = {'probe': str(probe.relative_to(package)), 'gln': 'tests/Global/GlnTest.php', 'sscc': 'tests/Global/SsccTest.php', 'checksum': 'tests/Global/Gs1Keys/ChecksumTest.php', 'faker': 'tests/Global/Gs1Keys/FakerTest.php'}
    baseline_identities = {}

    def run(kind, label, pattern=None):
        xml, log = output / (label + '.xml'), output / (label + '.log')
        command = [args.php, 'vendor/bin/pest', paths[kind], '--parallel', '--processes=28', '--compact', '--log-junit=' + str(xml)]
        if pattern:
            command += ['--filter=' + pattern]
        (output / (label + '.argv.json')).write_text(json.dumps(command, indent=2) + "\n")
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
                actual = target.read_bytes()
                assert actual == modified and stat.S_IMODE(target.stat().st_mode) == mode
                applied = output / (name + '-applied.php')
                applied.write_bytes(actual)
                assert applied.read_bytes() == actual
                record['applied_body_file'] = str(applied)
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
