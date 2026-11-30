#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Proportionate applied/read-back/exact-restored ORCID behavioral faults.

Source-only private copies use the complete Registry and explicit own loaders.
Only the independent checker's assertion marker counts as RED. Syntax/bootstrap,
missing-class and unexpected TypeError/LogicException crashes never count.
Every restoration reruns both full positive numeric/seed populations.
"""
import argparse
import concurrent.futures
import hashlib
import json
import shutil
import stat
import subprocess
from pathlib import Path

NATIVE='src/Global/Orcid.php'
STRUCT='src/Global/Internal/OrcidStructure.php'
CHECK='src/Global/Internal/IsniChecksum.php'
FAKER='src/Global/Internal/OrcidFaker.php'
QUALITY='resources/registry/faker-quality.json'


def sha(data): return hashlib.sha256(data).hexdigest()


def replace(old,new):
    def mutate(data):
        assert data.count(old.encode())==1,('Nonunique physical mutation target',old)
        return data.replace(old.encode(),new.encode(),1)
    return mutate


def grade(data):
    source=json.loads(data)
    row=next(row for row in source['rows'] if row['id']=='global.orcid')
    assert row['control_rules'][0]['evidence_grade']=='SOURCED'
    row['control_rules'][0]['evidence_grade']='CORROBORATED'
    return (json.dumps(source,ensure_ascii=False,indent=4)+'\n').encode()


def existence_capability(data):
    old=b'final readonly class Orcid implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable'
    new=old+b', \\Stdnum\\Verification\\ExistenceVerifiable'
    anchor=b'    public function value(): string'
    methods=b"    public function existenceCountryCode(): string { return 'ZZ'; }\n    public function existenceNationalNumber(): string { return $this->value; }\n\n"
    assert data.count(old)==data.count(anchor)==1
    return data.replace(old,new,1).replace(anchor,methods+anchor,1)


def faults():
    envelope="        if (str_starts_with($normalized, 'https://orcid.org/')) {"
    return [
        ('wrong-mod11-doubling','native',CHECK,replace(']) * 2) % 11',']) * 3) % 11')),
        ('final-X-becomes-zero','native',CHECK,replace("$control === 10 ? 'X'","$control === 10 ? '0'")),
        ('misplaced-X-accepted','native',STRUCT,replace(envelope,"        if (strlen($normalized) === 16 && str_contains(substr($normalized, 0, 15), 'X')) { $normalized = substr_replace($normalized, '0', strpos($normalized, 'X'), 1); }\n"+envelope)),
        ('lost-significant-leading-zeros','native',STRUCT,replace("return strtr($normalized, ['x' => 'X']);","return ltrim(strtr($normalized, ['x' => 'X']), '0');")),
        ('wrong-URI-prefix-offset','native',STRUCT,replace('substr($normalized, 18)','substr($normalized, 19)')),
        ('foreign-host-accepted','native',STRUCT,replace(envelope,"        $normalized = str_replace('https://evil.example/', 'https://orcid.org/', $normalized);\n"+envelope)),
        ('sandbox-production-conflated','native',STRUCT,replace(envelope,"        $normalized = str_replace('https://sandbox.orcid.org/', 'https://orcid.org/', $normalized);\n"+envelope)),
        ('noncanonical-URI-X-tolerance','native',STRUCT,replace('[0-9X]\\z/D','[0-9Xx]\\z/D')),
        ('invented-current-range-whitelist','native',NATIVE,replace('if (! IsniChecksum::isValid($normalized))',"if (substr($normalized, 0, 8) !== '00000002' || ! IsniChecksum::isValid($normalized))")),
        ('false-ISNI-conversion-equivalence','native',NATIVE,replace('    public function value(): string',"    public function toIsni(): Isni { return Isni::parse($this->value); }\n\n    public function value(): string")),
        ('false-existence-claim','native',NATIVE,replace('    public function value(): string',"    public function exists(): bool { return true; }\n\n    public function value(): string")),
        ('false-authenticated-holder-claim','native',NATIVE,replace('    public function value(): string',"    public function isAuthenticated(): bool { return true; }\n\n    public function value(): string")),
        ('false-existence-capability','native',NATIVE,existence_capability),
        ('wrong-Faker-prefix','runtime',FAKER,replace("$body = '00000002';","$body = '00000003';")),
        ('wrong-Faker-decimal-domain','runtime',FAKER,replace('nextInt(0, 9)','nextInt(0, 8)')),
        ('extra-local-PRNG-draw','runtime',FAKER,replace("        $body = '00000002';","        $random->nextInt(0, 9);\n        $body = '00000002';")),
        ('extra-global-MT-draw','runtime',NATIVE,replace('return new static(OrcidFaker::build','mt_rand();\n        return new static(OrcidFaker::build')),
        ('clock-dependent-Faker','runtime',NATIVE,replace('return new static(OrcidFaker::build','$seed = ($seed ?? 0) + ($now?->getTimestamp() ?? 0);\n        return new static(OrcidFaker::build')),
        ('wrong-control-source-grade','runtime',QUALITY,grade),
        ('Faker-claims-official-assignment','runtime','src/Registry/FakerQualityGenerator.php',replace("'assignment' => ['issued' => false","'assignment' => ['issued' => true")),
        ('wrong-Kind-and-Scope','native','resources/registry/manifest.generated.php',replace("'kind' => 'public_identity',\n    'name' => 'Open Researcher and Contributor ID'","'kind' => 'person',\n    'name' => 'Open Researcher and Contributor ID'")),
        ('unsafe-actual-native-TypeError','native',STRUCT,replace('normalize(#[\\SensitiveParameter] string $value)','normalize(string $value)')),
        ('unsafe-actual-Faker-helper-TypeError','runtime',FAKER,replace('build(#[\\SensitiveParameter] Random $random)','build(Random $random)')),
        ('unsafe-HTTP-default','native','src/Integration/IdentifierPresenter.php',replace("$entry = $this->entry($identifier);\n        if (! $identifier instanceof Validator","$entry = $this->entry($identifier);\n        if ($entry['id'] === 'global.orcid' && $representation === 'masked') { return $identifier->compact(); }\n        if (! $identifier instanceof Validator")),
        ('unsafe-native-exception-trace','native','src/Global/InvalidOrcidException.php',replace("'ORCID has an invalid ISO MOD 11-2 check character.'","'ORCID invalid control: '.$value")),
        ('masked-format-discloses-raw','native',NATIVE,replace('OrcidFormat::Masked => Mask::window($this->value, 1, 14)','OrcidFormat::Masked => $this->value')),
        ('wrong-URI-output-host','native',NATIVE,replace("OrcidFormat::Uri => 'https://orcid.org/'","OrcidFormat::Uri => 'https://evil.example/'")),
        ('original-input-bound-removed','native',NATIVE,replace('if (InputBound::exceeds($value))','if (false)')),
    ]


def runtime(php,source,files,out):
    folder=out/Path(php).name;folder.mkdir()
    package=folder/'package';package.mkdir()
    for relative in files:
        target=package/relative;target.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(source/relative,target)
    assert not (package/'vendor').exists() and not (package/'.git').exists()

    def run(gate,label):
        command=[php,str(package/('tests/Global/Orcid/verify-'+gate+'.php')),str(package)]
        child=subprocess.run(command,capture_output=True,text=True,timeout=120)
        (folder/(label+'.log')).write_text(child.stdout+child.stderr)
        result={'exit':child.returncode,'command':command}
        if child.returncode==0:
            data=json.loads(child.stdout)
            assert data['status']=='PASS' and data['root']==str(package) and data['checks']>0
            assert all(path.startswith(str(package/'src')+'/') for path in data['own_paths'].values())
            if gate=='native':assert data['structural_values']==181 and data['forms']==724
            else:assert data['seeds']==2008 and data['required_seeds']==2000 and data['local_draws']==7
            result['observation']=data
        else:
            assert ('ORCID independent '+gate+' check failed:') in child.stderr,('Not behavioral assertion',label,child.stderr)
            assert not any(marker in child.stderr for marker in ['Parse error','Uncaught TypeError','Uncaught LogicException','Class "','Failed opening required']),('Invalid RED',label)
            result['behavioral_assertion']=True
        return result

    def green(label):
        rows={gate:run(gate,label+'-'+gate) for gate in ['native','runtime']}
        assert all(row['exit']==0 for row in rows.values()),rows
        return rows

    baseline=green('baseline');records=[]
    for label,gate,relative,mutate in faults():
        path=package/relative;before=path.read_bytes();mode=stat.S_IMODE(path.stat().st_mode);after=mutate(before)
        assert before!=after
        try:
            path.write_bytes(after)
            assert path.read_bytes()==after and stat.S_IMODE(path.stat().st_mode)==mode
            applied=folder/'applied'/label/relative;applied.parent.mkdir(parents=True,exist_ok=True);applied.write_bytes(path.read_bytes())
            if path.suffix=='.php':
                lint=subprocess.run([php,'-l',str(path)],capture_output=True,text=True)
                assert lint.returncode==0,('Invalid syntax fault',label,lint.stderr)
            red=run(gate,label+'-red')
            assert red['exit']!=0 and red['behavioral_assertion'],('Fault survived',label)
        finally:
            path.write_bytes(before)
            assert path.read_bytes()==before and stat.S_IMODE(path.stat().st_mode)==mode
        restored=green(label+'-restored')
        records.append({'fault':label,'path':relative,'before_sha256':sha(before),'applied_sha256':sha(after),'restored_sha256':sha(path.read_bytes()),
                        'mode':mode,'applied_readback':True,'valid_php_syntax':path.suffix=='.php','red':red,'restored_green':restored})
        (folder/'progress.json').write_text(json.dumps(records,indent=2)+'\n')
    for relative in files:
        assert (package/relative).read_bytes()==(source/relative).read_bytes()
        assert stat.S_IMODE((package/relative).stat().st_mode)==stat.S_IMODE((source/relative).stat().st_mode)
    result={'php':baseline['native']['observation']['php'],'baseline':baseline,'faults':records,'final':green('final'),'exact_restore':True}
    (folder/'result.json').write_text(json.dumps(result,indent=2)+'\n')
    return {'php':result['php'],'faults':len(records),'behavioral_assertions':len(records),'full_restored_green':True}


def main():
    parser=argparse.ArgumentParser(description=__doc__);parser.add_argument('--source',type=Path,required=True);parser.add_argument('--out',type=Path,required=True);parser.add_argument('--php',action='append',required=True);args=parser.parse_args()
    source=args.source.resolve();out=args.out.resolve()
    assert not out.is_relative_to(source),'Evidence must be outside worktree'
    out.mkdir(parents=True,exist_ok=False)
    files=sorted({str(path.relative_to(source)) for directory in ['src','resources','tests/Global/Orcid'] for path in (source/directory).rglob('*') if path.is_file() and '__pycache__' not in path.parts})
    assert len(files)>630 and len(set(args.php))==len(args.php)
    manifest={relative:{'sha256':sha((source/relative).read_bytes()),'mode':stat.S_IMODE((source/relative).stat().st_mode)} for relative in files}
    (out/'source-manifest.json').write_text(json.dumps(manifest,indent=2)+'\n')
    with concurrent.futures.ThreadPoolExecutor(max_workers=3) as pool:
        pending=[pool.submit(runtime,php,source,files,out) for php in args.php]
        results=[future.result() for future in pending]
    for relative,row in manifest.items():
        assert sha((source/relative).read_bytes())==row['sha256'] and stat.S_IMODE((source/relative).stat().st_mode)==row['mode']
    (out/'result.json').write_text(json.dumps({'status':'PASS','source_files':len(files),'runtimes':results,'worktree_untouched':True},indent=2)+'\n')
    print(json.dumps(results))


if __name__=='__main__':main()
