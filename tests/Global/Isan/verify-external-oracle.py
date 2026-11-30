#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Dev-only python-stdnum oracle; LGPL source stays outside the package.

Supply an unmodified external source tree (e.g. extracted PyPI2.2 sdist).
This runner reads numeric fixtures, imports the oracle in an isolated process,
and proves its own comparison fails on an appended always-valid oracle fault.
It neither distributes nor transcribes the oracle implementation.
"""
import argparse
import hashlib
import json
import os
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent


def child(root):
    sys.path.insert(0, str(root))
    from stdnum import isan
    import stdnum
    actual = Path(isan.__file__).resolve()
    assert actual == root/'stdnum/isan.py', 'Wrong oracle source tree'
    native = json.loads((HERE/'native.generated.json').read_text())
    faker = json.loads((HERE/'faker.generated.json').read_text())
    checks = 0

    def verify(value, expected):
        nonlocal checks
        checks += 1
        observed = isan.is_valid(value)
        assert observed is expected, ('ISAN oracle behavioral mismatch', value, expected, observed)

    positive = [row['value'] for row in native['official_examples']]
    positive += [row['value'] for rows in native['controls'].values() for row in rows]
    positive += sum(native['positional'].values(), [])
    positive += [row['value'] for row in native['version_boundaries']]
    positive += sum(native['body_endpoints'].values(), [])
    positive += [row[key] for row in faker['rows'] for key in ['isan', 'visan']]
    assert len(positive) == 4744
    for value in positive:
        verify(value, True)
    alternatives = 0
    for rows in native['controls'].values():
        for row in rows:
            for control in '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ':
                verify(row['value'][:-1] + control, control == row['control'])
                alternatives += 1
    # Recalculate neither control; changing a single body digit must be rejected.
    substitutions = 0
    for raw in ['B159D8FA01240000K', '000000003A8D0000Z000000006']:
        for index, original in enumerate(raw):
            if index in [16, 25]:
                continue
            for digit in '0123456789ABCDEF':
                if digit != original:
                    verify(raw[:index] + digit + raw[index+1:], False)
                    substitutions += 1
    for row in native['source_discrepancies']:
        verify(row['printed'], False)
        verify(row['computed'], True)
    # An explicitly different input surface, never a PHP acceptance expectation.
    unchecked = {value: isan.is_valid(value) for value in ['B159D8FA01240000', '000000003A8D000000000000']}
    return {'status':'PASS','oracle':'python-stdnum','version':stdnum.__version__,
            'oracle_path':str(actual),'oracle_sha256':hashlib.sha256(actual.read_bytes()).hexdigest(),
            'checks':checks,'positive_values':len(positive),'control_alternatives':alternatives,
            'body_substitutions':substitutions,'source_discrepancies':len(native['source_discrepancies']),
            'unchecked_input_surface_difference':unchecked}


def run(root, out, name, expected):
    command = [sys.executable,str(Path(__file__).resolve()),'--oracle-root',str(root),'--child']
    result = subprocess.run(command,capture_output=True,text=True,env={**os.environ,'PYTHONDONTWRITEBYTECODE':'1'},timeout=120)
    (out/(name+'.log')).write_text(result.stdout+result.stderr)
    data = json.loads(result.stdout) if result.returncode == 0 else None
    if expected:
        assert result.returncode == 0 and data['status'] == 'PASS' and data['positive_values'] == 4744
        assert data['checks'] == 7944 and data['body_substitutions'] == 600
    else:
        assert result.returncode != 0 and 'ISAN oracle behavioral mismatch' in result.stderr
        assert 'SyntaxError' not in result.stderr and 'ImportError' not in result.stderr
    return {'command':command,'exit':result.returncode,'observation':data,'behavioral_assertion':not expected}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--oracle-root',type=Path,required=True)
    parser.add_argument('--out',type=Path)
    parser.add_argument('--child',action='store_true')
    args = parser.parse_args()
    root = args.oracle_root.resolve()
    assert (root/'stdnum/isan.py').is_file()
    if args.child:
        print(json.dumps(child(root)))
        return
    assert args.out is not None
    out = args.out.resolve()
    assert not out.is_relative_to(HERE.parents[2]), 'Oracle evidence belongs outside the package'
    out.mkdir(parents=True,exist_ok=False)
    before = (root/'stdnum/isan.py').read_bytes()
    baseline = run(root,out,'baseline',True)
    applied = before + b'\n\n# Local verification fault: reject no input.\ndef is_valid(number):\n    return True\n'
    path = root/'stdnum/isan.py'
    mode = path.stat().st_mode
    try:
        path.write_bytes(applied)
        assert path.read_bytes() == applied and path.stat().st_mode == mode
        red = run(root,out,'always-valid-oracle-red',False)
    finally:
        path.write_bytes(before)
        assert path.read_bytes() == before and path.stat().st_mode == mode
    restored = run(root,out,'restored',True)
    record = {'status':'PASS','baseline':baseline,'proven_fault':{'applied_readback':True,
              'before_sha256':hashlib.sha256(before).hexdigest(),'applied_sha256':hashlib.sha256(applied).hexdigest(),
              'restored_sha256':hashlib.sha256(path.read_bytes()).hexdigest(),'red':red,'restored':restored}}
    (out/'result.json').write_text(json.dumps(record,indent=2)+'\n')
    print(json.dumps({'status':'PASS','checks':baseline['observation']['checks'],'positive_values':4744,
                      'oracle_version':baseline['observation']['version'],'applied_fault_rejected':True,'exact_restore':True}))


if __name__ == '__main__':
    main()
