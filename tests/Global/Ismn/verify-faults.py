#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Apply/read back ISMN faults in an explicitly disposable own-source package.
Require positive assertions, identical test identities and no errors/skips; restore
exact bytes/modes and prove GREEN after each fault. Never changes a Git checkout.
"""
import argparse,hashlib,json,stat,subprocess
from pathlib import Path
import xml.etree.ElementTree as ET
ISMN='src/Global/Ismn.php';STRUCT='src/Global/Internal/IsmnStructure.php';FAKER='src/Global/Internal/IsmnFaker.php';CHECK='src/Global/Internal/GtinChecksum.php'
PROBE=r'''<?php
declare(strict_types=1);
use Stdnum\Global\Ismn;
use Stdnum\Global\Gtin13;
use Stdnum\Global\Isbn13;
use Stdnum\Global\Issn;
use Stdnum\Global\Internal\IsmnStructure;
use Stdnum\Global\Internal\IsmnFaker;
use Stdnum\Global\IsmnFormat;
it('physically guards positive modern and legacy ISMN formation',function():void{
 $data=json_decode(file_get_contents(__DIR__.'/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);
 $values=array_merge(array_column($data['official_examples'],'value'),array_column($data['controls'],'value'),array_column($data['boundaries'],'value'),$data['positional'],$data['zero_boundaries']);expect($values)->toHaveCount(76);
 foreach($values as $raw){foreach([$raw,'M'.substr($raw,4)] as $input){$error=null;$number=null;try{$number=Ismn::parse($input);}catch(Throwable $e){$error=$e;}expect($error)->toBeNull()->and($number)->toBeInstanceOf(Ismn::class);expect($number->compact())->toBe($raw);}}
});
it('physically guards ISMN separated and legacy presentations',function():void{
 $data=json_decode(file_get_contents(__DIR__.'/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);
 foreach($data['boundaries'] as $row){$error=null;$number=null;try{$number=Ismn::parse($row['separated']);}catch(Throwable $e){$error=$e;}expect($error)->toBeNull()->and($number)->toBeInstanceOf(Ismn::class);expect($number->format(IsmnFormat::Separated))->toBe($row['separated'])->and($number->format(IsmnFormat::Legacy))->toBe($row['legacy']);}
});
it('physically guards ISMN conversion identity',function():void{
 foreach(['9790230671187','9790345246805','9790260000438','9790692006282'] as $raw){$error=null;$result=null;try{$result=Ismn::parse($raw)->toGtin13();}catch(Throwable $e){$error=$e;}expect($error)->toBeNull()->and($result)->toBeInstanceOf(Gtin13::class);expect($result->compact())->toBe($raw);}
});
it('physically guards independent ISMN generation',function():void{
 $data=json_decode(file_get_contents(__DIR__.'/faker.generated.json'),true,flags:JSON_THROW_ON_ERROR);expect($data['rows'])->toHaveCount(2008);
 foreach($data['rows'] as $row){$error=null;$number=null;try{$number=Ismn::fake(seed:$row['seed']);}catch(Throwable $e){$error=$e;}expect($error)->toBeNull()->and($number)->toBeInstanceOf(Ismn::class);expect($number->compact())->toBe($row['ismn']);}
});
it('physically guards ignored ISMN clocks',function():void{
 $clock=new class('2026-11-10') extends DateTimeImmutable{public function getTimestamp():int{throw new LogicException('Clock must not be inspected');}};
 $error=null;$value=null;try{$value=Ismn::fake(seed:42,now:$clock);}catch(Throwable $e){$error=$e;}expect($error)->toBeNull()->and($value)->toBeInstanceOf(Ismn::class);expect($value->compact())->toBe(Ismn::fake(seed:42)->compact());
});
it('physically guards ISMN actual TypeError privacy',function():void{
 $old=ini_set('zend.exception_ignore_args','0');$len=ini_set('zend.exception_string_param_max_len','1000000');
 try{foreach([[Ismn::class,'parse'],[Ismn::class,'fake'],[IsmnStructure::class,'normalize'],[IsmnStructure::class,'registrantLength'],[IsmnFaker::class,'build']] as [$class,$method]){$error=null;try{$class::$method(['ismn-private-fault-728153']);}catch(TypeError $e){$error=$e;}expect($error)->toBeInstanceOf(TypeError::class)->and((string)$error)->not->toContain('ismn-private-fault-728153');$frames=array_values(array_filter($error->getTrace(),static fn(array $f):bool=>($f['class']??'')===$class));expect($frames)->toHaveCount(1);foreach($frames[0]['args'] as $arg){expect($arg)->toBeInstanceOf(SensitiveParameterValue::class);}}}finally{ini_set('zend.exception_ignore_args',$old);ini_set('zend.exception_string_param_max_len',$len);}
});
it('physically guards old ISBN13 and GTIN13 scope',function():void{
 foreach(['9790000000001','9790230671187','9790345246805'] as $raw){expect(Isbn13::check($raw))->toBe(Stdnum\GenericInvalidReason::InvalidComponent)->and(Gtin13::check($raw))->toBeNull();}
});
it('physically guards old ISSN seeded outputs',function():void{
 $data=json_decode(file_get_contents(dirname(__DIR__).'/Issn/faker.generated.json'),true,flags:JSON_THROW_ON_ERROR);expect($data['rows'])->toHaveCount(2008);
 foreach([0,42,1999,2000,2007] as $i){$row=$data['rows'][$i];$error=null;$value=null;try{$value=Issn::fake(seed:$row['seed']);}catch(Throwable $e){$error=$e;}expect($error)->toBeNull()->and($value)->toBeInstanceOf(Issn::class);expect($value->compact())->toBe($row['issn']);}
});
'''
def replace(before,after):
 def transform(raw):
  assert raw.count(before.encode())==1,'Nonunique fault anchor:'+before
  return raw.replace(before.encode(),after.encode(),1)
 return transform

def quality(raw):
 data=json.loads(raw);rows=[r for r in data['rows'] if r['id']=='global.ismn'];assert len(rows)==1;rows[0]['quality_levels']=['CONTROL_CONSTRAINED'];return (json.dumps(data,indent=2)+'\n').encode()

def faults():
 return [
 ('wrong-modern-prefix',ISMN,replace("! str_starts_with($normalized, '9790')","! str_starts_with($normalized, '9780')"),'probe','positive modern'),
 ('legacy-M-treated-as-zero',STRUCT,replace("$legacy ? '9790'.substr($normalized, 1)","$legacy ? '9790'.substr($normalized, 1, 8).((string) (((int) $normalized[9] + 9) % 10))"),'probe','positive modern'),
 ('wrong-GS1-weight-parity',CHECK,replace('$weight = 3;','$weight = 1;'),'probe','positive modern'),
 ('checksum-ignored',ISMN,replace('if (! GtinChecksum::isValid($normalized)) {','if (false) {'),'native','checks all ten'),
 ('all-zero-body-ban',ISMN,replace('$this->value = $normalized;',"if (substr($normalized,4,8)==='00000000') {throw InvalidIsmnException::invalidComponent($normalized);}\n            $this->value = $normalized;"),'probe','positive modern'),
 ('fixed-four-digit-grouping',STRUCT,replace("'0' => 3,","'0' => 4,"),'probe','separated and legacy'),
 ('wrong-range-six-digit-grouping',STRUCT,replace("'7', '8' => 6,","'7', '8' => 5,"),'probe','separated and legacy'),
 ('component-width-check-removed',STRUCT,replace('strlen($registrant) + strlen($item) !== 8 || strlen($registrant) !== self::registrantLength($canonical)','false'),'native','adjudicates inconsistent'),
 ('lowercase-marker-folded',STRUCT,replace("str_starts_with($normalized, 'ISMN ')","str_starts_with(strtoupper($normalized), 'ISMN ')"),'native','refuses malformed'),
 ('lowercase-M-folded',STRUCT,replace('$normalized = trim($value,', '$normalized = trim(strtoupper($value),'),'native','refuses malformed'),
 ('original-bound-bypassed',ISMN,replace('if (InputBound::exceeds($value)) {','if (false) {'),'native','refuses malformed'),
 ('canonical-zero-stripping',ISMN,replace('$this->value = $normalized;',"$this->value = '9790'.ltrim(substr($normalized,4),'0');"),'probe','positive modern'),
 ('legacy-incorrect-body-offset',ISMN,replace("IsmnFormat::Legacy => 'M'.substr($this->value, 4)","IsmnFormat::Legacy => 'M'.substr($this->value, 3)"),'probe','separated and legacy'),
 ('wrong-conversion-control',ISMN,replace('return new Gtin13($this->value);',"return new Gtin13(substr($this->value,0,12).((int)$this->value[12]+1)%10);"),'probe','conversion identity'),
 ('ISBN-style-conversion-prefix',ISMN,replace('return new Gtin13($this->value);',"$body='978'.substr($this->value,3,9); return new Gtin13($body.GtinChecksum::checkDigit($body));"),'probe','conversion identity'),
 ('incorrect-native-mask',ISMN,replace('Mask::window($this->value, 1, 11)','$this->value'),'native','one immutable'),
 ('wrong-Faker-body-prefix',FAKER,replace("$body = '97903';","$body = '97904';"),'probe','independent ISMN generation'),
 ('extra-local-draw',FAKER,replace("$body = '97903';","$rng->nextFloat(); $body = '97903';"),'probe','independent ISMN generation'),
 ('extra-global-draw',ISMN,replace('return new static(IsmnFaker::build(Fake::rng($seed)));','mt_rand(); return new static(IsmnFaker::build(Fake::rng($seed)));'),'faker','global MT'),
 ('clock-inspected',ISMN,replace('return new static(IsmnFaker::build(Fake::rng($seed)));','$now?->getTimestamp(); return new static(IsmnFaker::build(Fake::rng($seed)));'),'probe','ignored ISMN clocks'),
 ('wrong-quality-grade','resources/registry/faker-quality.generated.json',quality,'faker','source and control constrained'),
 ('native-TypeError-disclosure',ISMN,replace('public static function parse(#[\\SensitiveParameter] string $value)','public static function parse(string $value)'),'probe','actual TypeError'),
 ('helper-TypeError-disclosure',STRUCT,replace('public static function normalize(#[\\SensitiveParameter] string $value)','public static function normalize(string $value)'),'probe','actual TypeError'),
 ('range-TypeError-disclosure',STRUCT,replace('public static function registrantLength(#[\\SensitiveParameter] string $value)','public static function registrantLength(string $value)'),'probe','actual TypeError'),
 ('Faker-TypeError-disclosure',ISMN,replace('#[\\SensitiveParameter] ?int $seed = null,','?int $seed = null,'),'probe','actual TypeError'),
 ('stream-TypeError-disclosure',FAKER,replace('public static function build(#[\\SensitiveParameter] Random $rng)','public static function build(Random $rng)'),'probe','actual TypeError'),
 ('old-ISBN13-accepts-ISMN','src/Global/Isbn13.php',replace("|| str_starts_with($normalized, '9790')","|| false"),'probe','old ISBN13 and GTIN13'),
 ('old-GTIN13-rejects-ISMN','src/Global/Gtin13.php',replace('if (! GtinChecksum::isValid($normalized)) {',"if (str_starts_with($normalized,'9790') || ! GtinChecksum::isValid($normalized)) {"),'probe','old ISBN13 and GTIN13'),
 ('old-ISSN-Faker-output-changed','src/Global/Issn.php',replace('IssnFaker::build(Fake::rng($seed))','IssnFaker::build(Fake::rng($seed === null ? null : $seed + 1))'),'probe','old ISSN seeded'),
 ]

def main():
 p=argparse.ArgumentParser();p.add_argument('--package',type=Path,required=True);p.add_argument('--php',required=True);p.add_argument('--output',type=Path,required=True);a=p.parse_args();root=a.package.resolve();out=a.output.resolve();out.mkdir(parents=True,exist_ok=True);assert not(root/'.git').exists(),'Refuse Gitworktree'
 classes=['Stdnum\\Global\\Ismn','Stdnum\\Global\\Internal\\IsmnStructure','Stdnum\\Global\\Internal\\IsmnFaker','Stdnum\\Global\\Internal\\GtinChecksum','Stdnum\\Global\\Issn','Stdnum\\Global\\Isbn13','Stdnum\\Global\\Gtin13','Stdnum\\Support\\Random','Stdnum\\Registry\\Registry']
 code='require "vendor/autoload.php";$r=[];foreach(json_decode($argv[1],true)as$c){$r[$c]=realpath((new ReflectionClass($c))->getFileName());}echo json_encode([PHP_VERSION,$r]);'
 r=subprocess.run([a.php,'-r',code,json.dumps(classes)],cwd=root,capture_output=True,text=True,check=True);runtime,own=json.loads(r.stdout);assert len(own)==len(classes)and all(v.startswith(str(root/'src')+'/')for v in own.values())
 (out/'own-source.json').write_text(json.dumps({'php':runtime,'sources':own},indent=2)+'\n')
 probe=root/'tests/Global/Ismn/PhysicalFaultProbeTest.php';probe.write_text(PROBE)
 paths={'probe':str(probe.relative_to(root)),'native':'tests/Global/Ismn/NativeTest.php','faker':'tests/Global/Ismn/FakerTest.php','all':'tests/Global/Ismn','oracle':'tests/Oracle/GlobalIsmnCorpusTest.php'};identities={};results=[]
 def run(kind,label,pattern=None):
  xml=out/(label+'.xml');cmd=[a.php,'vendor/bin/pest',paths[kind],'--parallel','--processes=28','--compact','--log-junit='+str(xml)]
  if pattern:cmd+=['--filter='+pattern]
  with(out/(label+'.log')).open('wb')as f:r=subprocess.run(cmd,cwd=root,stdout=f,stderr=subprocess.STDOUT,timeout=120)
  assert xml.is_file(),('MissingJUnit',label,r.returncode)
  doc=ET.parse(xml).getroot();cases=list(doc.iter('testcase'));keys=sorted((x.get('class',''),x.get('name',''))for x in cases);key=(kind,pattern)
  if key not in identities:identities[key]=keys
  assert identities[key]==keys,('Incompletepopulation',label)
  counts={'exit':r.returncode,'tests':len(cases),'assertions':sum(int(c.get('assertions',0))for c in cases),'failures':len(list(doc.iter('failure'))),'errors':len(list(doc.iter('error'))),'skipped':len(list(doc.iter('skipped')))}
  required=1 if pattern else {'all':26,'oracle':1,'probe':8,'native':9,'faker':8}[kind]
  assert counts['tests']==required,('Unexpected exact population',label,required,counts['tests'])
  assert counts['tests']>0 and counts['assertions']>0 and counts['errors']==counts['skipped']==0,('Invalidbehavioralevidence',label,counts)
  return counts
 for kind in ['all','oracle']:
  counts=run(kind,'baseline-'+kind);assert counts['exit']==counts['failures']==0,counts
 for name,file,change,kind,pattern in faults():
  path=root/file;original=path.read_bytes();mode=stat.S_IMODE(path.stat().st_mode);modified=change(original);assert modified!=original
  before=run(kind,name+'-before',pattern);assert before['exit']==before['failures']==0
  try:
   path.write_bytes(modified);assert path.read_bytes()==modified and stat.S_IMODE(path.stat().st_mode)==mode
   red=run(kind,name+'-red',pattern);assert red['exit']!=0 and red['failures']>0,('Faultsurvived',name,red)
  finally:path.write_bytes(original);path.chmod(mode);assert path.read_bytes()==original and stat.S_IMODE(path.stat().st_mode)==mode
  green=run(kind,name+'-restored',pattern);assert green['exit']==green['failures']==0
  results.append({'name':name,'path':file,'mode':mode,'before_sha256':hashlib.sha256(original).hexdigest(),'applied_sha256':hashlib.sha256(modified).hexdigest(),'restored_sha256':hashlib.sha256(path.read_bytes()).hexdigest(),'red':red,'green':green});(out/'partial.json').write_text(json.dumps(results,indent=2)+'\n')
 final={kind:run(kind,'final-'+kind)for kind in ['all','oracle']};assert all(c['exit']==c['failures']==0 for c in final.values())
 (out/'results.json').write_text(json.dumps({'php':runtime,'faults':results,'final':final,'own_sources':own,'all_exactly_restored':True},indent=2)+'\n');print(json.dumps({'php':runtime,'faults':len(results),'assertion_failures':sum(r['red']['failures']for r in results),'restored_green':True}))
if __name__=='__main__':main()
