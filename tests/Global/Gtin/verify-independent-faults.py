#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove the independent GS1 fixture verifier discriminates in a physical copy.

python3 tests/Global/Gtin/verify-independent-faults.py --out=FRESH_EXTERNAL_DIRECTORY
No production source, catalogue or network lookup is used or altered.
"""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', type=Path, required=True)
    args = parser.parse_args()
    here = Path(__file__).resolve().parent
    repo, output = here.parents[2], args.out.resolve()
    if output.exists() or output == repo or repo in output.parents:
        raise RuntimeError('Use a fresh physical output outside the repository.')
    output.mkdir(parents=True)
    tree = output / 'physical'
    fixtures = tree / 'tests/Global/Gtin'
    fixtures.mkdir(parents=True)
    hashes, modes = {}, {}
    sha = lambda data: hashlib.sha256(data).hexdigest()
    for name in ['native.generated.json', 'faker.generated.json', 'observed-products.json']:
        source, target = here / name, fixtures / name
        if source.is_symlink() or not source.is_file():
            raise RuntimeError('The independent source fixture must be a physical file.')
        shutil.copy2(source, target)
        hashes[name], modes[name] = sha(source.read_bytes()), source.stat().st_mode & 0o777
        if target.read_bytes() != source.read_bytes() or target.stat().st_mode & 0o777 != modes[name]:
            raise RuntimeError('Independent fixture copy did not read back exactly.')
    script = here / 'verify-independent.mjs'
    verifier_sha256 = sha(script.read_bytes())

    def run(label):
        child = subprocess.run(['node', str(script), str(tree)], capture_output=True)
        (output / (label + '.stdout')).write_bytes(child.stdout)
        (output / (label + '.stderr')).write_bytes(child.stderr)
        return child

    def green(label):
        child = run(label)
        if child.returncode or child.stderr:
            raise RuntimeError('The complete independent fixture control failed.')
        result = json.loads(child.stdout)
        if result['independent_checks'] != 8315 or result['seeded_rows'] != 8032 or result['fixture_sha256'] != hashes:
            raise RuntimeError('The independent positive fixture population changed.')
        return result

    healthy = green('healthy')
    rows = []
    for label in ['incorrect-official-control', 'missing-official-example', 'duplicate-seed',
                  'stale-schema', 'incorrect-padding']:
        name = 'faker.generated.json' if label == 'duplicate-seed' else 'native.generated.json'
        path = fixtures / name
        original = path.read_bytes()
        document = json.loads(original)
        if label == 'incorrect-official-control':
            document['official_examples'][0]['value'] = '95200003'
        elif label == 'missing-official-example':
            document['official_examples'].pop()
        elif label == 'duplicate-seed':
            document['cases'][0]['rows'][1999] = document['cases'][0]['rows'][1998]
        elif label == 'stale-schema':
            document['schema_version'] = 2
        else:
            document['padding_pairs'][0]['padded'] = '10000095200002'
        damaged = (json.dumps(document, indent=2) + '\n').encode()
        try:
            path.write_bytes(damaged)
            if path.read_bytes() != damaged or damaged == original:
                raise RuntimeError('The actual fixture fault did not apply.')
            red = run(label + '-applied')
            if red.returncode == 0 or b'AssertionError' not in red.stderr or b'SyntaxError' in red.stderr:
                raise RuntimeError('A fixture fault did not produce a genuine assertion failure.')
        finally:
            path.write_bytes(original)
            if path.read_bytes() != original:
                raise RuntimeError('Fixture restoration was not exact.')
        restored = green(label + '-restored')
        rows.append({'control': label, 'fixture': name, 'assertion_red': True, 'exit': red.returncode,
                     'before_sha256': sha(original), 'applied_sha256': sha(damaged),
                     'applied_readback': True, 'restored_exactly': True,
                     'restored_checks': restored['independent_checks']})
    if any(sha((fixtures / n).read_bytes()) != h or (fixtures / n).stat().st_mode & 0o777 != modes[n]
           or sha((here / n).read_bytes()) != h for n, h in hashes.items()) or sha(script.read_bytes()) != verifier_sha256:
        raise RuntimeError('A source fixture, physical byte/mode or verifier changed.')
    result = {'passed': True, 'healthy': healthy, 'controls': rows,
              'verifier_sha256': verifier_sha256, 'source_bytes_unchanged': True,
              'physical_fixture_modes_restored': True}
    (output / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({'passed': True, 'controls': len(rows), 'checks_restored_each': 8315}))


if __name__ == '__main__':
    main()
