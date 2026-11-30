#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Render the LEI fixture from frozen independent expectations, never PHP output.

This is a source-adjudicated fixture, not a measured third-party oracle result.
"""
import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]


def render():
    native = json.loads((ROOT / 'tests/Global/Lei/native.generated.json').read_bytes())
    if (native['id'] != 'global.lei' or len(native['synthetic_positives']) != 42
            or len(native['residues']) != 97 or len(native['legacy_equivalents']) != 3):
        raise ValueError('The complete independently frozen native fixture is required')
    values = [native['published_anchor']['value']]
    values += [r['value'] for r in native['synthetic_positives'] + native['residues'] + native['legacy_equivalents']]
    values += ['506700ge1g29325qx363', ' \t506700GE1G29325QX363\r\n']
    rows = [{'input': v, 'valid': True,
             'note': 'Published GLEIF anchor or independently constructed arithmetic/input-policy vector; '
                     'historical compatibility and source periods in global Legal Entity Identifier; no assignment or oracle-run claim.'}
            for v in values]
    negatives = [('', 'invalid_format'), ('506700GE1G29325QX36', 'invalid_length'),
                 ('506700GE1G29325QX3630', 'invalid_length'), ('0', 'invalid_length'),
                 ('506700GE1G29325QX364', 'invalid_checksum'), ('506701GE1G29325QX363', 'invalid_checksum'),
                 ('00000000000000000000', 'invalid_checksum'), ('506700GE1G29325QX3A3', 'invalid_format'),
                 ('5067 00 GE1G29325QX3 63', 'invalid_format'), ('506700GE1G29325QX3-3', 'invalid_format'),
                 ('\u00a0506700GE1G29325QX363', 'invalid_format'), ('\x00506700GE1G29325QX363', 'invalid_format')]
    rows += [{'input': v, 'valid': False, 'reason': reason,
              'note': 'Independently frozen grammar, width or control failure; no third-party oracle execution.'}
             for v, reason in negatives]
    return (json.dumps(rows, indent=4, ensure_ascii=True) + '\n').encode()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    target = Path(__file__).with_name('fixtures') / 'global-lei.json'
    expected = render()
    if args.check:
        if not target.is_file() or target.read_bytes() != expected:
            raise SystemExit('Source-derived LEI oracle fixture is missing or stale')
    else:
        target.write_bytes(expected)
    print('global-lei.json: 157 source-adjudicated rows; no external oracle execution')


if __name__ == '__main__':
    main()
