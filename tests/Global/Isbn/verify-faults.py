#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Apply/read back/exact-restore bounded ISBN behavioral faults in a disposable copy.
Every credited RED requires positive unchanged JUnit identities/assertions, no errors
or skips; whole-code parity reversals that are mathematically equivalent are avoided.
No Git working tree, licensed range table or remote service is mutated.
"""
import argparse,hashlib,json,stat,subprocess
from pathlib import Path
import xml.etree.ElementTree as ET
CHECK='src/Global/Internal/Isbn10Checksum.php'
GS1='src/Global/Internal/GtinChecksum.php'
FAKER='src/Global/Internal/IsbnFaker.php'
QUALITY='resources/registry/faker-quality.generated.json'
MANIFEST='resources/registry/manifest.generated.php'
PRESENTER='src/Integration/IdentifierPresenter.php'
TEN='src/Global/Isbn10.php'
THIRTEEN='src/Global/Isbn13.php'
PROBE = "<?php\n\ndeclare(strict_types=1);\n\nuse Stdnum\\Global\\Isbn10;\nuse Stdnum\\Global\\Isbn13;\nuse Stdnum\\Global\\Gtin13;\nuse Stdnum\\Global\\Internal\\Isbn10Checksum;\nuse Stdnum\\Global\\Internal\\IsbnFaker;\nuse Stdnum\\Integration\\IdentifierPresenter;\nuse Stdnum\\Registry\\Registry;\n\nit('observes ISBN positives through guarded actual parsing', function (): void {\n    $data=json_decode(file_get_contents(__DIR__.'/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);\n    foreach ([10,13] as $width) {\n        $class='Stdnum\\\\Global\\\\Isbn'.$width;\n        $values=array_merge(array_column($data['controls'.$width],'value'),$data['positional'.$width],[$data['zero'.$width]]);\n        foreach ($values as $value) {\n            $error=null;\n            try { $number=$class::parse($value); } catch(Throwable $caught) { $error=$caught; }\n            expect($error)->toBeNull();\n            expect($number->compact())->toBe($value);\n        }\n    }\n});\n\nit('observes ISBN generation through guarded actual construction', function (): void {\n    $data=json_decode(file_get_contents(__DIR__.'/faker.generated.json'),true,flags:JSON_THROW_ON_ERROR);\n    expect($data['rows'])->toHaveCount(2008);\n    foreach([10,13] as $width) {\n        $class='Stdnum\\\\Global\\\\Isbn'.$width;\n        foreach($data['rows'] as $row) {\n            $error=null;\n            try{$number=$class::fake(seed:$row['seed']);}catch(Throwable $caught){$error=$caught;}\n            expect($error)->toBeNull();\n            expect($number->compact())->toBe($row['isbn'.$width]);\n        }\n    }\n});\n\nit('observes explicit ISBN conversions through guarded actual counterpart calls', function (): void {\n    $data=json_decode(file_get_contents(__DIR__.'/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);\n    foreach($data['conversions'] as $row) {\n        $error=null;\n        try{$number=Isbn10::parse($row['isbn10'])->toIsbn13();}catch(Throwable $caught){$error=$caught;}\n        expect($error)->toBeNull();\n        expect($number->compact())->toBe($row['isbn13']);\n    }\n});\n\nit('observes ignored ISBN clocks through guarded actual generation', function (): void {\n    $clock=new class('2026-11-10') extends DateTimeImmutable {\n        public function getTimestamp(): int {throw new LogicException('ISBN must ignore clocks.');}\n    };\n    foreach([Isbn10::class,Isbn13::class] as $class) {\n        $error=null;\n        try{$number=$class::fake(seed:42,now:$clock);}catch(Throwable $caught){$error=$caught;}\n        expect($error)->toBeNull();\n        expect($number->compact())->toBe($class::fake(seed:42)->compact());\n    }\n});\n\nit('observes actual ISBN TypeError argument protection', function (): void {\n    $old=ini_set('zend.exception_ignore_args','0');\n    try {\n        foreach([Isbn10::class,Isbn13::class,Isbn10Checksum::class] as $class) {\n            $methods=$class===Isbn10Checksum::class?['checkDigit','isValid']:['parse','fake'];\n            foreach($methods as $method) {\n                $error=null;\n                try{$class::$method(['private-isbn-trace-842196']);}catch(TypeError $caught){$error=$caught;}\n                expect($error)->toBeInstanceOf(TypeError::class);\n                $frames=array_values(array_filter($error->getTrace(),static fn(array $frame):bool=>($frame['class']??'')===$class&&($frame['function']??'')===$method));\n                expect($frames)->toHaveCount(1);\n                foreach($frames[0]['args'] as $arg){expect($arg)->toBeInstanceOf(SensitiveParameterValue::class);}\n            }\n        }\n    } finally {ini_set('zend.exception_ignore_args',$old);}\n});\n\nit('observes ISBN selected HTTP masks and canonical defaults', function (): void {\n    $presenter=new IdentifierPresenter;\n    foreach([Isbn10::parse('000000006X'),Isbn13::parse('9780000000002')] as $number) {\n        $raw=$number->compact();$error=null;\n        try{$masked=$presenter->present($number, 'masked');}catch(Throwable $caught){$error=$caught;}\n        expect($error)->toBeNull();\n        expect($masked)->toBe($raw[0].str_repeat('*',strlen($raw)-2).substr($raw,-1))->not->toBe($raw)\n            ->and($presenter->present($number))->toBe($raw);\n    }\n});\n\nit('observes full actual ISBN Registry membership and generated artifacts', function (): void {\n    foreach([10,13] as $width) {\n        $rows=array_values(array_filter(Registry::all(),static fn(array $entry):bool=>$entry['id']==='global.isbn'.$width));\n        expect($rows)->toHaveCount(1);\n        expect($rows[0]['class'])->toBe('Stdnum\\\\Global\\\\Isbn'.$width)->and($rows[0]['iso'])->toBeNull()\n            ->and($rows[0]['scheme'])->toBe('global')->and($rows[0]['kind'])->toBe('product');\n        expect(class_exists('Stdnum\\\\Doctrine\\\\Types\\\\Generated\\\\GlobalIsbn'.$width.'Type'))->toBeTrue();\n    }\n});\n\nit('observes original GTIN numeric behavior independently of ISBN namespacing', function (): void {\n    foreach(['9521101530001','9790260000438','0000000000000','9780000000002'] as $raw) {\n        expect(Gtin13::check($raw))->toBeNull();\n        $error=null;try{$number=Gtin13::parse($raw);}catch(Throwable $caught){$error=$caught;}\n        expect($error)->toBeNull();expect($number->compact())->toBe($raw);\n    }\n});\n"

def digest(raw):return hashlib.sha256(raw).hexdigest()
def replacement(before,after):
 def change(raw):
  old,new=before.encode(),after.encode()
  if raw.count(old)!=1:raise ValueError('Fault anchor must occur exactly once: '+before)
  return raw.replace(old,new,1)
 return change

def quality(width,key,value):
 def change(raw):
  data=json.loads(raw);rows=[r for r in data['rows'] if r['id']=='global.isbn'+str(width)];assert len(rows)==1
  if key=='grade':rows[0]['control_rules'][0]['evidence_grade']=value
  elif key=='issued':rows[0]['assignment']['issued']=value
  else:rows[0][key]=value
  return (json.dumps(data,indent=2)+'\n').encode()
 return change

def interior_x(raw):
 raw=replacement("[0-9]+(?:[- ][0-9]+)*", "[0-9X]+(?:[- ][0-9X]+)*")(raw)
 return replacement('if (! Isbn10Checksum::isValid($normalized)) {', "if (! Isbn10Checksum::isValid($normalized) && ! str_contains(substr($normalized, 0, 9), 'X')) {")(raw)

def faults():
 return [
 ('wrong-historical-body-weights',CHECK,replacement('(10 - $position)','($position + 1)'),'probe','ISBN positives'),
 ('terminal-X-refused',CHECK,replacement("$control === 10 ? 'X'", "$control === 10 ? '0'"),'probe','ISBN positives'),
 ('interior-X-accepted',TEN,interior_x,'native','historical orientation'),
 ('wrong-ISBN13-three-one-orientation',GS1,replacement('$weight = 3;', '$weight = 1;'),'probe','ISBN positives'),
 ('wrong-GS1-control-completion',GS1,replacement('return (10 - $sum % 10) % 10;', 'return (11 - $sum % 10) % 10;'),'probe','ISBN positives'),
 ('ISBN13-unchecked-control',THIRTEEN,replacement('if (! GtinChecksum::isValid($normalized)) {','if (false) {'),'native','left one three orientation'),
 ('9790-ISMN-accepted',THIRTEEN,replacement("\n                || str_starts_with($normalized, '9790')", ''),'native','excludes 9790'),
 ('979-converted-to-ten',THIRTEEN,replacement("if (! str_starts_with($this->value, '978')) {",'if (false) {'),'native','no historical ISBN10 counterpart'),
 ('old-control-reused-in-conversion',TEN,replacement('return new Isbn13($body.GtinChecksum::checkDigit($body));','return new Isbn13($body.substr($this->value, -1));'),'probe','explicit ISBN conversions'),
 ('leading-ISBN10-zeros-lost',TEN,replacement('$this->value = $normalized;','$this->value = (string) (int) $normalized;'),'probe','ISBN positives'),
 ('invented-ISBN13-hyphenation',THIRTEEN,replacement('$this->value = $normalized;',"$this->value = substr($normalized, 0, 3).'-'.substr($normalized, 3);"),'probe','ISBN positives'),
 ('false-official-publisher-claim',TEN,replacement('public function value(): string',"public function publisher(): string { return 'Official publisher'; }\n\n    public function value(): string"),'native','immutable ISBN identity'),
 ('wrong-ISBN-sampling-domain',FAKER,replacement('nextInt(0, 9)','nextInt(1, 9)'),'probe','ISBN generation'),
 ('extra-local-ISBN-draw',FAKER,replacement("$body = '0';","$rng->nextFloat();\n        $body = '0';"),'probe','ISBN generation'),
 ('wrong-ISBN13-Faker-prefix',FAKER,replacement("$body = '978'.self::body($rng);","$body = '979'.self::body($rng);"),'probe','ISBN generation'),
 ('extra-global-MT-seed-draw',TEN,replacement('return new static(IsbnFaker::build10(Fake::rng($seed)));','mt_rand();\n        return new static(IsbnFaker::build10(Fake::rng($seed)));'),'faker','global MT'),
 ('clock-dependence',THIRTEEN,replacement('return new static(IsbnFaker::build13(Fake::rng($seed)));','$now?->getTimestamp();\n        return new static(IsbnFaker::build13(Fake::rng($seed)));'),'probe','ignored ISBN clocks'),
 ('native-TypeError-value-disclosure',TEN,replacement('public static function parse(#[\\SensitiveParameter] string $value)','public static function parse(string $value)'),'probe','actual ISBN TypeError'),
 ('checksum-TypeError-value-disclosure',CHECK,replacement('public static function checkDigit(#[\\SensitiveParameter] string $body)','public static function checkDigit(string $body)'),'probe','actual ISBN TypeError'),
 ('masked-default-presentation',PRESENTER,replacement("public function present(\n        #[\\SensitiveParameter] mixed $identifier,\n        #[\\SensitiveParameter] string|UnitEnum $representation = 'canonical',", "public function present(\n        #[\\SensitiveParameter] mixed $identifier,\n        #[\\SensitiveParameter] string|UnitEnum $representation = 'masked',"),'probe','selected HTTP masks'),
 ('wrong-ISBN-quality-grade',QUALITY,quality(10,'grade','UNSOURCED'),'faker','bounded ISBN source'),
 ('wrong-ISBN-quality-dimensions',QUALITY,quality(13,'quality_levels',['LEXICAL_ONLY']),'faker','bounded ISBN source'),
 ('false-issued-ISBN-guarantee',QUALITY,quality(13,'issued',True),'faker','bounded ISBN source'),
 ('input-bound-bypassed',TEN,replacement('if (InputBound::exceeds($value)) {','if (false) {'),'native','reason precedence'),
 ('missing-ISBN-Doctrine-artifact','src/Doctrine/Types/Generated/GlobalIsbn13Type.php',lambda raw:None,'probe','generated artifacts'),
 ('missing-new-Registry-identity',MANIFEST,replacement("'id' => 'global.isbn13'","'id' => 'global.isbn13_lost'"),'probe','Registry membership'),
 ('original-GTIN-behavior-regression','src/Global/Gtin13.php',replacement('$this->value = $normalized;',"if (str_starts_with($normalized, '979')) { throw InvalidGtin13Exception::invalidChecksum($normalized); }\n            $this->value = $normalized;"),'probe','original GTIN numeric'),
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
    classes = ['Stdnum\\Global\\Isbn' + str(width) for width in [10, 13]]
    classes += ['Stdnum\\Global\\Internal\\Isbn10Checksum', 'Stdnum\\Global\\Internal\\IsbnFaker',
                'Stdnum\\Support\\Fake', 'Stdnum\\Support\\Random', 'Stdnum\\Registry\\Registry',
                'Stdnum\\Integration\\IdentifierPresenter']
    code = 'require "vendor/autoload.php"; $r=[]; foreach (json_decode($argv[1],true) as $c) {$r[$c]=realpath((new ReflectionClass($c))->getFileName());} echo json_encode([PHP_VERSION,$r]);'
    proof = subprocess.run([args.php, '-r', code, json.dumps(classes)], cwd=package, text=True, capture_output=True)
    assert proof.returncode == 0, proof.stderr
    runtime, own = json.loads(proof.stdout)
    assert len(own) == len(classes) and all(path.startswith(str(package / 'src') + '/') for path in own.values()), 'Loaded source escaped own physical tree'
    (output / 'own-source.json').write_text(json.dumps({'php': runtime, 'sources': own}, indent=2) + '\n')
    probe = package / 'tests/Global/Isbn/PhysicalFaultProbeTest.php'
    assert not probe.exists() or probe.read_text() == PROBE, 'Refusing to overwrite an unrelated probe'
    probe.write_text(PROBE)
    paths = {'probe': str(probe.relative_to(package)), 'native': 'tests/Global/Isbn/NativeTest.php', 'faker': 'tests/Global/Isbn/FakerTest.php'}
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
