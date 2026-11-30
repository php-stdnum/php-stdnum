#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Run the independent dev-only python-stdnum2.2 oracle without installing it.

Pass an externally acquired, qualified source directory with --oracle-path.
No oracle source is copied, translated or bundled into this MIT repository.
The source-first fixture remains normative; this writes only execution evidence.
"""
import argparse
import hashlib
import importlib
import json
from pathlib import Path
import sys

HERE = Path(__file__).resolve().parent


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--oracle-path', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--snapshot-entry', type=Path, help='Also emit only the reproducible us-rtn oracle snapshot entry')
    args = parser.parse_args()
    oracle = args.oracle_path.resolve()
    sys.dont_write_bytecode = True
    sys.path.insert(0, str(oracle))
    package = importlib.import_module('stdnum')
    module = importlib.import_module('stdnum.us.rtn')
    path = Path(module.__file__).resolve()
    assert path.is_relative_to(oracle) and package.__version__ == '2.2'
    fixture = HERE/'../../Oracle/fixtures/us-rtn.json'
    rows = json.loads(fixture.read_text())
    observations = []
    differences = {}
    for row in rows:
        raw = row['input']
        actual = module.is_valid(raw)
        difference = None
        if actual != row['valid']:
            if raw.isascii() and raw.isdigit() and len(raw) == 9 and row.get('reason') == 'invalid_component':
                difference = 'prefix_domain'
            elif raw != raw.strip() and module.is_valid(raw.strip()):
                difference = 'outer_whitespace'
            elif raw == '０76401251' and module.compact(raw) == '076401251':
                difference = 'fullwidth_normalization'
            else:
                difference = 'UNEXPLAINED'
            differences[difference] = differences.get(difference, 0) + 1
        observations.append({'input': raw, 'fixture_valid': row['valid'], 'python_valid': actual, 'difference': difference})
    result = {'status': 'PASS' if 'UNEXPLAINED' not in differences else 'FAIL', 'python_stdnum': package.__version__,
              'module': 'stdnum.us.rtn', 'module_path': str(path),
              'module_sha256': hashlib.sha256(path.read_bytes()).hexdigest(),
              'fixture_sha256': hashlib.sha256(fixture.read_bytes()).hexdigest(),
              'rows': len(rows), 'agreements': len(rows)-sum(differences.values()),
              'differences': differences, 'observations': observations}
    args.out.write_text(json.dumps(result, indent=2)+'\n')
    if args.snapshot_entry:
        entry = {'module': ['us.rtn'], 'measured_on': '2026-11-12',
                 'method': 'Actual python-stdnum2.2 is_valid per source-first us-rtn fixture row; compare-python.py. Archive e95fcfa858a703d4a40130cb3eaac133c60d8808a7f3c98efeedac968c2479b9; module '+result['module_sha256']+'.',
                 'source_rows': len(rows),
                 'verdicts': {row['input']: row['python_valid'] for row in observations}}
        args.snapshot_entry.write_text(json.dumps(entry, indent=1)+'\n')
    print(json.dumps({key: value for key, value in result.items() if key != 'observations'}))
    assert result['status'] == 'PASS'


if __name__ == '__main__':
    main()
