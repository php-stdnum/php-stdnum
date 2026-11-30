#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove French native/Faker checks discriminate in a disposable physical tree.

No Git working tree is mutated. Every source fault is applied and read back,
requires positive behavioral assertion failures with zero errors/skips, restores
the exact bytes and reruns GREEN. The frozen source-first expectations stay exact.
The separate draw probe instruments Random's actual draws/stream identities, so
an unused extra local draw cannot hide behind unchanged generated output.
"""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import xml.etree.ElementTree as ET

SIREN = 'src/FR/Siren.php'
SIRET = 'src/FR/Siret.php'
SIREN_FAKER = 'src/FR/Internal/SirenFaker.php'
SIRET_FAKER = 'src/FR/Internal/SiretFaker.php'
CHECKSUM = 'src/FR/Internal/SiretChecksum.php'
RANDOM = 'src/Support/Random.php'
PROBE = r'''<?php
declare(strict_types=1);
use Stdnum\FR\Siren;
use Stdnum\FR\Siret;
use Stdnum\GenericInvalidReason;
use Stdnum\Integration\IdentifierPresenter;
function frenchGuardedNative(string $class, string $value): mixed {
    $error = null; $number = null;
    try { $number = $class::parse($value); } catch (Throwable $caught) { $error = $caught; }
    expect($error)->toBeNull();
    expect($number)->toBeInstanceOf($class);
    return $number;
}
function frenchGuardedFake(string $class, int $seed, ?DateTimeImmutable $now = null): mixed {
    $error = null; $number = null;
    try { $number = $class::fake(seed: $seed, now: $now); } catch (Throwable $caught) { $error = $caught; }
    expect($error)->toBeNull();
    expect($number)->toBeInstanceOf($class);
    return $number;
}
it('physically observes independent nine digit SIREN positives and retained zeros', function (): void {
    $data=json_decode(file_get_contents(__DIR__.'/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);
    expect($data['siren_positives'])->toHaveCount(9);
    foreach($data['siren_positives'] as $value) expect(frenchGuardedNative(Siren::class,$value)->compact())->toBe($value);
});
it('physically observes complete SIRET positives without a standalone NIC rule', function (): void {
    $data=json_decode(file_get_contents(__DIR__.'/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);
    expect($data['siret_ordinary_positives'])->toHaveCount(36);
    foreach($data['siret_ordinary_positives'] as $value) {
        $number=frenchGuardedNative(Siret::class,$value);
        expect($number->compact())->toBe($value)->and($number->siren)->toBe(substr($value,0,9))->and($number->nic)->toBe(substr($value,9));
    }
});
it('physically observes independent embedded SIREN rejection with otherwise valid full control', function (): void {
    $data=json_decode(file_get_contents(__DIR__.'/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);
    expect($data['invalid_embedded_siren'])->toHaveCount(6);
    foreach($data['invalid_embedded_siren'] as $value) expect(Siret::check($value))->toBe(GenericInvalidReason::InvalidComponent);
});
it('physically observes scoped La Poste acceptance and rejection', function (): void {
    $data=json_decode(file_get_contents(__DIR__.'/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);
    expect($data['la_poste_constructed_cases'])->toHaveCount(97);
    foreach($data['la_poste_constructed_cases'] as $row) expect(Siret::check($row['value']))->toBe($row['valid']?null:GenericInvalidReason::InvalidChecksum);
    foreach($data['modulo5_outside_la_poste'] as $value) expect(Siret::check($value))->toBe(GenericInvalidReason::InvalidChecksum);
});
it('physically observes every ordinary final control rejection', function (): void {
    $data=json_decode(file_get_contents(__DIR__.'/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);
    foreach([Siren::class=>'siren_controls',Siret::class=>'siret_controls']as$class=>$key) foreach($data[$key]as$digit=>$value) {
        foreach(range(0,9)as$wrong) if($digit!==$wrong) expect($class::check(substr($value,0,-1).$wrong))->toBe(GenericInvalidReason::InvalidChecksum);
    }
});
it('physically observes every frozen French Faker output and exact field sampling', function (): void {
    foreach([Siren::class=>'siren',Siret::class=>'siret']as$class=>$id) {
        $data=json_decode(file_get_contents(__DIR__.'/'.$id.'-faker.generated.json'),true,flags:JSON_THROW_ON_ERROR);
        expect($data['rows'])->toHaveCount(2008);
        foreach($data['rows']as[$seed,$expected]) expect(frenchGuardedFake($class,$seed)->compact())->toBe($expected);
    }
    // Seeds/first and second draws were frozen before production by independent
    // JS search; these controls use the frozen Python full-code arithmetic.
    foreach([
        [52078625,'999999998','99999999841070'],
        [52932901,'100000009','10000000961613'],
        [436763587,'356000000','35600001850896'],
        [4771,'888291481','88829148100008'],
        [27233,'245829536','24582953699997'],
    ]as[$seed,$siren,$siret]) {
        expect(frenchGuardedFake(Siren::class,$seed)->compact())->toBe($siren)
            ->and(frenchGuardedFake(Siret::class,$seed)->compact())->toBe($siret);
    }
});
it('physically observes ignored French Faker clocks without inspecting arguments', function (): void {
    $clock=new class('2026-11-09')extends DateTimeImmutable{
        public function getTimestamp():int{throw new LogicException('Do not inspect an irrelevant structural clock.');}
        public function format(string $format):string{throw new LogicException('Do not format an irrelevant structural clock.');}
    };
    expect(frenchGuardedFake(Siren::class,42,$clock)->compact())->toBe('640993374')
        ->and(frenchGuardedFake(Siret::class,42,$clock)->compact())->toBe('64099337444827');
});
it('physically observes exact global MT effects for explicit and null French seeds', function (): void {
    foreach([Siren::class,Siret::class]as$class) {
        foreach([0,42,-42,PHP_INT_MIN,PHP_INT_MAX]as$seed) {
            mt_srand(618490);$want=[mt_rand(),mt_rand(),mt_rand()];mt_srand(618490);frenchGuardedFake($class,$seed);
            expect([mt_rand(),mt_rand(),mt_rand()])->toBe($want);
        }
        mt_srand(618490);$seed=mt_rand(0,0x7FFFFFFF);$want=[mt_rand(),mt_rand(),mt_rand()];mt_srand(618490);
        $error=null;$number=null;try{$number=$class::fake();}catch(Throwable$caught){$error=$caught;}
        expect($error)->toBeNull()->and([mt_rand(),mt_rand(),mt_rand()])->toBe($want)
            ->and($number->compact())->toBe(frenchGuardedFake($class,$seed)->compact());
    }
});
it('physically observes actual French TypeError input and seed argument protection', function (): void {
    $old=ini_set('zend.exception_ignore_args','0');
    try {
        foreach([Siren::class,Siret::class]as$class) foreach(['parse','fake']as$method) {
            $error=null;try{$method==='parse'?$class::parse(['private-enterprise-trace-82371']):$class::fake(seed:['private-enterprise-trace-82371']);}catch(TypeError$caught){$error=$caught;}
            expect($error)->toBeInstanceOf(TypeError::class);
            $frames=array_values(array_filter($error->getTrace(),static fn(array$f):bool=>($f['class']??'')===$class&&($f['function']??'')===$method));
            expect($frames)->toHaveCount(1);
            foreach($frames[0]['args']as$arg)expect($arg)->toBeInstanceOf(SensitiveParameterValue::class);
        }
    }finally{ini_set('zend.exception_ignore_args',$old);}
});
it('physically observes French selected native masks and canonical defaults', function (): void {
    $presenter=new IdentifierPresenter;
    foreach([[Siren::class,'001234566','0*******6'],[Siret::class,'00123456600014','0************4']]as[$class,$raw,$masked]) {
        $number=frenchGuardedNative($class,$raw);
        $error=null;$actual=null;try{$actual=$presenter->present($number, 'masked');}catch(Throwable$caught){$error=$caught;}
        expect($error)->toBeNull()->and($actual)->toBe($masked)->and($presenter->present($number))->toBe($raw);
    }
});
'''
DRAW_PROBE = r'''<?php
declare(strict_types=1);
use Stdnum\FR\Siren;
use Stdnum\FR\Siret;
use Stdnum\Support\Random;
it('reads exact French local draws and coherent stream identities including the excluded body witness',function():void{
    foreach([0,42,-42,PHP_INT_MIN,PHP_INT_MAX,436763587,4771,27233]as$seed){
        foreach([Siren::class=>1,Siret::class=>2]as$class=>$count){
            Random::$frEnterpriseDraws=[];
            $error=null;try{$number=$class::fake(seed:$seed);}catch(Throwable$caught){$error=$caught;}
            expect($error)->toBeNull()->and(Random::$frEnterpriseDraws)->toHaveCount($count);
            expect(array_slice(Random::$frEnterpriseDraws[0],0,2))->toBe([10000000,99999999]);
            if($count===2){expect(array_slice(Random::$frEnterpriseDraws[1],0,2))->toBe([0,9999])
                ->and(Random::$frEnterpriseDraws[0][2])->toBe(Random::$frEnterpriseDraws[1][2]);}
        }
    }
});
'''


def sha(data):
    return hashlib.sha256(data).hexdigest()


def replace(before, after):
    def change(raw):
        old, new = before.encode(), after.encode()
        if raw.count(old) != 1:
            raise RuntimeError('Fault source anchor must be unique: ' + before)
        return raw.replace(old, new, 1)
    return change


def instrument_draws(raw):
    raw = replace('private int $state;', 'private int $state;\n    public static array $frEnterpriseDraws = [];\n    private static int $frEnterpriseStreamCounter = 0;\n    private int $frEnterpriseStream;')(raw)
    raw = replace('$this->state = $seed & 0xFFFFFFFF;', '$this->state = $seed & 0xFFFFFFFF;\n        $this->frEnterpriseStream = ++self::$frEnterpriseStreamCounter;')(raw)
    return replace('return (int) floor($this->nextFloat() * ($max - $min + 1)) + $min;', 'self::$frEnterpriseDraws[] = [$min, $max, $this->frEnterpriseStream];\n        return (int) floor($this->nextFloat() * ($max - $min + 1)) + $min;')(raw)


def faults():
    # Each anchor names a distinct real production behavior; anchors fail closed
    # if the implementation moves. No source fault may silently fail to apply.
    return [
        ('wrong-SIREN-Luhn-parity', SIREN, replace('Luhn::isValid($normalized)', "Luhn::isValid($normalized.'0')"), 'nine digit SIREN positives'),
        ('wrong-SIRET-Luhn-parity', CHECKSUM, replace('Luhn::isValid($value)', "Luhn::isValid($value.'0')"), 'complete SIRET positives'),
        ('missing-embedded-SIREN-check', SIRET, replace('Siren::check($siren) !== null', 'false'), 'embedded SIREN rejection'),
        ('invented-standalone-NIC-Luhn', SIRET, replace('$this->value = $normalized;', "if (! \\Stdnum\\Algorithm\\Luhn::isValid(substr($normalized, 9))) { throw InvalidSiretException::invalidChecksum($normalized); }\n            $this->value = $normalized;"), 'complete SIRET positives'),
        ('La-Poste-exception-omitted', CHECKSUM, replace("str_starts_with($value, '356000000')", 'false'), 'scoped La Poste'),
        ('La-Poste-modulo5-generalized', CHECKSUM, replace("str_starts_with($value, '356000000')", 'true'), 'scoped La Poste'),
        ('La-Poste-wrong-modulus', CHECKSUM, replace('% 5 === 0', '% 7 === 0'), 'scoped La Poste'),
        ('La-Poste-nonhead-exclusive-policy', CHECKSUM, replace('if (Luhn::isValid($value))', "if ($value === '35600000000048' || (! str_starts_with($value, '356000000') && Luhn::isValid($value)))"), 'scoped La Poste'),
        ('invented-SIREN-all-zero-rejection', SIREN, replace('$this->value = $normalized;', "if ($normalized === '000000000') { throw InvalidSirenException::invalidChecksum($normalized); }\n            $this->value = $normalized;"), 'nine digit SIREN positives'),
        ('invented-SIRET-all-zero-rejection', SIRET, replace('$this->value = $normalized;', "if ($normalized === '00000000000000') { throw InvalidSiretException::invalidChecksum($normalized); }\n            $this->value = $normalized;"), 'complete SIRET positives'),
        ('lost-SIREN-leading-zero', SIREN, replace('$this->value = $normalized;', "$this->value = ltrim($normalized, '0');"), 'nine digit SIREN positives'),
        ('lost-SIRET-leading-zero', SIRET, replace('$this->value = $normalized;', "$this->value = ltrim($normalized, '0');"), 'complete SIRET positives'),
        ('wrong-SIREN-Faker-sampling-domain', SIREN_FAKER, replace('nextInt(10_000_000, 99_999_999)', 'nextInt(0, 99_999_999)'), 'French Faker output'),
        ('wrong-SIREN-Faker-control', SIREN_FAKER, replace('Luhn::checkDigit($body)', '(Luhn::checkDigit($body) + 1) % 10'), 'French Faker output'),
        ('SIRET-Faker-generates-special-issuer', SIRET_FAKER, replace("if ($siren === '356000000')", 'if (false)'), 'French Faker output'),
        ('wrong-SIRET-sequence-sampling-domain', SIRET_FAKER, replace('nextInt(0, 9999)', 'nextInt(1, 9999)'), 'French Faker output'),
        ('lost-SIRET-sequence-leading-zero', SIRET_FAKER, replace("sprintf('%04d', $rng->nextInt(0, 9999))", "sprintf('%d', $rng->nextInt(0, 9999))"), 'French Faker output'),
        ('wrong-SIRET-Faker-complete-control-parity', SIRET_FAKER, replace('return $body.Luhn::checkDigit($body);', "return $body.Luhn::checkDigit('0'.$body.'0');"), 'French Faker output'),
        ('nested-Faker-seed-restarts-local-stream', SIRET_FAKER, replace('$siren = SirenFaker::build($rng);', '$siren = \\Stdnum\\FR\\Siren::fake(seed: $rng->nextInt(0, 0x7FFFFFFF))->compact();'), 'French Faker output'),
        ('extra-unused-SIREN-local-draw', SIREN_FAKER, replace('return $body.Luhn::checkDigit($body);', '$rng->nextInt(0, 9);\n        return $body.Luhn::checkDigit($body);'), '@draws'),
        ('extra-unused-SIRET-local-draw', SIRET_FAKER, replace('return $body.Luhn::checkDigit($body);', '$rng->nextInt(0, 9);\n        return $body.Luhn::checkDigit($body);'), '@draws'),
        ('extra-global-MT-draw-SIREN', SIREN, replace('return new static(SirenFaker::build(Fake::rng($seed)));', 'mt_rand();\n        return new static(SirenFaker::build(Fake::rng($seed)));'), 'exact global MT effects'),
        ('extra-global-MT-draw-SIRET', SIRET, replace('return new static(SiretFaker::build(Fake::rng($seed)));', 'mt_rand();\n        return new static(SiretFaker::build(Fake::rng($seed)));'), 'exact global MT effects'),
        ('inspected-SIREN-clock', SIREN, replace('return new static(SirenFaker::build(Fake::rng($seed)));', '$now?->getTimestamp();\n        return new static(SirenFaker::build(Fake::rng($seed)));'), 'ignored French Faker clocks'),
        ('inspected-SIRET-clock', SIRET, replace('return new static(SiretFaker::build(Fake::rng($seed)));', '$now?->getTimestamp();\n        return new static(SiretFaker::build(Fake::rng($seed)));'), 'ignored French Faker clocks'),
        ('unsafe-SIREN-TypeError-input-trace', SIREN, replace('public static function parse(#[\\SensitiveParameter] string $value)', 'public static function parse(string $value)'), 'French TypeError'),
        ('unsafe-SIREN-TypeError-seed-trace', SIREN, replace('public static function fake(#[\\SensitiveParameter] ?int $seed = null,', 'public static function fake(?int $seed = null,'), 'French TypeError'),
        ('unsafe-SIRET-TypeError-input-trace', SIRET, replace('public static function parse(#[\\SensitiveParameter] string $value)', 'public static function parse(string $value)'), 'French TypeError'),
        ('unsafe-SIRET-TypeError-seed-trace', SIRET, replace('public static function fake(#[\\SensitiveParameter] ?int $seed = null,', 'public static function fake(?int $seed = null,'), 'French TypeError'),
        ('raw-SIREN-mask', SIREN, replace('SirenFormat::Masked => Mask::window($this->value, 1, 7),', 'SirenFormat::Masked => $this->value,'), 'native masks'),
        ('raw-SIRET-mask', SIRET, replace('SiretFormat::Masked => Mask::window($this->value, 1, 12),', 'SiretFormat::Masked => $this->value,'), 'native masks'),
    ]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--package', required=True, type=Path)
    parser.add_argument('--php', required=True)
    parser.add_argument('--output', required=True, type=Path)
    args = parser.parse_args()
    package, output = args.package.resolve(), args.output.resolve()
    assert package.is_dir() and not (package / '.git').exists(), 'Refusing a Git working tree'
    assert (package / 'vendor/autoload.php').is_file()
    output.mkdir(parents=True, exist_ok=False)
    names = ['Stdnum\\FR\\Siren', 'Stdnum\\FR\\Siret', 'Stdnum\\FR\\Internal\\SirenFaker',
             'Stdnum\\FR\\Internal\\SiretFaker', 'Stdnum\\FR\\Internal\\SiretChecksum',
             'Stdnum\\Algorithm\\Luhn', 'Stdnum\\Support\\Fake', 'Stdnum\\Support\\Random']
    code = 'require "vendor/autoload.php"; $paths=[]; foreach(json_decode($argv[1],true)as$c)$paths[$c]=realpath((new ReflectionClass($c))->getFileName());echo json_encode([PHP_VERSION,$paths]);'
    proof = subprocess.run([args.php, '-r', code, json.dumps(names)], cwd=package, capture_output=True)
    assert proof.returncode == 0 and not proof.stderr, proof.stderr
    runtime, paths = json.loads(proof.stdout)
    assert len(paths) == len(names) and all(Path(path).is_relative_to(package / 'src') for path in paths.values())
    (output / 'own-source.json').write_text(json.dumps({'php': runtime, 'paths': paths}, indent=2) + '\n')
    files = []
    for name, body in [('PhysicalFaultProbeTest.php', PROBE), ('LocalDrawProbeTest.php', DRAW_PROBE)]:
        target = package / 'tests/FR/SirenSiret' / name
        assert not target.exists()
        target.write_text(body)
        files.append(target)

    def run(label, pattern=None, draws=False):
        target = files[1 if draws else 0]
        log, junit = output / (label + '.log'), output / (label + '.xml')
        command = [args.php, 'vendor/bin/pest', str(target.relative_to(package)), '--parallel', '--processes=28', '--colors=never', '--log-junit=' + str(junit)]
        if pattern:
            command.append('--filter=' + pattern)
        random = package / RANDOM
        before = random.read_bytes()
        try:
            if draws:
                instrumented = instrument_draws(before)
                random.write_bytes(instrumented)
                assert random.read_bytes() == instrumented and instrumented != before
            with log.open('wb') as stream:
                child = subprocess.run(command, cwd=package, stdout=stream, stderr=subprocess.STDOUT, timeout=180)
        finally:
            if draws:
                random.write_bytes(before)
                assert random.read_bytes() == before
        assert junit.is_file(), ('No real JUnit', label, child.returncode)
        cases = ET.parse(junit).getroot().findall('.//testcase')
        result = dict(exit=child.returncode, tests=len(cases), assertions=sum(int(x.get('assertions', 0)) for x in cases),
                      failures=sum(len(x.findall('failure')) for x in cases), errors=sum(len(x.findall('error')) for x in cases), skipped=sum(len(x.findall('skipped')) for x in cases))
        assert result['tests'] > 0 and result['assertions'] > 0 and result['errors'] == result['skipped'] == 0, ('Bootstrap/error/empty results do not qualify', label, result)
        if draws:
            result['draw_instrument'] = {'before_sha256': sha(before), 'applied_sha256': sha(instrumented), 'exact_restored': True}
        return result

    results = []
    for draws in [False, True]:
        result = run('baseline-' + ('draws' if draws else 'native'), draws=draws)
        assert result['exit'] == result['failures'] == 0, result
    for label, name, change, pattern in faults():
        target = package / name
        before = target.read_bytes()
        damaged = change(before)
        assert before != damaged
        try:
            target.write_bytes(damaged)
            assert target.read_bytes() == damaged
            red = run(label + '-red', None if pattern == '@draws' else pattern, draws=pattern == '@draws')
            assert red['exit'] != 0 and red['failures'] > 0, ('Fault survived', label, red)
        finally:
            target.write_bytes(before)
            assert target.read_bytes() == before
        green = run(label + '-restored', None if pattern == '@draws' else pattern, draws=pattern == '@draws')
        assert green['exit'] == green['failures'] == 0, (label, green)
        results.append({'name': label, 'file': name, 'before_sha256': sha(before), 'applied_sha256': sha(damaged),
                        'read_back': True, 'red': red, 'exact_restored': True, 'green': green})
        (output / 'progress.json').write_text(json.dumps(results, indent=2) + '\n')
    for draws in [False, True]:
        green = run('final-' + ('draws' if draws else 'native'), draws=draws)
        assert green['exit'] == green['failures'] == 0, green
    result = {'php': runtime, 'faults': results, 'physical_source_paths': paths, 'all_exact_restored': True}
    (output / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({'php': runtime, 'faults': len(results), 'behavioral_assertion_failures': sum(r['red']['failures'] for r in results), 'errors': 0, 'skipped': 0, 'exact_restored': True}))


if __name__ == '__main__':
    main()
