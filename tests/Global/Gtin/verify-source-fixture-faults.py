#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Physically discriminate the minimal public-product extraction/fixture builder.

The supplied actual regulator HTML stays outside Git. Every mutated capture or
fixture is read back, rejected by the same complete builder, restored exactly,
and followed by a passing check. These are strict data-source rejections, not
PHP/bootstrap errors or a test of source reference prose.
"""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import sys


def sha(raw):
    return hashlib.sha256(raw).hexdigest()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--capture', required=True, type=Path)
    parser.add_argument('--retrieved-at', required=True)
    parser.add_argument('--output', required=True, type=Path)
    args = parser.parse_args()
    out = args.output.resolve()
    out.mkdir(parents=True, exist_ok=True)
    tree = out / 'physical-source-reader'
    tree.mkdir(exist_ok=False)
    own = Path(__file__).parent
    for name in ['build-observed-product.py', 'observed-products.json']:
        shutil.copy2(own / name, tree / name)
    capture = tree / 'actual-regulator.html'
    shutil.copy2(args.capture, capture)
    command = [sys.executable, str(tree / 'build-observed-product.py'), '--capture', str(capture),
               '--retrieved-at', args.retrieved_at, '--check']

    def run(label):
        result = subprocess.run(command, capture_output=True)
        (out / (label + '.out')).write_bytes(result.stdout + result.stderr)
        return {'exit': result.returncode, 'stdout': result.stdout.decode(), 'stderr': result.stderr.decode()}

    assert run('baseline')['exit'] == 0
    rows = []
    mutations = [
        ('wrong-device-identifier', capture, b'00763000274412', b'00763000274413'),
        ('wrong-issuing-agency', capture, b'GS1\n', b'HIBCC\n'),
        ('missing-device-identity-field', capture, b'Primary DI Number:', b'Unrelated Number:'),
        ('empty-page', capture, None, b''),
        ('stale-factual-fixture', tree / 'observed-products.json', b'00763000274412', b'00763000274413'),
        ('stale-version-fixture', tree / 'observed-products.json', b'Public Version 2', b'Public Version 1'),
    ]
    for name, path, before, after in mutations:
        original = path.read_bytes()
        modified = after if before is None else original.replace(before, after)
        assert modified != original, ('Fault anchor absent', name)
        try:
            path.write_bytes(modified)
            assert path.read_bytes() == modified
            red = run(name + '-red')
            assert red['exit'] != 0 and any(marker in red['stderr'] for marker in [
                'Capture is not the independently selected GS1 device record',
                'Expected one nonempty public device field', 'fixture missing or stale',
            ]), ('Source defect did not discriminate strictly', name, red)
        finally:
            path.write_bytes(original)
            assert path.read_bytes() == original
        green = run(name + '-restored')
        assert green['exit'] == 0
        rows.append({'name': name, 'before_sha256': sha(original), 'applied_sha256': sha(modified),
                     'restored_sha256': sha(path.read_bytes()), 'strict_rejection_exit': red['exit'],
                     'restored_exit': green['exit']})
    result = {'faults': rows, 'capture_sha256': sha(capture.read_bytes()), 'all_exactly_restored': True}
    (out / 'results.json').write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({'strict_source_faults': len(rows), 'exactly_restored': True}))


if __name__ == '__main__':
    main()
