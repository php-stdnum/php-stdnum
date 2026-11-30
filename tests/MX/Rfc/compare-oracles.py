#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Compare fixed RFC probes with pinned dev-only oracles; no taxpayer lookup.

The shared inventory reader verifies both public archives before extraction.
Only return values are compared; no foreign implementation is copied to src/.
The extracted libraries and bounded observations belong in a disposable workspace.
"""

import argparse
import importlib.util
import json
from pathlib import Path
import sys

sys.dont_write_bytecode = True
ROOT = Path(__file__).resolve().parents[3]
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

    php = r'''require 'vendor/autoload.php'; require 'tests/MX/Rfc/TestVectors.php';
$inputs=array_values(array_unique(array_merge(Stdnum\Tests\MX\Rfc\TestVectors::ACCEPTED,Stdnum\Tests\MX\Rfc\TestVectors::REJECTED,['!'])));
$rows=[]; foreach($inputs as $input) $rows[]=[$input,Stdnum\MX\Rfc::isValid($input)];
echo json_encode(['path'=>(new ReflectionClass(Stdnum\MX\Rfc::class))->getFileName(),'rows'=>$rows],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);'''
    native = json.loads(checked_run([args.php, '-r', php], ROOT, env, out / 'php.log'))
    assert Path(native['path']).resolve() == ROOT / 'src/MX/Rfc.php'
    inputs = [row[0] for row in native['rows']]
    (out / 'inputs.json').write_text(json.dumps(inputs, ensure_ascii=False))

    python = '''import sys,json,pathlib
def audit(event,args):
 if event in ('socket.connect','socket.bind'): raise RuntimeError('Network prohibited during oracle execution')
sys.addaudithook(audit)
base=pathlib.Path(sys.argv[1]).resolve();sys.path.insert(0,str(base))
from stdnum.mx import rfc
assert pathlib.Path(rfc.__file__).resolve().is_relative_to(base)
inputs=json.loads(pathlib.Path(sys.argv[2]).read_text())
print(json.dumps({'path':rfc.__file__,'rows':[[v,rfc.is_valid(v)] for v in inputs]},ensure_ascii=False))
'''
    js = '''const fs=require('fs'),path=require('path'),net=require('net');
net.Socket.prototype.connect=function(){throw Error('Network prohibited during oracle execution');};
const base=path.resolve(process.argv[1]),file=path.join(base,'lib/cjs/mx/rfc.js'),rfc=require(file);
const inputs=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
console.log(JSON.stringify({path:require.resolve(file),rows:inputs.map(v=>[v,rfc.validate(v).isValid])}));
'''
    compared = {
        'php': native,
        'python': json.loads(checked_run([sys.executable, '-c', python, str(out / 'python'), str(out / 'inputs.json')], ROOT, env, out / 'python.log')),
        'javascript': json.loads(checked_run(['node', '-e', js, str(out / 'javascript'), str(out / 'inputs.json')], ROOT, env, out / 'javascript.log')),
    }
    for name, result in compared.items():
        assert [row[0] for row in result['rows']] == inputs, name
        values = dict(result['rows'])
        # Each real arm must discriminate the authority's legal-entity specimen
        # from a forbidden punctuation input before any comparison is credited.
        assert values['EXT990101NI4'] is True and values['!'] is False, name
        assert {type(row[1]) for row in result['rows']} == {bool}, name
    differences = [
        {'input': value, **{name: result['rows'][index][1] for name, result in compared.items()}}
        for index, value in enumerate(inputs)
        if len({result['rows'][index][1] for result in compared.values()}) > 1
    ]
    result = {'status': 'PASS', 'inputs': len(inputs), 'oracle_discrimination': True,
              'pins': {key: inventory.PINS[key] for key in ['python', 'javascript']},
              'arms': compared, 'differences': differences}
    (out / 'result.json').write_text(json.dumps(result, indent=2, ensure_ascii=False) + '\n')
    print(json.dumps({'status': 'PASS', 'inputs': len(inputs), 'differences': differences}, ensure_ascii=False))


if __name__ == '__main__':
    main()
