#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove source-equation and Oracle fixture builders reject physical defects."""
from pathlib import Path
import argparse
import hashlib
import json
import subprocess


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('output', type=Path)
    args = parser.parse_args()
    root = Path(__file__).resolve().parents[3]
    out = args.output.resolve()
    assert out != root and root not in out.parents
    out.mkdir(parents=True, exist_ok=False)
    tree = out / 'physical'
    files = ['tests/NO/PersonIdentifiers/build-vectors.py', 'tests/NO/PersonIdentifiers/vectors.json', 'tests/Oracle/build-no-person-fixtures.py', 'tests/Oracle/fixtures/no-dnummer.json', 'tests/Oracle/fixtures/no-fodselsnummer.json']
    for relative in files:
        target = tree / relative
        target.parent.mkdir(parents=True, exist_ok=True)
        original = (root / relative).read_bytes()
        target.write_bytes(original)
        assert target.read_bytes() == original and not target.is_symlink()
    results = []
    for name, relative, old, new in [
        ('equation', files[0], b'W1 = (3, 7, 6, 1, 8, 9, 4, 5, 2)', b'W1 = (2, 7, 6, 1, 8, 9, 4, 5, 2)'),
        ('oracle-verdict', files[2], b"'valid': valid,", b"'valid': not valid,"),
    ]:
        path = tree / relative
        original = path.read_bytes()
        assert original.count(old) == 1
        control = subprocess.run(['python3', str(path), '--check'], capture_output=True)
        assert control.returncode == 0
        changed = original.replace(old, new)
        try:
            path.write_bytes(changed)
            assert path.read_bytes() == changed and changed != original
            child = subprocess.run(['python3', str(path), '--check'], capture_output=True)
            (out / (name + '-red.log')).write_bytes(child.stdout + child.stderr)
            assert child.returncode != 0 and b'AssertionError' in child.stderr
        finally:
            path.write_bytes(original)
            assert path.read_bytes() == original
        restored = subprocess.run(['python3', str(path), '--check'], capture_output=True)
        assert restored.returncode == 0
        (out / (name + '-restored.log')).write_bytes(restored.stdout + restored.stderr)
        results.append({'control': name, 'applied_readback': True, 'before_sha256': hashlib.sha256(original).hexdigest(), 'applied_sha256': hashlib.sha256(changed).hexdigest(), 'exact_restoration': True, 'restored_green': True})
    assert all((tree / relative).read_bytes() == (root / relative).read_bytes() for relative in files)
    (out / 'results.json').write_text(json.dumps(results, indent=2) + '\n')
    print(len(results), 'physical builder controls discriminate and restore')


if __name__ == '__main__':
    main()
