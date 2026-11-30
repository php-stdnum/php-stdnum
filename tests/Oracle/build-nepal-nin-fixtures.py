#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build synthetic NIN field and presentation boundaries from Nepal national identity number."""
import argparse
import json
from pathlib import Path


def cases():
    # Distinguish every position and retain zeroes, including the unverified control.
    for i in range(10):
        yield '0' * i + '7' + '0' * (9 - i), None
    for digit in '0123456789':
        yield '000004200' + digit, None
        yield '000-004-200-' + digit, None
    for length in (1, 9, 11, 16, 128):
        yield '1' * length, 'invalid_length'
    for spelling in ('', ' ', '000 004 200 7', '000/004/200/7', '0-000-042-007',
                     '000-004-20-07', '000004-200-7', '000-0042007', '00-00-04-2007',
                     '000-004-200-7\n', '0000042007\0', '000004200７', '000004200X',
                     '000--004-200-7', '000–004–200–7'):
        yield spelling, 'invalid_format'


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    path = Path(__file__).with_name('fixtures') / 'np-nid.json'
    rows = [dict(input=text, valid=reason is None, reason=reason, source_reference='docs/reference/np.md#np-nid-provenance')
            for text, reason in cases()]
    previous = json.loads(path.read_text()) if path.exists() else []
    if args.check:
        if [{k: v for k, v in row.items() if k != 'oracles'} for row in previous] != rows:
            raise SystemExit('Nepal NIN fixture drift')
    else:
        measured = {row['input']: row['oracles'] for row in previous if 'oracles' in row}
        for row in rows:
            if row['input'] in measured:
                row['oracles'] = measured[row['input']]
        path.write_text(json.dumps(rows, ensure_ascii=False, indent=4) + '\n')
