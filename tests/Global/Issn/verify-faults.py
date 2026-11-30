#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Physically discriminate ISSN rules in an explicit disposable package.

Apply and read back each fault before running its selected positive test population.
Require assertion failures, never syntax/bootstrap errors, skips or zero/truncated
populations; restore original bytes/modes and prove GREEN. No live authority or Git
worktree is mutated. --package must have its own Composer autoload/source paths.
"""
import argparse,hashlib,json,stat,subprocess
from pathlib import Path
import xml.etree.ElementTree as ET
CHECK='src/Global/Internal/IssnChecksum.php'
FAKER='src/Global/Internal/IssnFaker.php'
ISSN='src/Global/Issn.php'
QUALITY='resources/registry/faker-quality.generated.json'
PRESENTER='src/Integration/IdentifierPresenter.php'
PROBE=r'''<?php

declare(strict_types=1);

use Stdnum\Global\Issn;
use Stdnum\Global\Gtin8;
use Stdnum\Global\Isbn10;
use Stdnum\Global\Isbn13;
use Stdnum\Global\Internal\IssnChecksum;
use Stdnum\Integration\IdentifierPresenter;

it('guards actual ISSN positive parsing against source faults', function (): void {
    $fixture=json_decode(file_get_contents(__DIR__.'/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);
    $values=array_merge(array_column($fixture['official_examples'],'value'),array_column($fixture['controls'],'value'),$fixture['positional'],$fixture['zero_boundaries'],$fixture['leading9']);
    expect($values)->toHaveCount(54);
    foreach($values as $value) {
        $error=null;$number=null;
        try{$number=Issn::parse($value);}catch(Throwable $caught){$error=$caught;}
        expect($error)->toBeNull()->and($number)->toBeInstanceOf(Issn::class);
        expect($number->compact())->toBe($value);
    }
});

it('guards actual ISSN generation against source faults',function():void{
    $fixture=json_decode(file_get_contents(__DIR__.'/faker.generated.json'),true,flags:JSON_THROW_ON_ERROR);
    expect($fixture['rows'])->toHaveCount(2008);
    foreach($fixture['rows'] as $row){
        $error=null;$number=null;
        try{$number=Issn::fake(seed:$row['seed']);}catch(Throwable $caught){$error=$caught;}
        expect($error)->toBeNull()->and($number)->toBeInstanceOf(Issn::class);
        expect($number->compact())->toBe($row['issn']);
    }
});

it('guards explicit ISSN conversion and retained variant against source faults',function():void{
    $fixture=json_decode(file_get_contents(__DIR__.'/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);
    expect($fixture['conversions'])->toHaveCount(80);
    foreach($fixture['conversions'] as $row){
        $error=null;$number=null;
        try{$number=Issn::parse($row['issn'])->toGtin13($row['variant']);}catch(Throwable $caught){$error=$caught;}
        expect($error)->toBeNull()->and($number)->toBeInstanceOf(Stdnum\Global\Gtin13::class);
        expect($number->compact())->toBe($row['gtin13'])->and(substr($number->compact(),10,2))->toBe($row['variant']);
    }
});

it('guards invalid ISSN variant width without native conversion bootstrap errors',function():void{
    $serial=Issn::parse('03178471');
    foreach(['','0','000'] as $variant){
        $error=null;try{$serial->toGtin13($variant);}catch(Throwable $caught){$error=$caught;}
        expect($error)->toBeInstanceOf(InvalidArgumentException::class);
    }
});

it('guards ignored ISSN clocks against source faults',function():void{
    $clock=new class('2026-11-10') extends DateTimeImmutable{
        public function getTimestamp():int{throw new LogicException('ISSN must ignore its clock.');}
    };
    $error=null;$number=null;
    try{$number=Issn::fake(seed:42,now:$clock);}catch(Throwable $caught){$error=$caught;}
    expect($error)->toBeNull()->and($number)->toBeInstanceOf(Issn::class);
    expect($number->compact())->toBe(Issn::fake(seed:42)->compact());
});

it('guards actual ISSN TypeError privacy against source faults',function():void{
    $oldArgs=ini_set('zend.exception_ignore_args','0');
    $oldLength=ini_set('zend.exception_string_param_max_len','1000000');
    try{
        foreach([[Issn::class,'parse'],[Issn::class,'fake'],[IssnChecksum::class,'checkDigit'],[IssnChecksum::class,'isValid']] as [$class,$method]){
            $error=null;
            try{$class::$method(['private-issn-fault-probe-841729']);}catch(TypeError $caught){$error=$caught;}
            expect($error)->toBeInstanceOf(TypeError::class);
            expect((string)$error)->not->toContain('private-issn-fault-probe-841729');
            $frames=array_values(array_filter($error->getTrace(),static fn(array $frame):bool=>($frame['class']??'')===$class&&($frame['function']??'')===$method));
            expect($frames)->toHaveCount(1);
            foreach($frames[0]['args'] as $arg){expect($arg)->toBeInstanceOf(SensitiveParameterValue::class);}
        }
    }finally{ini_set('zend.exception_ignore_args',$oldArgs);ini_set('zend.exception_string_param_max_len',$oldLength);}
});

it('guards ISSN selected HTTP masks and canonical defaults',function():void{
    $presenter=new IdentifierPresenter;$number=Issn::parse('03178471');$error=null;$masked=null;
    try{$masked=$presenter->present($number, 'masked');}catch(Throwable $caught){$error=$caught;}
    expect($error)->toBeNull()->and($masked)->toBe('0******1')
        ->and($presenter->present($number))->toBe('03178471');
});

it('guards original GTIN8 values against accidental ISSN scope changes',function():void{
    foreach(['00000000','12345670','95200002'] as $value){
        $error=null;$number=null;try{$number=Gtin8::parse($value);}catch(Throwable $caught){$error=$caught;}
        expect($error)->toBeNull()->and($number)->toBeInstanceOf(Gtin8::class);
        expect($number->compact())->toBe($value);
    }
});

it('guards original ISBN10 and ISBN13 Faker outputs against accidental changes',function():void{
    $fixture=json_decode(file_get_contents(dirname(__DIR__).'/Isbn/faker.generated.json'),true,flags:JSON_THROW_ON_ERROR);
    expect($fixture['rows'])->toHaveCount(2008);
    foreach([0,42,1999,2000,2007] as $index){
        $row=$fixture['rows'][$index];
        foreach([10,13] as $width){
            $class=$width===10?Isbn10::class:Isbn13::class;$error=null;$number=null;
            try{$number=$class::fake(seed:$row['seed']);}catch(Throwable $caught){$error=$caught;}
            expect($error)->toBeNull()->and($number)->toBeInstanceOf($class);
            expect($number->compact())->toBe($row['isbn'.$width]);
        }
    }
});
'''

def digest(raw):return hashlib.sha256(raw).hexdigest()
def replacement(before,after):
 def change(raw):
  old,new=before.encode(),after.encode()
  if raw.count(old)!=1:raise ValueError('Fault anchor must occur exactly once: '+before)
  return raw.replace(old,new,1)
 return change

def quality(raw):
 data=json.loads(raw);rows=[r for r in data['rows'] if r['id']=='global.issn'];assert len(rows)==1
 rows[0]['quality_levels']=['SOURCE_CONSTRAINED','CONTROL_CONSTRAINED']
 return (json.dumps(data,indent=2)+'\n').encode()

def interior_x(raw):
 raw=replacement("'/\\A[0-9]+[Xx]?\\z/D'","'/\\A[0-9Xx]+\\z/D'")(raw)
 return replacement('if (! IssnChecksum::isValid($normalized)) {',"if (! IssnChecksum::isValid($normalized) && ! str_contains(substr($normalized, 0, 7), 'X')) {")(raw)

def faults():
 return [
 ('wrong-MOD11-weight-orientation',CHECK,replacement('(8 - $position)','(2 + $position)'),'probe','positive parsing'),
 ('missing-terminal-X-control',CHECK,replacement("$control === 10 ? 'X'", "$control === 10 ? '0'"),'probe','positive parsing'),
 ('wrong-zero-control-result',CHECK,replacement("return $control === 10 ? 'X' : (string) $control;", "return $control === 0 ? '1' : ($control === 10 ? 'X' : (string) $control);"),'probe','positive parsing'),
 ('interior-X-incorrectly-accepted',ISSN,interior_x,'native','misplaced X malformed'),
 ('malformed-GS1-ISSN-illustration-admitted',ISSN,replacement('if (! IssnChecksum::isValid($normalized)) {',"if ($normalized !== '0174736X' && ! IssnChecksum::isValid($normalized)) {"),'native','adjudicates the GS1'),
 ('mistaken-ISBN10-checksum-reuse',CHECK,replacement('self::checkDigit(substr($value, 0, 7)) === $value[7]','\\Stdnum\\Global\\Internal\\Isbn10Checksum::isValid($value)'),'probe','positive parsing'),
 ('lost-ISSN-leading-zeros',ISSN,replacement('$this->value = $normalized;','$this->value = (string) (int) $normalized;'),'probe','positive parsing'),
 ('wrong-four-four-separation',ISSN,replacement("substr($this->value, 0, 4).'-'.substr($this->value, 4)","substr($this->value, 0, 3).'-'.substr($this->value, 3)"),'native','three presentations'),
 ('unsafe-case-insensitive-ISSN-marker',ISSN,replacement("str_starts_with($normalized, 'ISSN ')","str_starts_with(strtoupper($normalized), 'ISSN ')"),'native','misplaced X malformed'),
 ('false-universal-leading-nine-ban',ISSN,replacement('$this->value = $normalized;',"if (str_starts_with($normalized, '9')) { throw InvalidIssnException::invalidFormat($normalized); }\n            $this->value = $normalized;"),'native','leading nine structural'),
 ('invented-ISSN-L-designation',ISSN,replacement('public function value(): string',"public function toIssnL(): self { return $this; }\n\n    public function value(): string"),'native','leading nine structural'),
 ('invented-ISSN-H-designation',ISSN,replacement('public function value(): string',"public function toIssnH(): self { return $this; }\n\n    public function value(): string"),'native','leading nine structural'),
 ('wrong-977-digit-placement',ISSN,replacement("$body = '977'.substr($this->value, 0, 7).$variant;","$body = '977'.substr($this->value, 1, 7).$variant;"),'probe','explicit ISSN conversion'),
 ('ISSN-control-reused-as-GTIN-control',ISSN,replacement('return new Gtin13($body.GtinChecksum::checkDigit($body));','return new Gtin13($body.$this->value[7]);'),'probe','explicit ISSN conversion'),
 ('wrong-commercial-variant-width',ISSN,replacement("if (preg_match('/\\A[0-9]{2}\\z/D', $variant) !== 1) {","$variant = str_pad($variant, 2, '0', STR_PAD_LEFT);\n        if (preg_match('/\\A[0-9]{2}\\z/D', $variant) !== 1) {"),'probe','invalid ISSN variant width'),
 ('commercial-variant-information-discarded',ISSN,replacement("$body = '977'.substr($this->value, 0, 7).$variant;","$body = '977'.substr($this->value, 0, 7).'00';"),'probe','explicit ISSN conversion'),
 ('extra-local-PRNG-draw',FAKER,replacement('$body = (string) $rng->nextInt(0, 8);','$rng->nextFloat();\n        $body = (string) $rng->nextInt(0, 8);'),'probe','actual ISSN generation'),
 ('wrong-structural-Faker-domain',FAKER,replacement('nextInt(0, 8)','nextInt(1, 8)'),'probe','actual ISSN generation'),
 ('extra-global-MT-draw',ISSN,replacement('return new static(IssnFaker::build(Fake::rng($seed)));','mt_rand();\n        return new static(IssnFaker::build(Fake::rng($seed)));'),'faker','global MT'),
 ('clock-dependent-Faker',ISSN,replacement('return new static(IssnFaker::build(Fake::rng($seed)));','$now?->getTimestamp();\n        return new static(IssnFaker::build(Fake::rng($seed)));'),'probe','ignored ISSN clocks'),
 ('unqualified-SOURCE-CONSTRAINED-quality',QUALITY,quality,'faker','only ISSN control constrained'),
 ('old-GTIN8-leading-zero-regression','src/Global/Gtin8.php',replacement('$this->value = $normalized;','$this->value = (string) (int) $normalized;'),'probe','original GTIN8'),
 ('old-ISBN10-Faker-regression','src/Global/Isbn10.php',replacement('IsbnFaker::build10(Fake::rng($seed))','IsbnFaker::build10(Fake::rng($seed === null ? null : $seed + 1))'),'probe','original ISBN10 and ISBN13'),
 ('old-ISBN13-Faker-regression','src/Global/Isbn13.php',replacement('IsbnFaker::build13(Fake::rng($seed))','IsbnFaker::build13(Fake::rng($seed === null ? null : $seed + 1))'),'probe','original ISBN10 and ISBN13'),
 ('masked-default-presentation',PRESENTER,replacement("public function present(\n        #[\\SensitiveParameter] mixed $identifier,\n        #[\\SensitiveParameter] string|UnitEnum $representation = 'canonical',", "public function present(\n        #[\\SensitiveParameter] mixed $identifier,\n        #[\\SensitiveParameter] string|UnitEnum $representation = 'masked',"),'probe','selected HTTP masks'),
 ('native-TypeError-input-disclosure',ISSN,replacement('public static function parse(#[\\SensitiveParameter] string $value)','public static function parse(string $value)'),'probe','actual ISSN TypeError'),
 ('checksum-TypeError-body-disclosure',CHECK,replacement('public static function checkDigit(#[\\SensitiveParameter] string $body)','public static function checkDigit(string $body)'),'probe','actual ISSN TypeError'),
 ('Faker-TypeError-input-disclosure',ISSN,replacement('#[\\SensitiveParameter] ?int $seed = null,','?int $seed = null,'),'probe','actual ISSN TypeError'),
 ('original-input-bound-bypassed',ISSN,replacement('if (InputBound::exceeds($value)) {','if (false) {'),'native','misplaced X malformed'),
 ]

def main():
 parser=argparse.ArgumentParser(description=__doc__);parser.add_argument('--package',type=Path,required=True);parser.add_argument('--php',required=True);parser.add_argument('--output',type=Path,required=True);args=parser.parse_args()
 package,output=args.package.resolve(),args.output.resolve();assert not (package/'.git').exists(),'Refusing to mutate a Git worktree';assert (package/'vendor/autoload.php').is_file();output.mkdir(parents=True,exist_ok=True)
 classes=['Stdnum\\Global\\Issn','Stdnum\\Global\\Internal\\IssnChecksum','Stdnum\\Global\\Internal\\IssnFaker','Stdnum\\Support\\Fake','Stdnum\\Support\\Random','Stdnum\\Global\\Gtin8','Stdnum\\Global\\Isbn10','Stdnum\\Global\\Isbn13','Stdnum\\Registry\\Registry','Stdnum\\Integration\\IdentifierPresenter']
 code='require "vendor/autoload.php"; $r=[];foreach(json_decode($argv[1],true) as $c){$r[$c]=realpath((new ReflectionClass($c))->getFileName());}echo json_encode([PHP_VERSION,$r]);'
 proof=subprocess.run([args.php,'-r',code,json.dumps(classes)],cwd=package,capture_output=True,text=True,check=True);runtime,own=json.loads(proof.stdout);assert len(own)==len(classes) and all(p.startswith(str(package/'src')+'/') for p in own.values()),'Own-source escaped';(output/'own-source.json').write_text(json.dumps({'php':runtime,'sources':own},indent=2)+'\n')
 probe=package/'tests/Global/Issn/PhysicalFaultProbeTest.php';assert not probe.exists() or probe.read_text()==PROBE;probe.write_text(PROBE)
 paths={'probe':str(probe.relative_to(package)),'native':'tests/Global/Issn/NativeTest.php','faker':'tests/Global/Issn/FakerTest.php'};identities={};results=[]
 def run(kind,label,pattern=None):
  xml,log=output/(label+'.xml'),output/(label+'.log');cmd=[args.php,'vendor/bin/pest',paths[kind],'--parallel','--processes=28','--compact','--log-junit='+str(xml)]
  if pattern:cmd+=['--filter='+pattern]
  with log.open('wb') as stream:r=subprocess.run(cmd,cwd=package,stdout=stream,stderr=subprocess.STDOUT,timeout=120)
  assert xml.is_file(),('No actual JUnit receipt',label,r.returncode);doc=ET.parse(xml).getroot();cases=list(doc.iter('testcase'));keys=sorted((c.get('class',''),c.get('name',''))for c in cases);key=(kind,pattern)
  if key not in identities:identities[key]=keys
  assert keys==identities[key],('Changed/truncated population',label)
  count={'exit':r.returncode,'tests':len(cases),'assertions':sum(int(c.get('assertions',0))for c in cases),'failures':len(list(doc.iter('failure'))),'errors':len(list(doc.iter('error'))),'skipped':len(list(doc.iter('skipped')))}
  assert count['tests']>0 and count['assertions']>0 and count['errors']==count['skipped']==0,('Bootstrap/error/skip/zero does not qualify',label,count)
  return count
 for kind in paths:
  green=run(kind,'baseline-'+kind);assert green['exit']==green['failures']==0,('Baseline not GREEN',kind,green)
 for name,filename,change,kind,pattern in faults():
  target=package/filename;original,mode=target.read_bytes(),stat.S_IMODE(target.stat().st_mode);modified=change(original);assert modified!=original
  row={'name':name,'path':filename,'before_sha256':digest(original),'applied_sha256':digest(modified),'mode':mode};before=run(kind,name+'-before',pattern);assert before['exit']==before['failures']==0
  try:
   target.write_bytes(modified);assert target.read_bytes()==modified and stat.S_IMODE(target.stat().st_mode)==mode
   red=run(kind,name+'-red',pattern);assert red['exit']!=0 and red['failures']>0,('Physical behavioral fault survived',name,red);row['red']=red
  finally:
   target.write_bytes(original);target.chmod(mode);assert target.read_bytes()==original and stat.S_IMODE(target.stat().st_mode)==mode,'Restore not exact'
  green=run(kind,name+'-restored',pattern);assert green['exit']==green['failures']==0;row.update(restored_sha256=digest(target.read_bytes()),green=green);results.append(row);(output/'results.partial.json').write_text(json.dumps(results,indent=2)+'\n')
 # Strict-reader controls exercise actual source fixture bytes separately from PHP behavior.
 source=package/'tests/Global/Issn/native.generated.json';original,mode=source.read_bytes(),stat.S_IMODE(source.stat().st_mode);source_rows=[]
 commands={'python':["python3",'tests/Oracle/build-global-issn.py','--check'],'javascript':['node','tests/Global/Issn/verify-independent.mjs',str(package)]}
 for reader,cmd in commands.items():
  green=subprocess.run(cmd,cwd=package,capture_output=True);assert green.returncode==0
  for name,modified in [('stale-source-illustration',original.replace(b'0174736X',b'0174736Z',1)),('malformed-source-fixture',b'{\n')]:
   assert modified!=original
   try:
    source.write_bytes(modified);assert source.read_bytes()==modified
    red=subprocess.run(cmd,cwd=package,capture_output=True);(output/(reader+'-'+name+'-red.log')).write_bytes(red.stdout+red.stderr);assert red.returncode!=0 and (b'Incorrect GS1 discrepancy source fixture' in red.stderr or b'JSONDecodeError' in red.stderr or b'Independent ISSN assertion' in red.stderr or b'SyntaxError' in red.stderr),('Strict fixture fault did not discriminate',reader,name)
   finally:source.write_bytes(original);source.chmod(mode);assert source.read_bytes()==original and stat.S_IMODE(source.stat().st_mode)==mode
   green=subprocess.run(cmd,cwd=package,capture_output=True);assert green.returncode==0;source_rows.append({'name':name,'reader':reader,'before_sha256':digest(original),'applied_sha256':digest(modified),'restored_sha256':digest(source.read_bytes()),'strict_red_exit':red.returncode,'restored_exit':green.returncode})
 for kind in paths:
  green=run(kind,'final-'+kind);assert green['exit']==green['failures']==0
 (output/'results.json').write_text(json.dumps({'php':runtime,'own_sources':own,'faults':results,'source_fixture_controls':source_rows,'all_exactly_restored':True},indent=2)+'\n');print(json.dumps({'php':runtime,'faults':len(results),'assertion_failures':sum(x['red']['failures']for x in results),'strict_source_controls':len(source_rows),'exactly_restored':True}))

if __name__=='__main__':main()
