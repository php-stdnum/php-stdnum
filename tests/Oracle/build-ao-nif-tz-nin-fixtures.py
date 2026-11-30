#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Synthetic boundaries for AGT's decimal NIF and NIDA's NIN (Angolan decimal tax registration number / Tanzanian national identification number)."""
import argparse
import json
from pathlib import Path


def decimal_boundaries(width):
    for length in (1, width - 1, width + 1, 128):
        yield '2' * length, 'invalid_length'
    for position in range(width):
        yield '0' * position + 'X' + '0' * (width - position - 1), 'invalid_format'
    for text in ('', '0' * width + '\n', '\x00' + '7' * (width - 1),
                 '７' * width, ' ' + '1' * width, '1' * width + ' '):
        yield text, 'invalid_format'


def nif():
    # Decree 61/04 arts 4–5: three office digits, five serial digits and a
    # final digit in the independent personal-trade, corporate and exempt series.
    for series in '257':
        for last in '0123456789':
            yield series + '000' + '00042' + last, None
    # Art. 5 of 245/21 gives no universal prefix for all AGT assignments.
    yield '0000000042', None
    yield '500 000 042 1', 'invalid_format'
    yield '500-000-0421', 'invalid_format'
    yield '000000000XX000', 'invalid_format'  # Outside the numeric profile.
    yield from decimal_boundaries(10)


def nin():
    # NIDA field width and printed 8-5-5-2 grouping. The non-calendar
    # opening, empty allocations and every terminal position are intentional.
    for first in ('00000000', '19000229', '20000229', '99999999'):
        for last in ('00', '17', '99'):
            pieces = [first, '00000', '00042', last]
            yield ''.join(pieces), None
            yield '-'.join(pieces), None
    for spelling in ('00000000-00000-0004-200', '0000000-000000-00042-00',
                     '00000000 00000 00042 00', '00000000–00000–00042–00',
                     '00000000-0000000042-00', '00000000-00000-00042-00\n',
                     '00000000-00000-00042-0X'):
        yield spelling, 'invalid_format'
    yield from decimal_boundaries(20)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, source_reference, population in [('tz-nin', 'docs/reference/tz.md#tz-nin-provenance', nin), ('ao-nif', 'docs/reference/ao.md#ao-nif-provenance', nif)]:
        path = Path(__file__).with_name('fixtures') / (name + '.json')
        existing = json.loads(path.read_text()) if path.exists() else []
        oracles = {r['input']: r['oracles'] for r in existing if 'oracles' in r}
        rows = []
        for value, reason in population():
            row = dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
            if value in oracles:
                row['oracles'] = oracles[value]
            rows.append(row)
        assert len(rows) == len({r['input'] for r in rows})
        encoded = json.dumps(rows, ensure_ascii=False, indent=4) + '\n'
        if args.check:
            if path.read_text() != encoded:
                raise SystemExit('Fixture drift: ' + name)
        else:
            path.write_text(encoded)
        print(name, len(rows))
