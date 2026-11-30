#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Observe exact pinned BR comparison oracles and export source-adjudicated cases.

Only anonymous archive acquisition is permitted. Validation children cannot use
network services. Primary RFB expectations, authored independently before runtime,
choose the expected answer; neither comparison oracle nor PHP chooses fixtures.
Raw output and extracted dependencies stay in the caller's data-filesystem work.
"""
import argparse
from concurrent.futures import ThreadPoolExecutor
import hashlib
import importlib.util
import json
from pathlib import Path
import sys
import textwrap

sys.dont_write_bytecode = True
ROOT = Path(__file__).resolve().parents[2]


def authored_cases(repo):
    """Bounded inputs from the independent source-first TestVectors and RFB illustrations."""
    result = {'br.cpf': [], 'br.cnpj': []}

    def add(identity, value, reason=None):
        result[identity].append({'input': value, 'valid': reason is None,
                                 **({'reason': reason} if reason else {})})

    for value in ['00000000191', '00000000272', '00000000353', '00000000434',
                  '00000000515', '00000000604', '00000000787', '00000000868',
                  '00000000949', '00000001325', '00000001406', '00000001830',
                  '00000001910', '28001238938', '000.000.001-91',
                  '280.012.389-38', ' \t\n\r\v\f000.000.001-91\f\v\r\n\t ']:
        add('br.cpf', value)
    for value in ['', ' ', 'BR00000000191', 'CPF00000000191', '000 000 001 91',
                  '000000001-91', '000.000.001.91', '0000000019A',
                  '\u00a000000000191', '00000000191\x00', '００００００００１９１']:
        add('br.cpf', value, 'invalid_format')
    for value in ['0', '0000000019', '000000001911']:
        add('br.cpf', value, 'invalid_length')
    for value in ['00000000192', '00000000181']:
        add('br.cpf', value, 'invalid_checksum')
    for digit in '0123456789':
        add('br.cpf', digit * 11, 'invalid_component')

    # All121 independently constructed control-remainder pairs, selected from
    # the frozen560-row source-first corpus without asking any validator.
    native = json.loads((repo / 'tests/BR/Cnpj/native.generated.json').read_bytes())
    if len(native) != 560:
        raise ValueError('The independent CNPJ native population changed')
    seen = set()
    for row in native:
        pair = tuple(row['remainders'])
        if pair not in seen:
            add('br.cnpj', row['value'])
            seen.add(pair)
    if len(seen) != 121:
        raise ValueError('Every independent CNPJ remainder pair is required')
    for value in ['12ABC34501DE35', '12345678000195', '00000000E08G12',
                  '00000000000191', '00000000000604', '00000001000055',
                  '11111111111180', '99999999999962', '12.ABC.345/01DE-35',
                  '12.345.678/0001-95', '00.000.000/E08G-12',
                  ' \t\n\r\v\f12.ABC.345/01DE-35\f\v\r\n\t ']:
        add('br.cnpj', value)
    for value in ['', ' ', 'br12ABC34501DE35',
                  '12abc34501de35', '12.Abc.345/01DE-35', '12ABC34501DE3A',
                  '12ABC34501DEA5', '12ABC34501DE-35', '12 ABC 345 01DE 35',
                  '\u00a012ABC34501DE35', '12ABC34501DE35\x00', '１２ABC34501DE35']:
        add('br.cnpj', value, 'invalid_format')
    for value in ['0', '0000000000019', '000000000001911', 'AAAAAAAAAAAAA', 'BR12ABC34501DE35']:
        add('br.cnpj', value, 'invalid_length')
    for value in ['00000000000192', '12ABC34501DE25', '12ABC34501DE36']:
        add('br.cnpj', value, 'invalid_checksum')
    add('br.cnpj', '00000000000000', 'invalid_component')
    for identity, rows in result.items():
        # Keep source-first order, but each spelling is observed once.
        unique = {}
        for row in rows:
            old = unique.setdefault(row['input'], row)
            if old != row:
                raise ValueError('Conflicting independent expectations: ' + identity)
        result[identity] = list(unique.values())
    if not (40 <= len(result['br.cpf']) <= 60 and 130 <= len(result['br.cnpj']) <= 170):
        raise ValueError('The bounded authored population changed')
    return result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, default=ROOT)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--cache', type=Path, required=True)
    parser.add_argument('--download', action='store_true')
    parser.add_argument('--php', default='php')
    parser.add_argument('--export-fixtures', action='store_true')
    args = parser.parse_args()
    repo, work, cache = args.source.resolve(), args.out.resolve(), args.cache.resolve()
    if repo == work or repo in work.parents or repo == cache or repo in cache.parents:
        raise ValueError('Raw oracle work and dependencies must stay outside the repository')
    if args.out.is_symlink() or work.exists():
        raise ValueError('Use a fresh non-symlink execution directory')
    sys.path.insert(0, str(repo / 'tests/Integration'))
    from verification_storage import checked_run, storage_environment, check_budget
    work.mkdir(parents=True)
    env = storage_environment(work, max_work_bytes=256 * 1024**2, max_output_bytes=2 * 1024**2)
    check_budget(env)
    consumed = ['src/BR/Cpf.php', 'src/BR/Cnpj.php', 'src/BR/Internal/CpfChecksum.php',
                'src/BR/Internal/CnpjChecksum.php', 'tests/BR/Cpf/TestVectors.php',
                'tests/BR/Cnpj/native.generated.json', 'tests/BR/compare-oracles.py']
    before = {name: hashlib.sha256((repo / name).read_bytes()).hexdigest() for name in consumed}
    spec = importlib.util.spec_from_file_location('pins', repo / 'tests/Oracle/build-py-js-coverage.py')
    pins = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(pins)
    with ThreadPoolExecutor(max_workers=2) as pool:
        archives = dict(pool.map(lambda key: (key, pins.archive(cache, key, args.download)), ['python', 'javascript']))
    for project, files in archives.items():
        for name, data in files.items():
            if (project == 'python' and name.startswith('stdnum/')) or (project == 'javascript' and (name.startswith('lib/cjs/') or name == 'package.json')):
                target = work / project / name
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes(data)
    cases = authored_cases(repo)
    inputs = {key: [row['input'] for row in rows] for key, rows in cases.items()}
    (work / 'inputs.json').write_text(json.dumps(inputs, ensure_ascii=False) + '\n')
    python_code = r'''
        import sys,json,importlib,hashlib
        from pathlib import Path
        base=Path(sys.argv[1]).resolve();sys.path.insert(0,str(base));sys.dont_write_bytecode=True
        sys.addaudithook(lambda event,args: (_ for _ in ()).throw(RuntimeError('Network forbidden in pinned comparison')) if event in ('socket.connect','socket.bind') else None)
        import stdnum
        assert stdnum.__version__=='2.2'
        result={'version':stdnum.__version__,'runtime':sys.version,'modules':{},'values':{}}
        for identity,inputs in json.load(open(sys.argv[2])).items():
            mod=importlib.import_module('stdnum.'+identity);path=Path(mod.__file__).resolve();assert path.is_relative_to(base)
            result['modules'][identity]={'file':str(path),'sha256':hashlib.sha256(path.read_bytes()).hexdigest()}
            result['values'][identity]=[]
            for value in inputs:
                try: compact=mod.compact(value)
                except Exception as error: compact={'exception':type(error).__name__}
                try: validated=mod.validate(value);error=None
                except Exception as exc: validated=None;error=type(exc).__name__
                result['values'][identity].append({'input':value,'valid':mod.is_valid(value),'compact':compact,'validated':validated,'error':error})
        print(json.dumps(result,ensure_ascii=False))
    '''
    js_code = r'''
        const fs=require('fs'),path=require('path'),crypto=require('crypto'),net=require('net'),http=require('http'),https=require('https');
        net.Socket.prototype.connect=function(){throw Error('Network forbidden in pinned comparison')};
        http.request=https.request=function(){throw Error('Network forbidden in pinned comparison')};global.fetch=function(){throw Error('Network forbidden in pinned comparison')};
        const base=path.resolve(process.argv[1]),inputs=JSON.parse(fs.readFileSync(process.argv[2],'utf8')),result={version:JSON.parse(fs.readFileSync(path.join(base,'package.json'),'utf8')).version,runtime:process.version,modules:{},values:{}};
        if(result.version!=='1.16.0')throw Error('Wrong JS version');
        for(const [identity,values] of Object.entries(inputs)){
            const file=require.resolve(path.join(base,'lib/cjs',identity.replace('.','/')+'.js'));if(!file.startsWith(base+'/'))throw Error('Wrong JS source');const mod=require(file);
            result.modules[identity]={file,sha256:crypto.createHash('sha256').update(fs.readFileSync(file)).digest('hex')};result.values[identity]=[];
            for(const input of values){const value=mod.validate(input);let compact;try{compact=mod.compact(input)}catch(error){compact={exception:error.constructor.name}}
                result.values[identity].push({input,valid:value.isValid,compact,validated:value.compact??null,error:value.error?.constructor.name??null});}
        }console.log(JSON.stringify(result));
    '''
    php_code = r'''<?php
        declare(strict_types=1);
        require $argv[1].'/vendor/autoload.php';
        $inputs=json_decode(file_get_contents($argv[2]),true,flags:JSON_THROW_ON_ERROR);$result=['version'=>PHP_VERSION,'modules'=>[],'values'=>[]];
        foreach(['br.cpf'=>Stdnum\BR\Cpf::class,'br.cnpj'=>Stdnum\BR\Cnpj::class] as $id=>$class){
            $file=(new ReflectionClass($class))->getFileName();if(!str_starts_with($file,$argv[1].'/src/'))throw new RuntimeException('Wrong PHP source');$result['modules'][$id]=['file'=>$file,'sha256'=>hash_file('sha256',$file)];$result['values'][$id]=[];
            foreach($inputs[$id] as $input){$parsed=$class::tryParse($input);$reason=$class::check($input);$result['values'][$id][]=['input'=>$input,'valid'=>$class::isValid($input),'compact'=>$parsed?->compact(),'error'=>$reason?->value];}
        }echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    '''
    (work / 'php-probe.php').write_text(php_code)
    commands = {'python': ['python3', '-c', textwrap.dedent(python_code), str(work / 'python'), str(work / 'inputs.json')],
                'javascript': ['node', '-e', js_code, str(work / 'javascript'), str(work / 'inputs.json')],
                'php': [args.php, str(work / 'php-probe.php'), str(repo), str(work / 'inputs.json')]}
    with ThreadPoolExecutor(max_workers=3) as pool:
        results = dict(pool.map(lambda item: (item[0], json.loads(checked_run(item[1], work, env, work / (item[0] + '.log')))), commands.items()))
    controls = [(project, identity, good, bad) for project in ['python', 'javascript']
                for identity, good, bad in [('br.cpf', '00000000191', '00000000192'),
                                             ('br.cnpj', '12345678000195', '00000000000192')]]
    for project, identity, good, bad in controls:
        rows = {row['input']: row for row in results[project]['values'][identity]}
        if rows[good]['valid'] is not True or rows[bad]['valid'] is not False:
            raise ValueError('The pinned oracle does not discriminate: ' + project + ':' + identity)
    comparisons = {}
    for identity, rows in cases.items():
        actual = results['php']['values'][identity]
        if len(actual) != len(rows) or any(row['input'] != native['input'] or row['valid'] != native['valid'] or row.get('reason') != native['error'] for row, native in zip(rows, actual)):
            raise ValueError('PHP differs from independent source-first expectations: ' + identity)
        for project in ['python', 'javascript']:
            other = results[project]['values'][identity]
            if [row['input'] for row in other] != inputs[identity]:
                raise ValueError('Incomplete oracle population: ' + project + ':' + identity)
            differences = [row for row, native in zip(other, actual) if row['valid'] != native['valid']]
            comparisons[project + ':' + identity] = {'observations': len(rows), 'verdict_differences': len(differences),
                'differences': differences, 'oracle_valid': sum(row['valid'] for row in other), 'php_valid': sum(row['valid'] for row in actual),
                'canonical_differences_on_jointly_valid': sum(row['validated'] != native['compact'] for row, native in zip(other, actual) if row['valid'] and native['valid'])}
    if before != {name: hashlib.sha256((repo / name).read_bytes()).hexdigest() for name in consumed}:
        raise ValueError('Consumed source changed during oracle observation')
    summary = {'pins': {key: pins.PINS[key] for key in ['python', 'javascript']},
               'scope': 'Bounded dev-only observations; no normative authority, semantic parity, existence or assignment claim.',
               'inputs': {key: len(rows) for key, rows in cases.items()}, 'input_sha256': hashlib.sha256((work / 'inputs.json').read_bytes()).hexdigest(),
               'source_sha256': before, 'discrimination_controls': controls, 'comparisons': comparisons, 'results': results,
               'network_during_validation': 'Python socket audit hook and JavaScript socket/http/fetch overrides forbid network.'}
    (work / 'result.json').write_text(json.dumps(summary, ensure_ascii=False, indent=2) + '\n')
    if args.export_fixtures:
        for identity, rows in cases.items():
            exported = []
            for index, row in enumerate(rows):
                exported.append({**row, 'source_reference': 'docs/reference/br.md#br-cpf-provenance' if identity == 'br.cpf' else 'docs/reference/br.md#br-cnpj-provenance',
                    'note': 'Independent source-first RFB control/format expectation; synthetic or explicitly published RFB specimen, not a holder or assignment guarantee.',
                    'oracles': {project: {'version': results[project]['version'], 'available': True, **{k: v for k, v in results[project]['values'][identity][index].items() if k != 'input'}} for project in ['python', 'javascript']}})
            (repo / 'tests/Oracle/fixtures' / (identity.replace('.', '-') + '.json')).write_text(json.dumps(exported, ensure_ascii=False, indent=2) + '\n')
    compact = {key: value for key, value in summary.items() if key not in ['results', 'comparisons']}
    compact['comparisons'] = {key: {k: v for k, v in row.items() if k != 'differences'} for key, row in comparisons.items()}
    (work / 'summary.json').write_text(json.dumps(compact, ensure_ascii=False, indent=2) + '\n')
    print(json.dumps({'inputs': summary['inputs'], 'comparisons': compact['comparisons'], 'controls': len(controls)}, indent=2))


if __name__ == '__main__':
    main()
