#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Freeze independent tax-register fixture boundaries from North Macedonian единствен даночен број / Mozambican Número Único de Identificação Tributária / Faroese Vinnutal."""
import argparse
import json
from pathlib import Path

FORMAT = 'invalid_format'
LENGTH = 'invalid_length'
FIXTURES = Path(__file__).with_name('fixtures')


def decimal_fields(width):
    for digit in '0123456789':
        # Include both extremes of each end position. No allocation or
        # check-digit test follows merely from a decimal field specification.
        yield digit + '0' * (width - 2) + '9', None
        yield '0' * (width - 1) + digit, None
    for size in (1, width - 1, width + 1, width + 2, 128):
        yield '7' * size, LENGTH
    base = '7' * width
    for position in range(width):
        yield base[:position] + 'X' + base[position + 1:], FORMAT
    for text in ('', ' ' + base, base + ' ', base + '\n', base + '\0',
                 '+' + base, '７' * width, '٧' * width):
        yield text, FORMAT


def edb():
    yield from decimal_fields(13)
    # Thirteen positions in payment order PP53; customs also accepts the
    # country marker. Its address-field condition is not a prefix restriction.
    for lead in '03459':
        number = lead + '000000000042'
        yield number, None
        yield 'MK' + number, None
    for text in ('mk0000000000042', 'Mk0000000000042', 'MK 0000000000042',
                 'MK00000000000X2', 'MK0000000000042\n', 'MKMK0000000000042',
                 'МК0000000000042', 'MK', '0000-000000042', '000000 0000042'):
        yield text, FORMAT
    for size in (12, 14):
        yield 'MK' + '7' * size, LENGTH


def nuit():
    yield from decimal_fields(9)
    # 2003/2012 regulations specify 1 + 7 + 1. The 2018 gazette also
    # prints a corporate holder's NUIT in groups of three with single spaces.
    for number in ('000000042', '111111111', '400000023', '999999999'):
        yield number, None
        yield number[:3] + ' ' + number[3:6] + ' ' + number[6:], None
    for text in ('000 000042', '000000 042', '00 0000 042', '000  000 042',
                 ' 000 000 042', '000 000 042\n', '000 000 04X', 'X00 000 042',
                 '000 0X0 042', '000.000.042', '000-000-042', '000\u00a0000 042',
                 'MZ000000042', '1 0000000 2', '000000042/01'):
        yield text, FORMAT


def vn():
    yield from decimal_fields(6)
    # Treasury invoice field; the National Library and TAKS publish the
    # six-position compact form. P-tal and the GLN have independent fields.
    yield '000042', None
    for text in ('FO000042', '000 042', '000-042', '01.2345',
                 '000000-000', 'V-000042', '00004X'):
        yield text, FORMAT


def freeze(name, source_reference, cases, check):
    target = FIXTURES / (name + '.json')
    rows = []
    for value, reason in dict(cases).items():
        rows.append(dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference))
    old = json.loads(target.read_text()) if target.exists() else []
    if check:
        independent = [{k: v for k, v in row.items() if k != 'oracles'} for row in old]
        if independent != rows:
            raise SystemExit('Independent fixture drift: ' + name)
    else:
        observed = {r['input']: r['oracles'] for r in old if 'oracles' in r}
        for row in rows:
            if row['input'] in observed:
                row['oracles'] = observed[row['input']]
        target.write_text(json.dumps(rows, ensure_ascii=False, indent=4) + '\n')
    print(name, len(rows))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, source_reference, cases in [('mk-edb', 'docs/reference/mk.md#mk-edb-provenance', edb), ('mz-nuit', 'docs/reference/mz.md#mz-nuit-provenance', nuit), ('fo-vn', 'docs/reference/fo.md#fo-vn-provenance', vn)]:
        freeze(name, source_reference, cases(), args.check)
