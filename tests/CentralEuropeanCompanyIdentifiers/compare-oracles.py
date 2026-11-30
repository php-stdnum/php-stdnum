#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Compare a bounded authored vector set against exact PyPI/NPM oracle releases.

Dev-only: no authoritative rule, PHP parity, registry existence or allocation is
inferred. Use --out and --cache outside the repository on a data filesystem.
Anonymous downloads require --download; archive SHA/size come from the existing
committed inventory builder. No third-party source is copied into the repository.
"""
import argparse,hashlib,importlib.util,json,subprocess,sys,textwrap
from pathlib import Path
sys.dont_write_bytecode=True

def authored_inputs(repo):
    inputs={
     'ee.registrikood':[str(n)+'0000000' for n in range(10)]+['7000031'+str(n) for n in range(10)]+['60000008','60000000','60000009','70 000310','7000031-0','7000/0310','EE70000310','\u00a070000310','7000031'],
     'cz.ico':[],
     'si.maticna':['0000019','0000060','1234552','9999990','0000019000','0000060000','1234552000','9999990000','5048664000','5048664004','5048664026','5048664028','0000019001','0000019999','0000019A00','0000019Z99','0000019a00','0000000','1234560','1234560000','SI1234552','SIPRS.1234552000','1234552-000','1234552 000','12345520A0','0000018']}
    seen=set()
    for row in json.loads((repo/'tests/CZ/Ico/native.generated.json').read_bytes()):
     if row['remainder'] not in seen:inputs['cz.ico'].append(row['body']+row['control']);seen.add(row['remainder'])
    inputs['cz.ico']+=['00025593','00000000','99999999','47117060','00000050','00000061','CZ47117061','4711-7061','4711 7061','4711706.1','４７１１７０６１','4711706','4711706100']
    assert [len(inputs[k]) for k in inputs]==[29,24,26]
    return inputs


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source',type=Path,default=Path(__file__).resolve().parents[2])
    parser.add_argument('--out',type=Path,required=True)
    parser.add_argument('--cache',type=Path,required=True)
    parser.add_argument('--download',action='store_true')
    parser.add_argument('--php',default='php')
    args=parser.parse_args()
    repo=args.source.resolve();work=args.out.resolve();cache=args.cache.resolve()
    if work==repo or repo in work.parents or cache==repo or repo in cache.parents:
     raise ValueError('Oracle execution and caches must remain outside the repository')
    if args.out.is_symlink() or work.exists():raise ValueError('Use a fresh non-symlink execution directory')
    work.mkdir(parents=True);(work/'tmp').mkdir()
    sys.path.insert(0,str(repo/'tests/Integration'))
    from verification_storage import checked_run,storage_environment,check_budget
    env=storage_environment(work,max_work_bytes=256*1024**2,max_output_bytes=2*1024**2)
    check_budget(env)
    consumed=['src/EE/Registrikood.php','src/CZ/Ico.php','src/CZ/Internal/IcoChecksum.php','src/SI/Maticna.php','src/SI/Internal/MaticnaChecksum.php','tests/EE/Registrikood/NativeTest.php','tests/CZ/Ico/native.generated.json','tests/CZ/Ico/IcoTest.php','tests/SI/Maticna/MaticnaTest.php']
    source_hashes={name:hashlib.sha256((repo/name).read_bytes()).hexdigest() for name in consumed}
    spec=importlib.util.spec_from_file_location('pins',repo/'tests/Oracle/build-py-js-coverage.py');pins=importlib.util.module_from_spec(spec);spec.loader.exec_module(pins)
    from concurrent.futures import ThreadPoolExecutor
    with ThreadPoolExecutor(max_workers=2) as pool:
     archives=dict(pool.map(lambda key:(key,pins.archive(cache,key,args.download)),['python','javascript']))
    for key,files in archives.items():
     for name,data in files.items():
      if (key=='python' and name.startswith('stdnum/')) or (key=='javascript' and (name.startswith('lib/cjs/') or name=='package.json')):
       target=work/key/name;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(data)
    check_budget(env)
    inputs=authored_inputs(repo)
    (work/'inputs.json').write_text(json.dumps(inputs,ensure_ascii=False)+'\n')

    # Every child is pure/local. No Faker, live helper, existence verifier or registry
    # API is invoked. Sockets are denied before importing any comparison module.
    python_code=r'''
    import sys,json,importlib,inspect,hashlib
    from pathlib import Path
    base=Path(sys.argv[1]).resolve();sys.path.insert(0,str(base));sys.dont_write_bytecode=True
    sys.addaudithook(lambda event,args: (_ for _ in ()).throw(RuntimeError('Network forbidden in pinned comparison')) if event in ('socket.connect','socket.bind') else None)
    import stdnum
    inputs=json.load(open(sys.argv[2]));result={'version':stdnum.__version__,'runtime':sys.version,'modules':{},'values':{}}
    assert stdnum.__version__=='2.2'
    for identity,module in [('ee.registrikood','stdnum.ee.registrikood'),('si.maticna','stdnum.si.maticna')]:
     mod=importlib.import_module(module);path=Path(mod.__file__).resolve();assert path.is_relative_to(base)
     result['modules'][identity]={'file':str(path),'sha256':hashlib.sha256(path.read_bytes()).hexdigest(),'functions':sorted(k for k,v in vars(mod).items() if inspect.isfunction(v) and v.__module__==module)}
     result['values'][identity]=[]
     for value in inputs[identity]:
      try:compact=mod.compact(value)
      except Exception as error:compact={'exception':type(error).__name__}
      try:validated=mod.validate(value);error=None
      except Exception as exc:validated=None;error=type(exc).__name__
      result['values'][identity].append({'input':value,'valid':mod.is_valid(value),'compact':compact,'validated':validated,'error':error})
    assert not (base/'stdnum/cz/ico.py').exists()
    result['modules']['cz.ico']={'available':False,'related_module':'stdnum.cz.dic','related_is_different_identifier':True,'substituted':False}
    print(json.dumps(result,ensure_ascii=False))
    '''
    js_code=r'''
    const fs=require('fs'),path=require('path'),crypto=require('crypto'),net=require('net'),http=require('http'),https=require('https');
    net.Socket.prototype.connect=function(){throw Error('Network forbidden in pinned comparison')};
    http.request=https.request=function(){throw Error('Network forbidden in pinned comparison')};global.fetch=function(){throw Error('Network forbidden in pinned comparison')};
    const base=path.resolve(process.argv[1]),inputs=JSON.parse(fs.readFileSync(process.argv[2],'utf8')),result={version:JSON.parse(fs.readFileSync(path.join(base,'package.json'),'utf8')).version,runtime:process.version,modules:{},values:{}};
    if(result.version!=='1.16.0')throw Error('Wrong JS version');
    for(const identity of ['ee.registrikood','cz.ico']){
     const file=require.resolve(path.join(base,'lib/cjs',identity.replace('.','/')+'.js'));if(!file.startsWith(base+'/'))throw Error('Wrong JS source');const mod=require(file);
     result.modules[identity]={file,sha256:crypto.createHash('sha256').update(fs.readFileSync(file)).digest('hex'),exports:Object.keys(mod).sort()};result.values[identity]=[];
     for(const input of inputs[identity]){
      const value=mod.validate(input);let compact;try{compact=mod.compact(input)}catch(error){compact={exception:error.constructor.name}}
      result.values[identity].push({input,valid:value.isValid,compact,validated:value.compact??null,error:value.error?.constructor.name??null});
     }
    }
    if(fs.existsSync(path.join(base,'lib/cjs/si/maticna.js')))throw Error('Unexpected SI JS module');result.modules['si.maticna']={available:false};console.log(JSON.stringify(result));
    '''
    php_code=r'''<?php
    declare(strict_types=1);
    require $argv[1].'/vendor/autoload.php';
    $inputs=json_decode(file_get_contents($argv[2]),true,flags:JSON_THROW_ON_ERROR);$result=['version'=>PHP_VERSION,'modules'=>[],'values'=>[]];
    foreach(['ee.registrikood'=>Stdnum\EE\Registrikood::class,'cz.ico'=>Stdnum\CZ\Ico::class,'si.maticna'=>Stdnum\SI\Maticna::class] as $id=>$class){
     $file=(new ReflectionClass($class))->getFileName();if(!str_starts_with($file,$argv[1].'/src/'))throw new RuntimeException('Wrong PHP source');$result['modules'][$id]=['file'=>$file,'sha256'=>hash_file('sha256',$file)];$result['values'][$id]=[];
     foreach($inputs[$id] as $input){$parsed=$class::tryParse($input);$reason=$class::check($input);$row=['input'=>$input,'valid'=>$class::isValid($input),'compact'=>$parsed?->compact(),'error'=>$reason?->value];if($id==='cz.ico')$row['ordinary_control']=$parsed?->hasValidChecksum();$result['values'][$id][]=$row;}
    }
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    '''
    (work/'php-probe.php').write_text(php_code)
    # Existing bounded streaming runner accounts for bytes/truncation and reserves.
    commands={
     'python':['python3','-c',textwrap.dedent(python_code),str(work/'python'),str(work/'inputs.json')],
     'javascript':['node','-e',js_code,str(work/'javascript'),str(work/'inputs.json')],
     'php':[args.php,str(work/'php-probe.php'),str(repo),str(work/'inputs.json')]}
    from concurrent.futures import ThreadPoolExecutor
    with ThreadPoolExecutor(max_workers=3) as pool:
     results=dict(pool.map(lambda item:(item[0],json.loads(checked_run(item[1],work,env,work/(item[0]+'.log')))),commands.items()))
    # Concrete controls demonstrate these oracles distinguish ordinary valid and
    # broken controls, before we interpret agreement/differences.
    controls=[('python','ee.registrikood','70000310','70000311'),('javascript','ee.registrikood','70000310','70000311'),('javascript','cz.ico','47117061','47117060'),('python','si.maticna','0000019','0000018')]
    for project,identity,good,bad in controls:
     rows={r['input']:r for r in results[project]['values'][identity]}
     assert rows[good]['valid'] is True and rows[bad]['valid'] is False,(project,identity,'nondiscriminating oracle')
    summary={'scope':'Bounded dev-only oracle observation; no normative authority, no semantic parity claim, no source edits or live queries.',
     'pins':{k:pins.PINS[k] for k in ['python','javascript']},'runtimes':{k:v['version'] for k,v in results.items()},
     'inputs':{k:len(v) for k,v in inputs.items()},'input_sha256':hashlib.sha256((work/'inputs.json').read_bytes()).hexdigest(),
     'modules':{k:v['modules'] for k,v in results.items()},'discrimination_controls':[list(c)+['valid→invalid'] for c in controls],
     'comparisons':{},'results':results,'network_during_validation':'Python audit hook and JavaScript socket/http/fetch overrides forbid network; no online helper invoked.',
     'reproduction':{'definition':str(Path(__file__).resolve()),'definition_sha256':hashlib.sha256(Path(__file__).read_bytes()).hexdigest(),'committed_pin_loader':'tests/Oracle/build-py-js-coverage.py:archive','inputs_from':consumed[5:]}}
    for project in ['python','javascript']:
     for identity,rows in results[project]['values'].items():
      php={r['input']:r for r in results['php']['values'][identity]};diff=[{'input':r['input'],'php':php[r['input']]['valid'],'oracle':r['valid'],'oracle_error':r['error'],'oracle_compact':r['compact']} for r in rows if php[r['input']]['valid']!=r['valid']]
      summary['comparisons'][project+':'+identity]={'observations':len(rows),'verdict_differences':len(diff),'differences':diff,'oracle_valid':sum(r['valid'] for r in rows),'php_valid':sum(php[r['input']]['valid'] for r in rows)}
    assert source_hashes=={name:hashlib.sha256((repo/name).read_bytes()).hexdigest() for name in consumed},'Consumed PHP/test source changed during observation'
    summary['unique_inputs']={k:len(set(v)) for k,v in inputs.items()}
    for project in ['python','javascript']:
     for identity,rows in results[project]['values'].items():
      php={r['input']:r for r in results['php']['values'][identity]}
      common=[r for r in rows if r['valid'] and php[r['input']]['valid']]
      summary['comparisons'][project+':'+identity]['canonical_differences_on_jointly_valid']=sum(r['validated']!=php[r['input']]['compact'] for r in common)
    (work/'result.json').write_text(json.dumps(summary,ensure_ascii=False,indent=2)+'\n')
    compact={key:value for key,value in summary.items() if key not in ['results','comparisons']}
    compact['comparisons']={key:{k:v for k,v in value.items() if k!='differences'} for key,value in summary['comparisons'].items()}
    (work/'summary.json').write_text(json.dumps(compact,ensure_ascii=False,indent=2)+'\n')
    print(json.dumps({'inputs':summary['inputs'],'comparisons':{k:{kk:vv for kk,vv in v.items() if kk!='differences'} for k,v in summary['comparisons'].items()},'controls':len(controls),'runtimes':summary['runtimes']},indent=2))


if __name__ == "__main__":
    main()
