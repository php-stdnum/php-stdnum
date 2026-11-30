#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove EORI behavior and fixture instrumentation discriminate defects.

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

EORI = 'src/EU/Eori.php'
EXCEPTION = 'src/EU/InvalidEoriException.php'
PROBE = r'''<?php

declare(strict_types=1);

use Stdnum\EU\Eori;
use Stdnum\EU\EoriFormat;
use Stdnum\Integration\IdentifierPresenter;

it('observes EORI positives through guarded actual parsers', function (): void {
    $data=json_decode(file_get_contents(__DIR__.'/source-vectors.json'),true,flags:JSON_THROW_ON_ERROR);
    foreach(array_merge($data['official'],$data['constructed']) as $row){
        $error=null;$number=null;
        try{$number=Eori::parse($row['value']);}catch(Throwable $caught){$error=$caught;}
        expect($error)->toBeNull();expect($number->compact())->toBe($row['value']);
    }
});

it('observes EORI generation through guarded actual constructors', function (): void {
    $data=json_decode(file_get_contents(__DIR__.'/faker.generated.json'),true,flags:JSON_THROW_ON_ERROR);
    expect($data['rows'])->toHaveCount(2009);
    foreach($data['rows'] as $row){
        foreach(['GB','XI'] as $prefix){
            $error=null;$number=null;
            try{$number=Eori::fake(prefix:$prefix,seed:$row['seed']);}catch(Throwable $caught){$error=$caught;}
            expect($error)->toBeNull();expect($number->compact())->toBe($prefix.$row['body']);
        }
    }
});

it('observes EORI ignored supplied clocks', function (): void {
    $clock=new class('2026-11-11')extends DateTimeImmutable{public function getTimestamp():int{throw new LogicException('Clock inspection detected.');}};
    $expected=Eori::fake(seed:42)->compact();$error=null;$number=null;
    try{$number=Eori::fake(seed:42,now:$clock);}catch(Throwable$caught){$error=$caught;}
    expect($error)->toBeNull();expect($number->compact())->toBe($expected);
});

it('observes EORI actual private TypeError arguments', function (): void {
    $old=ini_set('zend.exception_ignore_args','0');
    try{
        foreach(['parse','seed'] as $which){
            $error=null;
            try{$which==='parse'?Eori::parse(['private-eori-marker-743902']):Eori::fake(seed:['private-eori-marker-743902']);}catch(TypeError$caught){$error=$caught;}
            expect($error)->toBeInstanceOf(TypeError::class);
            $method=$which==='parse'?'parse':'fake';
            $frames=array_values(array_filter($error->getTrace(),static fn(array$f):bool=>($f['class']??'')===Eori::class&&($f['function']??'')===$method));
            expect($frames)->toHaveCount(1);foreach($frames[0]['args']as$arg){expect($arg)->toBeInstanceOf(SensitiveParameterValue::class);}
        }
    }finally{ini_set('zend.exception_ignore_args',$old);}
});

it('observes EORI selected masks and canonical defaults', function (): void {
    $data=json_decode(file_get_contents(__DIR__.'/source-vectors.json'),true,flags:JSON_THROW_ON_ERROR);$presenter=new IdentifierPresenter;
    foreach(array_merge($data['official'],$data['constructed']) as $row){
        $raw=$row['value'];$number=Eori::parse($raw);$masked=substr($raw,0,2).str_repeat('*',strlen($raw)-2);
        expect($number->format(EoriFormat::Masked))->toBe($masked);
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
        ('narrow-alphanumeric-envelope', EORI, replacement("preg_match('/\\A[A-Za-z]{2}[\\x21-\\x7E]*\\z/D', $normalized)", "preg_match('/\\A[A-Za-z]{2}[A-Za-z0-9]*\\z/D', $normalized)"), 'characters', None),
        ('national-body-case-fold', EORI, replacement('$this->value = $prefix.$body;', '$this->value = $prefix.strtoupper($body);'), 'native', 'normalizes EORI issuer'),
        ('national-leading-zero-loss', EORI, replacement('$this->value = $prefix.$body;', "$this->value = $prefix.ltrim($body, '0');"), 'probe', 'EORI positives'),
        ('original-input-bound-lost', EORI, replacement('if (InputBound::exceeds($value)) {', 'if (false) {'), 'native', 'wrappers'),
        ('unknown-issuer-admission', EORI, replacement("if ($prefix !== 'GB' && $prefix !== 'XI' && ($country === null || ! in_array($country, Region::EU->members(), true))) {", 'if (false) {'), 'native', 'nonissuer prefixes'),
        ('VAT-Greek-prefix-alias', EORI, replacement('$prefix = strtoupper(substr($normalized, 0, 2));', "$prefix = strtoupper(substr($normalized, 0, 2)); if ($prefix === 'EL') { $prefix = 'GR'; }"), 'native', 'nonissuer prefixes'),
        ('UK-alphanumeric-body-admission', EORI, replacement("if (preg_match('/\\A[0-9]+\\z/D', $body) !== 1) {", 'if (false) {'), 'native', 'GB12'),
        ('UK-thirteen-fourteen-rejection', EORI, replacement('if (strlen($body) < 12) {', 'if (strlen($body) < 12 || strlen($body) === 13 || strlen($body) === 14) {'), 'width', None),
        ('Romanian-person-body-ban', EORI, replacement('$this->value = $prefix.$body;', "if ($prefix === 'RO' && strlen($body) === 13) { throw InvalidEoriException::invalidComponent($normalized); }\n            $this->value = $prefix.$body;"), 'probe', 'EORI positives'),
        ('Romanian-TIR-body-ban', EORI, replacement('$this->value = $prefix.$body;', "if ($prefix === 'RO' && str_starts_with($body, 'T')) { throw InvalidEoriException::invalidComponent($normalized); }\n            $this->value = $prefix.$body;"), 'probe', 'EORI positives'),
        ('internal-space-stripping', EORI, replacement('$normalized = trim($value, " \\t\\n\\r\\v\\f");', '$normalized = str_replace(" ", "", trim($value, " \\t\\n\\r\\v\\f"));'), 'native', 'wrappers'),
        ('wrong-default-issuer', EORI, replacement("$prefix = strtoupper($prefix ?? 'GB');", "$prefix = strtoupper($prefix ?? 'XI');"), 'faker', 'independent twelve draw'),
        ('wrong-Faker-digit-domain', EORI, replacement('nextInt(0, 9)', 'nextInt(1, 9)'), 'probe', 'EORI generation'),
        ('extra-local-Faker-draw', EORI, replacement('$value = $prefix;', '$rng->nextFloat();\n        $value = $prefix;'), 'probe', 'EORI generation'),
        ('wrong-explicit-Faker-seed', EORI, replacement('Fake::rng($seed)', 'Fake::rng($seed === null ? null : ($seed ^ 1))'), 'probe', 'EORI generation'),
        ('extra-global-Faker-draw', EORI, replacement('$rng = Fake::rng($seed);', 'mt_rand();\n        $rng = Fake::rng($seed);'), 'faker', 'without touching explicit seed global MT'),
        ('unexpected-clock-inspection', EORI, replacement('$rng = Fake::rng($seed);', '$now?->getTimestamp();\n        $rng = Fake::rng($seed);'), 'probe', 'ignored supplied clocks'),
        ('native-TypeError-leak', EORI, replacement('public static function parse(#[\\SensitiveParameter] string $value)', 'public static function parse(string $value)'), 'probe', 'actual private TypeError'),
        ('Faker-TypeError-leak', EORI, replacement('#[\\SensitiveParameter] ?int $seed = null,', '?int $seed = null,'), 'probe', 'actual private TypeError'),
        ('all-asterisk-mask-identity', EORI, replacement("trim(substr($this->value, 2), '*') === ''", 'false'), 'mask', None),
        ('masked-national-body-leak', EORI, replacement("EoriFormat::Masked => trim(substr($this->value, 2), '*') === ''\n                ? Mask::window($this->value)\n                : Mask::window($this->value, 2),", 'EoriFormat::Masked => $this->value,'), 'probe', 'selected masks'),
        ('invented-checksum-evidence', EORI, replacement('return [];', 'return [Corroboration::Checksum];'), 'native', 'raw immutable value'),
        ('masked-core-JSON', EORI, replacement('public function jsonSerialize(): string\n    {\n        return $this->value;', "public function jsonSerialize(): string\n    {\n        return $this->format(EoriFormat::Masked);"), 'native', 'raw immutable value'),
        ('wrong-format-reason', EXCEPTION, replacement('GenericInvalidReason::InvalidFormat,', 'GenericInvalidReason::InvalidChecksum,'), 'native', 'wrappers'),
        ('raw-exception-message', EXCEPTION, replacement("'EORI requires a two-letter issuer and an ASCII graphic body without spaces; GB/XI bodies require digits.'", '$value'), 'native', 'wrappers'),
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
    classes = ['Stdnum\\EU\\Eori', 'Stdnum\\EU\\EoriFormat', 'Stdnum\\EU\\InvalidEoriException', 'Stdnum\\Kind', 'Stdnum\\Support\\Fake', 'Stdnum\\Support\\Random', 'Stdnum\\Registry\\Registry', 'Stdnum\\Integration\\IdentifierPresenter']
    code = 'require "vendor/autoload.php"; $r=[]; foreach (json_decode($argv[1],true) as $c) {$r[$c]=realpath((new ReflectionClass($c))->getFileName());} echo json_encode([PHP_VERSION,$r]);'
    proof = subprocess.run([args.php, '-r', code, json.dumps(classes)], cwd=package, text=True, capture_output=True)
    assert proof.returncode == 0, proof.stderr
    runtime, own = json.loads(proof.stdout)
    assert len(own) == len(classes) and all(path.startswith(str(package / 'src') + '/') for path in own.values()), 'Loaded source escaped own physical tree'
    (output / 'own-source.json').write_text(json.dumps({'php': runtime, 'sources': own}, indent=2) + '\n')
    probe = package / 'tests/EU/Eori/PhysicalFaultProbeTest.php'
    assert not probe.exists() or probe.read_text() == PROBE, 'Refusing to overwrite an unrelated probe'
    probe.write_text(PROBE)
    paths = {'probe': str(probe.relative_to(package)), 'native': 'tests/EU/EoriTest.php', 'width': 'tests/EU/EoriWidthGuidanceTest.php', 'characters': 'tests/EU/EoriCharacterEnvelopeTest.php', 'mask': 'tests/EU/EoriMaskTest.php', 'faker': 'tests/EU/Eori/FakerTest.php'}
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
