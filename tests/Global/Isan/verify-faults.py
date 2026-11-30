#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Applied/read-back/restored behavioral faults in private source-only trees.

The two independent standalone checkers run full numeric populations. Only
their assertion marker counts as RED; syntax/bootstrap/TypeError crashes do not.
No repository file is modified by this campaign.
"""
import argparse
import concurrent.futures
import hashlib
import json
import shutil
import stat
import subprocess
from pathlib import Path

CHECK='src/Global/Internal/IsanChecksum.php'
STRUCT='src/Global/Internal/IsanStructure.php'
ISAN='src/Global/Isan.php'
VISAN='src/Global/Visan.php'
WORK_FAKER='src/Global/Internal/IsanFaker.php'
VERSION_FAKER='src/Global/Internal/VisanFaker.php'


def sha(data):return hashlib.sha256(data).hexdigest()


def replacement(old,new,count=1):
    def mutate(data):
        assert data.count(old.encode()) == count, ('Nonunique physical target',old,data.count(old.encode()),count)
        return data.replace(old.encode(),new.encode())
    return mutate


def faults():
    return [
        ('wrong-mod37-multiplier','native',CHECK,replacement('36 : $sum) * 2','36 : $sum) * 3')),
        ('wrong-mod37-initial-state','native',CHECK,replacement('$product = 36;','$product = 35;')),
        ('zero-intermediate-lost','native',CHECK,replacement('($sum === 0 ? 36 : $sum)','$sum')),
        ('check1-skipped-on-version','native',CHECK,replacement('&& self::checkDigit(substr($value, 0, 16)) === $value[16]','&& ($version || self::checkDigit(substr($value, 0, 16)) === $value[16])')),
        ('check2-omits-root','native',CHECK,replacement('substr($value, 0, 16).substr($value, 17, 8)',"'0000000000000000'.substr($value, 17, 8)")),
        ('alphanumeric-controls-narrowed-to-hex','native',STRUCT,replacement('[0-9A-Z]','[0-9A-F]',count=6)),
        ('significant-leading-zeroes-lost','native',STRUCT,replacement('return $normalized;',"return ltrim($normalized, '0');")),
        ('malformed-double-separator-accepted','native',STRUCT,replacement("        if (str_starts_with($normalized, 'ISAN '))", "        $normalized = str_replace('--', '-', $normalized);\n        if (str_starts_with($normalized, 'ISAN '))")),
        ('original-input-bound-removed','native',ISAN,replacement('if (InputBound::exceeds($value))','if (false)')),
        ('version-original-bound-removed','native',VISAN,replacement('if (InputBound::exceeds($value))','if (false)')),
        ('wrong-root-width','native',ISAN,replacement('substr($this->value, 0, 12)','substr($this->value, 0, 11)')),
        ('zero-version-classified-public','native',VISAN,replacement('return VisanVersionKind::None;','return VisanVersionKind::Public;')),
        ('wrong-private-version-boundary','native',VISAN,replacement("$this->value[17] === 'F'","$this->value[17] === 'E'")),
        ('private-values-rejected','native',VISAN,replacement('if (! IsanChecksum::isValid($normalized, true))',"if ($normalized[17] === 'F' || ! IsanChecksum::isValid($normalized, true))")),
        ('work-mask-discloses-raw','native',ISAN,replacement('IsanFormat::Masked => Mask::window($this->value, 1, 15)','IsanFormat::Masked => $this->value')),
        ('version-mask-discloses-raw','native',VISAN,replacement('VisanFormat::Masked => Mask::window($this->value, 1, 24)','VisanFormat::Masked => $this->value')),
        ('false-work-existence-method','native',ISAN,replacement('    public function value(): string',"    public function exists(): bool { return true; }\n\n    public function value(): string")),
        ('wrong-work-faker-hex-domain','runtime',WORK_FAKER,replacement('nextInt(0, 15)','nextInt(0, 14)')),
        ('wrong-version-faker-hex-domain','runtime',VERSION_FAKER,replacement('nextInt(0, 15)','nextInt(0, 14)')),
        ('extra-work-local-draw','runtime',WORK_FAKER,replacement("        $body = '';","        $random->nextInt(0, 15);\n        $body = '';")),
        ('extra-version-local-draw','runtime',VERSION_FAKER,replacement("        $version = '';","        $random->nextInt(0, 15);\n        $version = '';")),
        ('extra-work-global-draw','runtime',ISAN,replacement('return new static(IsanFaker::build','mt_rand();\n        return new static(IsanFaker::build')),
        ('extra-version-global-draw','runtime',VISAN,replacement('return new static(VisanFaker::build','mt_rand();\n        return new static(VisanFaker::build')),
        ('clock-dependent-work-generation','runtime',ISAN,replacement('return new static(IsanFaker::build','$seed = ($seed ?? 0) + ($now?->getTimestamp() ?? 0);\n        return new static(IsanFaker::build')),
    ]


def runtime(php,source,files,out):
    folder=out/Path(php).name;folder.mkdir()
    package=folder/'package';package.mkdir()
    for relative in files:
        target=package/relative;target.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(source/relative,target)
    assert not (package/'vendor').exists() and not (package/'.git').exists()

    def run(surface,label):
        command=[php,str(package/('tests/Global/Isan/verify-'+surface+'.php')),str(package)]
        child=subprocess.run(command,capture_output=True,text=True,timeout=120)
        (folder/(label+'.log')).write_text(child.stdout+child.stderr)
        record={'exit':child.returncode,'command':command}
        if child.returncode==0:
            data=json.loads(child.stdout)
            assert data['status']=='PASS' and data['root']==str(package) and data['checks']>0
            assert all(path.startswith(str(package/'src')+'/') for path in data['own_paths'].values())
            if surface=='native':assert data['structural_values']==728 and data['forms']==5096
            else:assert data['seeds']==2008 and data['local_draws']==[16,24]
            record['observation']=data
        else:
            assert 'ISAN independent '+surface+' check failed:' in child.stderr, ('Not behavioral RED',label,child.stderr)
            assert not any(marker in child.stderr for marker in ['Parse error','Uncaught TypeError','Uncaught LogicException','Uncaught InvalidArgumentException','Class "','Failed opening required'])
            record['behavioral_assertion']=True
        return record

    def green(label):
        records={surface:run(surface,label+'-'+surface) for surface in ['native','runtime']}
        assert all(row['exit']==0 for row in records.values())
        return records

    baseline=green('baseline');records=[]
    for label,surface,relative,mutate in faults():
        path=package/relative;before=path.read_bytes();mode=stat.S_IMODE(path.stat().st_mode);after=mutate(before)
        assert after!=before
        try:
            path.write_bytes(after)
            assert path.read_bytes()==after and stat.S_IMODE(path.stat().st_mode)==mode
            applied=folder/'applied'/label/relative;applied.parent.mkdir(parents=True,exist_ok=True);applied.write_bytes(path.read_bytes())
            lint=subprocess.run([php,'-l',str(path)],capture_output=True,text=True)
            assert lint.returncode==0, ('Invalid PHP fault',label,lint.stderr)
            red=run(surface,label+'-red')
            assert red['exit']!=0 and red['behavioral_assertion'], ('Fault survived',label)
        finally:
            path.write_bytes(before)
            assert path.read_bytes()==before and stat.S_IMODE(path.stat().st_mode)==mode
        restored=green(label+'-restored')
        records.append({'fault':label,'path':relative,'before_sha256':sha(before),'applied_sha256':sha(after),'restored_sha256':sha(path.read_bytes()),
                        'applied_readback':True,'valid_php_syntax':True,'red':red,'restored_green':restored})
        (folder/'progress.json').write_text(json.dumps(records,indent=2)+'\n')
    for relative in files:
        assert (package/relative).read_bytes()==(source/relative).read_bytes()
    final=green('final')
    result={'php':baseline['native']['observation']['php'],'baseline':baseline,'faults':records,'final':final,'exact_restore':True}
    (folder/'result.json').write_text(json.dumps(result,indent=2)+'\n')
    return {'php':result['php'],'faults':len(records),'behavioral_assertions':len(records),'full_restored_green':True}


def main():
    parser=argparse.ArgumentParser(description=__doc__);parser.add_argument('--source',type=Path,required=True);parser.add_argument('--out',type=Path,required=True);parser.add_argument('--php',action='append',required=True);args=parser.parse_args()
    source=args.source.resolve();out=args.out.resolve()
    assert not out.is_relative_to(source),'Evidence belongs outside the package'
    out.mkdir(parents=True,exist_ok=False)
    files=sorted(str(path.relative_to(source)) for directory in ['src','resources','tests/Global/Isan'] for path in (source/directory).rglob('*') if path.is_file() and '__pycache__' not in path.parts)
    manifest={relative:{'sha256':sha((source/relative).read_bytes()),'mode':stat.S_IMODE((source/relative).stat().st_mode)} for relative in files}
    (out/'source-manifest.json').write_text(json.dumps(manifest,indent=2)+'\n')
    with concurrent.futures.ThreadPoolExecutor(max_workers=3) as pool:
        results=list(pool.map(lambda php:runtime(php,source,files,out),args.php))
    for relative,row in manifest.items():
        assert sha((source/relative).read_bytes())==row['sha256'] and stat.S_IMODE((source/relative).stat().st_mode)==row['mode']
    (out/'result.json').write_text(json.dumps({'status':'PASS','source_files':len(files),'runtimes':results,'worktree_untouched':True},indent=2)+'\n')
    print(json.dumps(results))


if __name__=='__main__':main()
