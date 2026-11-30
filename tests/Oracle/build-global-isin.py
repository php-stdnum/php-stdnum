#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-adjudicated ISIN fixtures; frozen independent vectors, no PHP/oracle execution."""
import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SOURCE = ROOT / 'tests/Global/Isin/native.generated.json'
OUTPUT = Path(__file__).parent / 'fixtures/global-isin.json'


def build():
    source = json.loads(SOURCE.read_text())
    rows = []
    note = 'Independent formation/prefix/control vector; International Securities Identification Number scopes international checks. No assignment or external-oracle-run claim.'
    for key in ['synthetic_positives', 'published_control_examples', 'approved_prefixes']:
        for row in source[key]:
            rows.append({'input': row['value'], 'valid': True, 'note': note})
    for row in source['unqualified_prefixes']:
        rows.append({'input': row['value'], 'valid': False, 'reason': 'invalid_component', 'note': note})
    for row in source['controls']:
        wrong = row['value'][:-1] + str((row['control'] + 1) % 10)
        rows.append({'input': wrong, 'valid': False, 'reason': 'invalid_checksum', 'note': note})
    if len(rows) != 730:
        raise ValueError('ISIN fixture population changed')
    return json.dumps(rows, ensure_ascii=False, indent=4) + '\n'


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    content = build().encode()
    if args.check:
        if not OUTPUT.exists() or OUTPUT.read_bytes() != content:
            raise SystemExit('ISIN source-adjudicated fixture is missing or stale')
    else:
        OUTPUT.write_bytes(content)
    print('730 independently expected ISIN fixture rows')


if __name__ == '__main__':
    main()
