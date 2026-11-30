#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Focused applied RF fault controls in minimal source-only trees; no vendor copies.

Independent source-first numeric expectations detect each semantic defect.
The managed workspace enforces data storage and output/disk/inode reserves.
A fault earns credit only after readback, valid syntax, behavioral RED and exact
restoration followed by both full native/runtime standalone GREEN populations.
"""
import argparse
import concurrent.futures
import hashlib
import json
import os
import shutil
import stat
import sys
from pathlib import Path

TYPE='src/Global/RfCreditorReference.php'
FAKER='src/Global/Internal/RfCreditorReferenceFaker.php'
CHECK='src/Algorithm/Iso7064Mod97_10.php'
HERE=Path(__file__).resolve().parent


def sha(data):
    return hashlib.sha256(data).hexdigest()


def replace(old,new):
    def apply(data):
        before,after=old.encode(),new.encode()
        assert data.count(before)==1, ('Nonunique physical mutation target',old,data.count(before))
        return data.replace(before,after)
    return apply


def lowercase_prefix(data):
    data=replace('\\ARF[0-9]{2}', '\\A[Rr][Ff][0-9]{2}')(data)
    return replace("! str_starts_with($normalized, 'RF')", "! str_starts_with(strtoupper($normalized), 'RF')")(data)


def faults():
    return [
        ('checksum-bypassed','native',TYPE,replace('if (! Iso7064Mod97_10::isValid(substr($normalized, 4).substr($normalized, 0, 4)))','if (false)')),
        ('reference-case-lost','native',TYPE,replace("$normalized = str_replace(' ', '', $normalized);","$normalized = strtoupper(str_replace(' ', '', $normalized));")),
        ('lowercase-prefix-admitted','native',TYPE,lowercase_prefix),
        ('significant-zeroes-lost','native',TYPE,replace("$normalized = str_replace(' ', '', $normalized);","$normalized = str_replace(' ', '', $normalized);\n            $normalized = substr($normalized, 0, 4).ltrim(substr($normalized, 4), '0');")),
        ('minimum-body-narrowed','native',TYPE,replace('strlen($normalized) < 5','strlen($normalized) < 6')),
        ('maximum-body-widened','native',TYPE,replace('strlen($normalized) > 25','strlen($normalized) > 26')),
        ('arbitrary-space-groups-admitted','native',TYPE,replace('(?:[A-Za-z0-9]{4} )+[A-Za-z0-9]{1,4}','[A-Za-z0-9 ]+')),
        ('mask-discloses-reference','native',TYPE,replace('RfCreditorReferenceFormat::Masked => Mask::window($this->value)','RfCreditorReferenceFormat::Masked => $this->value')),
        ('original-input-bound-bypassed','native',TYPE,replace('if (InputBound::exceeds($value))','if (false)')),
        ('faker-body-domain-narrowed','runtime',FAKER,replace('nextInt(0, 61)','nextInt(0, 35)')),
        ('faker-extra-local-draw','runtime',FAKER,replace("        $reference = '';","        $rng->nextFloat();\n        $reference = '';")),
        ('faker-extra-global-draw','runtime',TYPE,replace('return new static(RfCreditorReferenceFaker::build','mt_rand();\n        return new static(RfCreditorReferenceFaker::build')),
        ('clock-changes-synthetic-reference','runtime',TYPE,replace('return new static(RfCreditorReferenceFaker::build','$seed = ($seed ?? 0) + ($now?->getTimestamp() ?? 0);\n        return new static(RfCreditorReferenceFaker::build')),
        # Both generator and validator use this helper: a roundtrip cannot detect
        # canonical97/98 being collapsed to congruent00/01. Independent rows can.
        ('coupled-helper-noncanonical-generation','runtime',CHECK,replace('98 - $checksum','(98 - $checksum) % 97')),
    ]


def run(command,cwd,env,log,checked_run,expected_green=True):
    try:
        output=checked_run(command,cwd,env,log)
        code=0
    except RuntimeError:
        report=json.loads(log.with_suffix(log.suffix+'.status.json').read_text())
        assert report['resource_failure'] is None and not report['truncated']
        code=report['exit']
        output=log.read_text()
    report=json.loads(log.with_suffix(log.suffix+'.status.json').read_text())
    assert not report['truncated'] and report['resource_failure'] is None
    if expected_green:
        assert code==0, ('Expected GREEN',command,output[-1000:])
    else:
        assert code!=0 and 'RF independent ' in output and ' check failed:' in output, ('Not behavioral RED',command,output[-1000:])
        assert not any(text in output for text in ['Parse error','Failed opening required','Uncaught TypeError','Class "'])
    return code,output,report


def qualify_runtime(php,source,folder,files,env,checked_run):
    folder.mkdir()
    package=folder/'package'
    for relative in files:
        target=package/relative
        target.parent.mkdir(parents=True,exist_ok=True)
        shutil.copy2(source/relative,target)
    assert not (package/'vendor').exists() and not (package/'node_modules').exists()
    checker=package/'tests/Global/RfCreditorReference/verify-standalone.php'

    def check(surface,label,green=True):
        code,output,report=run([php,str(checker),str(package),surface],source,env,folder/(label+'.log'),checked_run,green)
        observation=json.loads(output) if green else None
        if green:
            assert observation['status']=='PASS' and observation['root']==str(package) and observation['population']==(1438 if surface=='native' else 2008)
            assert all(str(Path(path).resolve()).startswith(str(package/'src')+'/') for path in observation['included_source'])
            assert all(str(Path(path).resolve()).startswith(str(package/'src')+'/') for path in observation['own_paths'].values())
        return {'exit':code,'status':report,'observation':observation,'behavioral_assertion':not green}

    def green(label):
        return {surface:check(surface,label+'-'+surface) for surface in ['native','runtime']}

    baseline=green('baseline')
    results=[]
    for name,surface,relative,apply in faults():
        path=package/relative
        before=path.read_bytes()
        mode=stat.S_IMODE(path.stat().st_mode)
        changed=apply(before)
        assert changed!=before
        try:
            path.write_bytes(changed)
            assert path.read_bytes()==changed and stat.S_IMODE(path.stat().st_mode)==mode
            lint,_,_=run([php,'-l',str(path)],source,env,folder/(name+'-syntax.log'),checked_run)
            assert lint==0
            red=check(surface,name+'-red',False)
        finally:
            path.write_bytes(before)
            assert path.read_bytes()==before and stat.S_IMODE(path.stat().st_mode)==mode
        restored=green(name+'-restored')
        results.append({'fault':name,'path':relative,'applied_readback':True,'before_sha256':sha(before),
                        'applied_sha256':sha(changed),'restored_sha256':sha(path.read_bytes()),'mode':mode,
                        'syntax_valid':True,'red':red,'restored':restored})
        (folder/'progress.json').write_text(json.dumps(results,indent=2)+'\n')
    for relative in files:
        assert (package/relative).read_bytes()==(source/relative).read_bytes()
        assert stat.S_IMODE((package/relative).stat().st_mode)==stat.S_IMODE((source/relative).stat().st_mode)
    final=green('final')
    result={'status':'PASS','php':baseline['native']['observation']['php'],'baseline':baseline,'faults':results,'final':final,'exact_restore':True}
    (folder/'result.json').write_text(json.dumps(result,indent=2)+'\n')
    return {'status':'PASS','php':result['php'],'faults':len(results),'native_population':1438,'seeds':2008,'exact_restore':True,'copied_source_files':len(files)}


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source',type=Path,required=True)
    parser.add_argument('--out',type=Path,required=True)
    parser.add_argument('--php',action='append',required=True)
    args=parser.parse_args()
    source=args.source.resolve()
    out=args.out.resolve()
    sys.dont_write_bytecode=True
    sys.path.insert(0,str(source/'tests/Integration'))
    from verification_storage import Workspace,checked_run
    workspace=Workspace(source,out,max_output_bytes=1024*1024,max_work_bytes=256*1024*1024)
    try:
        # Read the complete actual dependency closure from both executed surfaces.
        included=set()
        for surface in ['native','runtime']:
            _,output,_=run([args.php[0],str(HERE/'verify-standalone.php'),str(source),surface],source,workspace.env,out/('source-'+surface+'.log'),checked_run)
            included.update(json.loads(output)['included_source'])
        files=sorted([str(Path(path).relative_to(source)) for path in included]+[
            'tests/Global/RfCreditorReference/'+name for name in ['native.generated.json','faker.generated.json','verify-standalone.php']])
        manifest={relative:{'sha256':sha((source/relative).read_bytes()),'mode':stat.S_IMODE((source/relative).stat().st_mode)} for relative in files}
        (out/'source-manifest.json').write_text(json.dumps(manifest,indent=2)+'\n')
        assert len(set(args.php))==len(args.php)
        with concurrent.futures.ThreadPoolExecutor(max_workers=min(3,len(args.php))) as pool:
            results=list(pool.map(lambda php:qualify_runtime(php,source,out/Path(php).name,files,workspace.env,checked_run),args.php))
        for relative,row in manifest.items():
            assert sha((source/relative).read_bytes())==row['sha256'] and stat.S_IMODE((source/relative).stat().st_mode)==row['mode']
        summary={'status':'PASS','runtimes':results,'worktree_untouched':True,'source_identity_qualified':True,'raw_ephemeral':True}
        workspace.complete_external(summary,source/'composer.lock')
        print(json.dumps(summary))
    finally:
        if workspace.fd:workspace.fd.close()


if __name__=='__main__':
    main()
