#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Compare fixed PAN/GSTIN probes with the pinned dev-only Python and JS oracles.

Adapts the RFC recipe and verifies the public archives through the established
inventory reader. No foreign implementation enters runtime source. Every real
arm must discriminate positive and negative controls before differences count.
These observations describe differences; they are not normative formation rules.
"""

import argparse
import importlib.util
import json
from pathlib import Path
import sys

sys.dont_write_bytecode = True
ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'tests/Integration'))
from verification_storage import checked_run, storage_environment


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--cache', required=True, type=Path)
    parser.add_argument('--out', required=True, type=Path)
    parser.add_argument('--php', default='php8.5')
    args = parser.parse_args()
    out = args.out.resolve()
    if out == ROOT or ROOT in out.parents:
        raise RuntimeError('Use a fresh temporary directory outside the repository')
    out.mkdir(parents=True, exist_ok=False)
    env = storage_environment(out, max_work_bytes=32 * 1024**2, max_output_bytes=1024**2)
    spec = importlib.util.spec_from_file_location('pinned_inventory', ROOT / 'tests/Oracle/build-py-js-coverage.py')
    inventory = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(inventory)
    for oracle in ['python', 'javascript']:
        files = inventory.archive(args.cache.resolve(), oracle, False)
        for name, data in files.items():
            if (oracle == 'python' and name.startswith('stdnum/')) or (oracle == 'javascript' and name.startswith('lib/cjs/')):
                target = out / oracle / name
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes(data)

    # The two synthetic positive controls only discriminate actual execution.
    # The GSTIN control is not presented as a qualified normative check vector.
    php = r'''require 'vendor/autoload.php';
require 'tests/IN/Pan/TestVectors.php'; require 'tests/IN/Gstin/TestVectors.php';
$inputs=[
 'pan'=>array_values(array_unique(array_merge(Stdnum\Tests\IN\Pan\TestVectors::ACCEPTED,Stdnum\Tests\IN\Pan\TestVectors::REJECTED,['AAAPA0001A','!',' aaapa0001a ']))),
 'gstin'=>array_values(array_unique(array_merge(Stdnum\Tests\IN\Gstin\TestVectors::ACCEPTED,Stdnum\Tests\IN\Gstin\TestVectors::REJECTED,Stdnum\Tests\IN\Gstin\TestVectors::UNSUPPORTED,['27AAAPA0001A1Z6','!',' 27aaapa0001a1z6 ']))),
];
$classes=['pan'=>Stdnum\IN\Pan::class,'gstin'=>Stdnum\IN\Gstin::class];$result=[];
foreach($classes as $type=>$class){$rows=[];foreach($inputs[$type] as $input)$rows[]=[$input,$class::isValid($input)];
$result[$type]=['path'=>(new ReflectionClass($class))->getFileName(),'rows'=>$rows];}
echo json_encode($result,JSON_THROW_ON_ERROR);'''
    native = json.loads(checked_run([args.php, '-r', php], ROOT, env, out / 'php.log'))
    assert Path(native['pan']['path']).resolve() == ROOT / 'src/IN/Pan.php'
    assert Path(native['gstin']['path']).resolve() == ROOT / 'src/IN/Gstin.php'
    inputs = {kind: [row[0] for row in result['rows']] for kind, result in native.items()}
    (out / 'inputs.json').write_text(json.dumps(inputs))

    python = '''import sys,json,pathlib,importlib
def audit(event,args):
 if event in ('socket.connect','socket.bind'): raise RuntimeError('Network prohibited during oracle execution')
sys.addaudithook(audit)
base=pathlib.Path(sys.argv[1]).resolve();sys.path.insert(0,str(base))
inputs=json.loads(pathlib.Path(sys.argv[2]).read_text());result={}
for kind,values in inputs.items():
 module=importlib.import_module('stdnum.in_.'+kind)
 assert pathlib.Path(module.__file__).resolve().is_relative_to(base)
 result[kind]={'path':module.__file__,'rows':[[v,module.is_valid(v)] for v in values]}
print(json.dumps(result))
'''
    js = '''const fs=require('fs'),path=require('path'),net=require('net');
net.Socket.prototype.connect=function(){throw Error('Network prohibited during oracle execution');};
const base=path.resolve(process.argv[1]),inputs=JSON.parse(fs.readFileSync(process.argv[2],'utf8')),result={};
for(const [kind,values]of Object.entries(inputs)){
const file=path.join(base,'lib/cjs/in/'+kind+'.js'),module=require(file);
result[kind]={path:require.resolve(file),rows:values.map(v=>[v,module.validate(v).isValid])};}
console.log(JSON.stringify(result));
'''
    compared = {
        'php': native,
        'python': json.loads(checked_run([sys.executable, '-c', python, str(out / 'python'), str(out / 'inputs.json')], ROOT, env, out / 'python.log')),
        'javascript': json.loads(checked_run(['node', '-e', js, str(out / 'javascript'), str(out / 'inputs.json')], ROOT, env, out / 'javascript.log')),
    }
    differences = []
    for kind, values in inputs.items():
        control = 'AAAPA0001A' if kind == 'pan' else '27AAAPA0001A1Z6'
        for name, arm in compared.items():
            rows = arm[kind]['rows']
            assert [row[0] for row in rows] == values, (kind, name)
            assert {type(row[1]) for row in rows} == {bool}, (kind, name)
            by_value = dict(rows)
            assert by_value[control] is True and by_value['!'] is False, (kind, name)
        for index, value in enumerate(values):
            verdicts = {name: arm[kind]['rows'][index][1] for name, arm in compared.items()}
            if len(set(verdicts.values())) > 1:
                differences.append(dict(type=kind, input=value, **verdicts))
    result = dict(status='PASS', inputs={kind: len(values) for kind, values in inputs.items()},
                  oracle_discrimination=True, pins={key: inventory.PINS[key] for key in ['python', 'javascript']},
                  arms=compared, differences=differences)
    (out / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps(dict(status='PASS', inputs=result['inputs'], differences=differences)))


if __name__ == '__main__':
    main()
