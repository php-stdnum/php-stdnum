#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Applied own-source ISRC faults with real assertion RED and exact restoration.

Requires an explicitly disposable complete package and compatible private Composer
metadata. Every selected test identity must match the full baseline, errors/skips
are forbidden, and the entire relevant population goes GREEN after every fault.
"""
import argparse
import hashlib
import json
import stat
import subprocess
import xml.etree.ElementTree as ET
from pathlib import Path

ISRC = 'src/Global/Isrc.php'
STRUCT = 'src/Global/Internal/IsrcStructure.php'
PREFIX = 'src/Global/Internal/IsrcPrefixes.php'
AGENCY = 'src/Global/Internal/IsrcAgencyCodes.php'
FAKER = 'src/Global/Internal/IsrcFaker.php'
PROBE = r'''<?php
declare(strict_types=1);
use Stdnum\Global\Isrc;
use Stdnum\Global\IsrcFormat;
use Stdnum\Global\Internal\IsrcFaker;
use Stdnum\Global\Internal\IsrcStructure;
use Stdnum\Global\Internal\IsrcPrefixes;
use Stdnum\Global\Internal\IsrcAgencyCodes;
it('physically guards positive ISRC structural and historical inputs',function():void{
 $data=json_decode(file_get_contents(__DIR__.'/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);
 $values=array_merge($data['constructed'],array_map(static fn(string $code):string=>$code.'A0Z2500000',$data['agency_codes']));
 expect($values)->toHaveCount(240);
 foreach($values as $raw){$error=null;$number=null;try{$number=Isrc::parse($raw);}catch(Throwable $e){$error=$e;}expect($error)->toBeNull()->and($number)->toBeInstanceOf(Isrc::class);expect($number->compact())->toBe($raw);}
});
it('physically guards independent ISRC generation',function():void{
 $data=json_decode(file_get_contents(__DIR__.'/faker.generated.json'),true,flags:JSON_THROW_ON_ERROR);expect($data['rows'])->toHaveCount(2010);
 foreach($data['rows'] as $row){$error=null;$number=null;try{$number=Isrc::fake(seed:$row['seed']);}catch(Throwable $e){$error=$e;}expect($error)->toBeNull()->and($number)->toBeInstanceOf(Isrc::class);expect($number->compact())->toBe($row['isrc']);}
});
it('physically guards ignored ISRC clocks',function():void{
 $clock=new class('2026-11-10') extends DateTimeImmutable{public function getTimestamp():int{throw new LogicException('Clock must not be inspected');}};
 $error=null;$value=null;try{$value=Isrc::fake(seed:42,now:$clock);}catch(Throwable $e){$error=$e;}expect($error)->toBeNull()->and($value)->toBeInstanceOf(Isrc::class);expect($value->compact())->toBe(Isrc::fake(seed:42)->compact());
});
it('physically guards actual ISRC native helper and format TypeErrors',function():void{
 $old=ini_set('zend.exception_ignore_args','0');$len=ini_set('zend.exception_string_param_max_len','1000000');$marker='isrc-private-fault-827150';
 try{
  $calls=[static fn()=>new Isrc([$marker]),static fn()=>Isrc::parse([$marker]),static fn()=>Isrc::tryParse([$marker]),static fn()=>Isrc::isValid([$marker]),static fn()=>Isrc::check([$marker]),static fn()=>Isrc::fake(seed:[$marker]),static fn()=>Isrc::fake(now:[$marker]),static fn()=>Isrc::parse('USAAA2000000')->format([$marker]),static fn()=>IsrcStructure::normalize([$marker]),static fn()=>IsrcPrefixes::isValid([$marker]),static fn()=>IsrcAgencyCodes::contains([$marker]),static fn()=>IsrcFaker::build([$marker])];
  foreach($calls as $invoke){$error=null;try{$invoke();}catch(TypeError $e){$error=$e;}expect($error)->toBeInstanceOf(TypeError::class)->and((string)$error)->not->toContain($marker);$seen=0;foreach($error->getTrace() as $frame){if(str_starts_with($frame['class']??'','Stdnum\\')){foreach($frame['args']??[] as $arg){$seen++;expect($arg)->toBeInstanceOf(SensitiveParameterValue::class);}}}expect($seen)->toBeGreaterThan(0);}
 }finally{ini_set('zend.exception_ignore_args',$old);ini_set('zend.exception_string_param_max_len',$len);}
});
'''


def replace(before, after):
    def transform(raw):
        assert raw.count(before.encode()) == 1, 'Nonunique physical anchor: ' + before
        return raw.replace(before.encode(), after.encode(), 1)
    return transform


def quality(raw):
    data = json.loads(raw)
    rows = [r for r in data['rows'] if r['id'] == 'global.isrc']
    assert len(rows) == 1
    rows[0]['quality_levels'] = ['SOURCE_CONSTRAINED', 'CONTROL_CONSTRAINED']
    return (json.dumps(data, indent=2) + '\n').encode()


def faults():
    generation = 'return new static(IsrcFaker::build(Fake::rng($seed)));'
    numeric = r'/\A[A-Za-z]{2}[A-Za-z0-9]{3}[0-9]{7}\z/D'
    grouped = r"preg_match('/\A[A-Za-z]{2}-[A-Za-z0-9]{3}-[0-9]{2}-[0-9]{5}\z/D', $normalized) !== 1"
    return [
        ('wrong-total-width', STRUCT, replace('strlen($normalized) !== 12', 'strlen($normalized) !== 13'), 'probe', 'positive ISRC'),
        ('letters-in-reference-year', STRUCT, replace(numeric, r'/\A[A-Za-z]{2}[A-Za-z0-9]{3}[A-Za-z0-9]{2}[0-9]{5}\z/D'), 'native', 'refuses malformed'),
        ('letters-in-designation', STRUCT, replace(numeric, r'/\A[A-Za-z]{2}[A-Za-z0-9]{3}[0-9]{2}[A-Za-z0-9]{5}\z/D'), 'native', 'refuses malformed'),
        ('ISO3166-only-gate', PREFIX, replace('IsrcAgencyCodes::contains($agency)', '(\\Stdnum\\Iso::tryFrom($agency) !== null && $agency !== \'EU\')'), 'probe', 'positive ISRC'),
        ('missing-QT', AGENCY, replace(' QR QT QX ', ' QR QX '), 'probe', 'positive ISRC'),
        ('missing-QN', AGENCY, replace(' QM QN QR ', ' QM QR '), 'probe', 'positive ISRC'),
        ('missing-VV', AGENCY, replace(' VU VV XK ', ' VU XK '), 'probe', 'positive ISRC'),
        ('missing-XK', AGENCY, replace(' VV XK YE ', ' VV YE '), 'probe', 'positive ISRC'),
        ('TC-cutoff-off-by-one', PREFIX, replace("(int) substr($value, 5, 2) < 26", "(int) substr($value, 5, 2) < 27"), 'native', 'exact TC'),
        ('TC-cutoff-removed', PREFIX, replace("($agency !== 'TC' || (int) substr($value, 5, 2) < 26)", 'true'), 'native', 'exact TC'),
        ('TC-timeless-ban', PREFIX, replace("($agency !== 'TC' || (int) substr($value, 5, 2) < 26)", "$agency !== 'TC'"), 'probe', 'positive ISRC'),
        ('historical-family-rejected', PREFIX, replace('IsrcAgencyCodes::contains($agency)', "IsrcAgencyCodes::contains($agency) && ! in_array($agency, ['CS', 'YU', 'IM', 'PR', 'QX'], true)"), 'probe', 'positive ISRC'),
        ('US-S1Z-falsely-admitted', PREFIX, replace("['USS1Z', 'JMK40']", "['USS1Y', 'JMK40']"), 'native', 'two qualified illustrative'),
        ('JM-K40-falsely-admitted', PREFIX, replace("['USS1Z', 'JMK40']", "['USS1Z', 'JMK41']"), 'native', 'two qualified illustrative'),
        ('AA-illustration-false-membership', AGENCY, replace("private const string CODES = ' AD", "private const string CODES = ' AA AD"), 'native', 'actual handbook'),
        ('invented-checksum', ISRC, replace('$this->value = $normalized;', "if ((int) substr($normalized, -1) !== 0) {throw InvalidIsrcException::invalidComponent($normalized);}\n            $this->value = $normalized;"), 'probe', 'positive ISRC'),
        ('fabricated-checksum-evidence', ISRC, replace('return [];', 'return [Corroboration::Checksum];'), 'native', 'immutable checksum-free'),
        ('reference-year-century-getter', ISRC, replace('public function value(): string', "public function getReferenceYear(): int {return 2000 + (int) substr($this->value, 5, 2);}\n\n    public function value(): string"), 'native', 'retains all reference-year'),
        ('future-reference-year-rejected', ISRC, replace('$this->value = $normalized;', "if ((int) substr($normalized, 5, 2) > (int) (new \\DateTimeImmutable())->format('y')) {throw InvalidIsrcException::invalidComponent($normalized);}\n            $this->value = $normalized;"), 'probe', 'positive ISRC'),
        ('designation-zero-loss', ISRC, replace('$this->value = $normalized;', "$this->value = substr($normalized, 0, 7).ltrim(substr($normalized, 7), '0');"), 'probe', 'positive ISRC'),
        ('wrong-Faker-prefix-domain', FAKER, replace("'USAAA20'", "'AA6QZ20'"), 'probe', 'independent ISRC generation'),
        ('wrong-Faker-reference-year', FAKER, replace("'USAAA20'", "'USAAA26'"), 'probe', 'independent ISRC generation'),
        ('false-CONTROL-CONSTRAINED-grade', 'resources/registry/faker-quality.generated.json', quality, 'faker', 'source constraints'),
        ('extra-global-MT-draw', ISRC, replace(generation, 'mt_rand(); '+generation), 'faker', 'global MT'),
        ('clock-inspection', ISRC, replace(generation, '$now?->getTimestamp(); '+generation), 'probe', 'ignored ISRC clocks'),
        ('wrong-seed-map', ISRC, replace('IsrcFaker::build(Fake::rng($seed))', 'IsrcFaker::build(Fake::rng($seed === null ? null : $seed + 1))'), 'probe', 'independent ISRC generation'),
        ('extra-local-draw', FAKER, replace("return 'USAAA20'", "$random->nextFloat(); return 'USAAA20'"), 'probe', 'independent ISRC generation'),
        ('input-bound-bypassed', ISRC, replace('if (InputBound::exceeds($value)) {', 'if (false) {'), 'native', 'refuses malformed'),
        ('arbitrary-hyphen-grouping', STRUCT, replace(grouped, 'false'), 'native', 'refuses malformed'),
        ('lowercase-marker-folded', STRUCT, replace("str_starts_with($normalized, 'ISRC ')", "str_starts_with(strtoupper($normalized), 'ISRC ')"), 'native', 'refuses malformed'),
        ('native-TypeError-disclosure', ISRC, replace('public static function parse(#[\\SensitiveParameter] string $value)', 'public static function parse(string $value)'), 'probe', 'actual ISRC native helper'),
        ('normalization-TypeError-disclosure', STRUCT, replace('public static function normalize(#[\\SensitiveParameter] string $value)', 'public static function normalize(string $value)'), 'probe', 'actual ISRC native helper'),
        ('prefix-TypeError-disclosure', PREFIX, replace('public static function isValid(#[\\SensitiveParameter] string $value)', 'public static function isValid(string $value)'), 'probe', 'actual ISRC native helper'),
        ('membership-TypeError-disclosure', AGENCY, replace('public static function contains(#[\\SensitiveParameter] string $code)', 'public static function contains(string $code)'), 'probe', 'actual ISRC native helper'),
        ('stream-TypeError-disclosure', FAKER, replace('public static function build(#[\\SensitiveParameter] Random $random)', 'public static function build(Random $random)'), 'probe', 'actual ISRC native helper'),
        ('format-TypeError-disclosure', ISRC, replace('public function format(#[\\SensitiveParameter] IsrcFormat $format', 'public function format(IsrcFormat $format'), 'probe', 'actual ISRC native helper'),
        ('seed-TypeError-disclosure', ISRC, replace('#[\\SensitiveParameter] ?int $seed = null,', '?int $seed = null,'), 'probe', 'actual ISRC native helper'),
        ('clock-TypeError-disclosure', ISRC, replace('#[\\SensitiveParameter] ?DateTimeImmutable $now = null,', '?DateTimeImmutable $now = null,'), 'probe', 'actual ISRC native helper'),
    ]


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--package', type=Path, required=True)
    parser.add_argument('--php', required=True)
    parser.add_argument('--output', type=Path, required=True)
    parser.add_argument('--only', help='One exact fault name, for a focused reproduction.')
    args = parser.parse_args()
    root = args.package.resolve()
    out = args.output.resolve()
    out.mkdir(parents=True, exist_ok=True)
    assert not (root / '.git').exists(), 'Refuse any Git worktree'
    classes = ['Stdnum\\Global\\Isrc', 'Stdnum\\Global\\IsrcFormat', 'Stdnum\\Global\\Internal\\IsrcStructure',
               'Stdnum\\Global\\Internal\\IsrcAgencyCodes', 'Stdnum\\Global\\Internal\\IsrcPrefixes', 'Stdnum\\Global\\Internal\\IsrcFaker',
               'Stdnum\\Support\\Random', 'Stdnum\\Registry\\Registry', 'Stdnum\\Kind']
    code = 'require "vendor/autoload.php";$r=[];foreach(json_decode($argv[1],true)as$c){$r[$c]=realpath((new ReflectionClass($c))->getFileName());}echo json_encode([PHP_VERSION,$r]);'
    child = subprocess.run([args.php, '-r', code, json.dumps(classes)], cwd=root, capture_output=True, text=True, check=True)
    runtime, own = json.loads(child.stdout)
    assert len(own) == len(classes) and all(v.startswith(str(root / 'src') + '/') for v in own.values())
    (out / 'own-source.json').write_text(json.dumps({'php': runtime, 'php_binary': args.php, 'sources': own}, indent=2) + '\n')
    probe = root / 'tests/Global/Isrc/PhysicalFaultProbeTest.php'
    probe.write_text(PROBE)
    paths = {'probe': str(probe.relative_to(root)), 'native': 'tests/Global/Isrc/NativeTest.php',
             'faker': 'tests/Global/Isrc/FakerTest.php', 'all': 'tests/Global/Isrc'}
    identities = {}
    full_keys = None

    def run(kind, label, pattern=None):
        nonlocal full_keys
        xml = out / (label + '.xml')
        assert not xml.exists(), 'Refuse stale execution artifact: ' + str(xml)
        command = [args.php, 'vendor/bin/pest', paths[kind], '--parallel', '--processes=28', '--compact', '--log-junit=' + str(xml)]
        if pattern:
            command += ['--filter=' + pattern]
        with (out / (label + '.log')).open('wb') as log:
            child = subprocess.run(command, cwd=root, stdout=log, stderr=subprocess.STDOUT, timeout=120)
        assert xml.is_file(), ('MissingJUnit', label, child.returncode)
        doc = ET.parse(xml).getroot()
        cases = list(doc.iter('testcase'))
        keys = sorted((case.get('class', ''), case.get('name', '')) for case in cases)
        key = (kind, pattern)
        if key not in identities:
            identities[key] = keys
        assert identities[key] == keys, ('Incomplete exact test identities', label)
        if kind == 'all':
            if full_keys is None:
                full_keys = keys
            assert full_keys == keys
        else:
            assert full_keys is not None and all(case in full_keys for case in keys)
        counts = {'exit': child.returncode, 'tests': len(cases), 'assertions': sum(int(case.get('assertions', 0)) for case in cases),
                  'failures': len(list(doc.iter('failure'))), 'errors': len(list(doc.iter('error'))), 'skipped': len(list(doc.iter('skipped')))}
        required = 1 if pattern else {'all': 26, 'probe': 4, 'native': 11, 'faker': 8}[kind]
        assert counts['tests'] == required, ('Unexpected exact population', label, required, counts['tests'])
        assert counts['tests'] > 0 and counts['assertions'] > 0 and counts['errors'] == counts['skipped'] == 0, ('Invalid behavioral evidence', label, counts)
        return counts

    baseline = run('all', 'baseline-all')
    assert baseline['exit'] == baseline['failures'] == 0, baseline
    definitions = faults()
    if args.only:
        definitions = [row for row in definitions if row[0] == args.only]
        assert len(definitions) == 1, 'Unknown exact fault selection'
    results = []
    for name, relative, change, kind, pattern in definitions:
        path = root / relative
        before = path.read_bytes()
        mode = stat.S_IMODE(path.stat().st_mode)
        changed = change(before)
        assert changed != before
        initial = run(kind, name + '-before', pattern)
        assert initial['exit'] == initial['failures'] == 0
        try:
            path.write_bytes(changed)
            assert path.read_bytes() == changed and stat.S_IMODE(path.stat().st_mode) == mode
            red = run(kind, name + '-red', pattern)
            assert red['exit'] != 0 and red['failures'] > 0, ('Physical fault survived', name, red)
        finally:
            path.write_bytes(before)
            path.chmod(mode)
        assert path.read_bytes() == before and stat.S_IMODE(path.stat().st_mode) == mode
        green = run('all', name + '-restored-all')
        assert green['exit'] == green['failures'] == 0, ('Restored relevant population failed', name, green)
        results.append({'name': name, 'path': relative, 'mode': mode, 'before_sha256': hashlib.sha256(before).hexdigest(),
                        'applied_sha256': hashlib.sha256(changed).hexdigest(), 'restored_sha256': hashlib.sha256(path.read_bytes()).hexdigest(),
                        'red': red, 'green': green, 'selected_identities': identities[(kind, pattern)]})
        (out / 'partial.json').write_text(json.dumps(results, indent=2) + '\n')
    final = run('all', 'final-all')
    assert final['exit'] == final['failures'] == 0
    result = {'php': runtime, 'faults': results, 'final': final, 'full_test_identities': full_keys,
              'own_sources': own, 'all_exactly_restored': True}
    (out / 'results.json').write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({'php': runtime, 'faults': len(results), 'assertion_failures': sum(row['red']['failures'] for row in results), 'restored_green': True}))


if __name__ == '__main__':
    main()
