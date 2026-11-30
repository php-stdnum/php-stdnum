#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Physically discriminate the source-fixture and independent PRNG readers.

Only private fixture copies change. Source identity/edition, complete arithmetic
and positive populations must be rejected strictly before restored GREEN counts.
No prose, protected PDF, registry assignment or live service is examined.
"""
import argparse
import hashlib
import json
import shutil
import stat
import subprocess
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
NATIVE = 'tests/Global/Isni/native.generated.json'
FAKER = 'tests/Global/Isni/faker.generated.json'


def digest(data):
    return hashlib.sha256(data).hexdigest()


def change_json(key, value):
    def change(data):
        source = json.loads(data)
        source[key] = value
        return (json.dumps(source, ensure_ascii=False, indent=2) + '\n').encode()
    return change


def change_official(key, value):
    def change(data):
        source = json.loads(data)
        source['official_examples'][0][key] = value
        return (json.dumps(source, ensure_ascii=False, indent=2) + '\n').encode()
    return change


def altered_seed(data):
    source = json.loads(data)
    source['rows'][42]['isni'] = '0000000000000001'
    return (json.dumps(source, indent=2) + '\n').encode()


def truncated_seeds(data):
    source = json.loads(data)
    source['rows'] = source['rows'][:-1]
    return (json.dumps(source, indent=2) + '\n').encode()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', type=Path, required=True)
    args = parser.parse_args()
    assert not args.out.exists()
    args.out.parent.mkdir(parents=True, exist_ok=True)
    records = []
    with tempfile.TemporaryDirectory(prefix='stdnum-isni-fixture-') as temporary:
        root = Path(temporary)
        for relative in [NATIVE, FAKER, 'tests/Global/Isni/verify-independent.mjs', 'tests/Oracle/build-global-isni.py', 'tests/Oracle/fixtures/global-isni.json']:
            target = root / relative
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(ROOT / relative, target)

        def run(gate):
            command = ['node', str(root / 'tests/Global/Isni/verify-independent.mjs')] if gate == 'independent' else ['python3', str(root / 'tests/Oracle/build-global-isni.py'), '--check']
            child = subprocess.run(command, capture_output=True, text=True, timeout=30)
            return {'command': command, 'exit': child.returncode, 'stdout': child.stdout, 'stderr': child.stderr}

        def green():
            result = {gate: run(gate) for gate in ['source', 'independent']}
            assert all(row['exit'] == 0 for row in result.values())
            assert '360 rows' in result['source']['stdout']
            data = json.loads(result['independent']['stdout'])
            assert data['status'] == 'PASS' and data['seeds'] == 2008 and data['required_seeds'] == 2000 and data['checks'] == 18570
            return result

        baseline = green()
        source = json.loads((root / NATIVE).read_bytes())
        faults = [
            ('malformed-JSON-source-fixture', NATIVE, 'source', lambda data: b'{broken'),
            ('stale-2012-source-edition', NATIVE, 'source', change_json('standard', 'ISO 27729:2012')),
            ('wrong-body-width', NATIVE, 'source', change_json('body_width', 14)),
            ('wrong-control-target', NATIVE, 'source', change_json('target_remainder', 0)),
            ('reversed-ISO-weights', NATIVE, 'source', change_json('weights', list(reversed(source['weights'])))),
            ('old-incorrect-example-total', NATIVE, 'source', change_official('complete_sum', 319)),
            ('old-incorrect-example-remainder', NATIVE, 'source', change_official('remainder', 0)),
            ('misstated-official-control', NATIVE, 'source', change_official('control', 5)),
            ('missing-final-X-vector', NATIVE, 'source', change_json('controls', source['controls'][:-1])),
            ('missing-positional-vector', NATIVE, 'source', change_json('positional', source['positional'][:-1])),
            ('wrong-independent-seed-output', FAKER, 'independent', altered_seed),
            ('truncated-independent-seed-population', FAKER, 'independent', truncated_seeds),
        ]
        for name, relative, gate, mutation in faults:
            path = root / relative
            before = path.read_bytes()
            mode = stat.S_IMODE(path.stat().st_mode)
            applied = mutation(before)
            assert before != applied
            try:
                path.write_bytes(applied)
                assert path.read_bytes() == applied and stat.S_IMODE(path.stat().st_mode) == mode
                red = run(gate)
                assert red['exit'] != 0
                assert not any(marker in red['stderr'] for marker in ['SyntaxError', 'ModuleNotFoundError', 'Cannot find module', 'Traceback (most recent call last):\n  File "<frozen'])
                assert ('ValueError:' in red['stderr'] or 'JSONDecodeError:' in red['stderr'] or 'AssertionError' in red['stderr']), red
            finally:
                path.write_bytes(before)
                assert path.read_bytes() == before and stat.S_IMODE(path.stat().st_mode) == mode
            restored = green()
            records.append({'fault': name, 'classification': 'strict-data-rejection', 'file': relative,
                            'before_sha256': digest(before), 'applied_sha256': digest(applied),
                            'restored_sha256': digest(path.read_bytes()), 'mode': mode,
                            'applied_readback': True, 'red': red, 'restored_green': restored})
        final = green()
    result = {'status': 'PASS', 'baseline': baseline, 'faults': records, 'final': final, 'worktree_untouched': True}
    args.out.write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({'status': 'PASS', 'faults': len(records), 'restored_green': True}))


if __name__ == '__main__':
    main()
