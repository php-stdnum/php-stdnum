#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Adjudicate frozen pre-code ISWC vectors without importing any implementation.

The JSON holds this library's explicit structure/domain/envelope contract, not
python-stdnum verdicts. Exact-control technical corroboration and the separately
executed Django Music Publisher witness are recorded in ISWC musical-work identity and source.
"""
import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]


def correct(value):
    if len(value) != 11 or value[0] != 'T' or not value[1:].isascii() or not value[1:].isdecimal():
        raise ValueError('Malformed frozen ISWC vector')
    aggregate = 1 + sum(int(digit) * weight for digit, weight in zip(value[1:], [1, 2, 3, 4, 5, 6, 7, 8, 9, 1]))
    if aggregate % 10 or int(value[1:10]) == 0:
        raise ValueError('Incorrect frozen ISWC positive domain/control')


def build():
    source = json.loads((ROOT / 'tests/Global/Iswc/native.generated.json').read_text())
    if source['schema_version'] != 1 or source['ordinary_prefix'] != 'T' or source['weights'] != list(range(1, 10)) or source['prefix_contribution'] != 1:
        raise ValueError('Incorrect ISWC source identity/equation')
    if [len(source[key]) for key in ['official_examples', 'controls', 'positional', 'boundaries']] != [1, 10, 36, 16]:
        raise ValueError('Incomplete ISWC source population')
    if source['work_range'] != ['000000001', '999999999'] or source['work_width'] != 9 or source['canonical_width'] != 11:
        raise ValueError('Incorrect ISWC source component widths/domain')
    if sorted(row['control'] for row in source['controls']) != list('0123456789'):
        raise ValueError('Incomplete ISWC final controls')
    positives = [row['value'] for row in source['official_examples'] + source['controls']] + source['positional'] + source['boundaries']
    for value in positives:
        correct(value)
    if source['official_examples'][0]['value'] != 'T0345246801' or source['official_examples'][0]['printed'] != 'ISWC T-034.524.680-1':
        raise ValueError('Malformed ISO/RA structural illustration')
    discrepancy = source['usage_discrepancy']
    if discrepancy['value'] != 'T3452468001' or discrepancy['expected_control'] != '3' or discrepancy['prefix_sum'] != 147 or discrepancy['corrected_constructed'] != 'T3452468003':
        raise ValueError('Malformed RA usage discrepancy')
    rows = []

    def add(value, valid, note, reason=None):
        row = {'input': value, 'valid': valid, 'note': note}
        if reason is not None:
            row['reason'] = reason
        rows.append(row)

    official = source['official_examples'][0]
    for value in [official['value'], official['printed'], 'T-034.524.680-1']:
        add(value, True, 'ISO15707:2022 section4.1 / https://www.iswc.org/iswc structural illustration; no assigned-work assertion.')
    for row in source['controls']:
        add(row['value'], True, 'Independent pre-code complete weighted aggregate; no assignment or reserved-code inference.')
        for digit in '0123456789':
            if digit != row['control']:
                add(row['value'][:-1] + digit, False, 'Independently altered final control.', 'invalid_checksum')
    for value in source['positional'] + source['boundaries']:
        add(value, True, 'Independent pre-code positional/positive-domain boundary; significant zeroes preserved.')
    for prefix in '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ':
        if prefix != 'T':
            add(prefix + '0345246801', False, 'Ordinary T only; RA future designation power is not an allocation.', 'invalid_component')
    for digit in '0123456789':
        add('T000000000' + digit, False, 'ISO15707:2022 section4.3 positive work domain excludes zero before control evaluation.', 'invalid_component')
    for value in [discrepancy['value'], discrepancy['printed']]:
        add(value, False, 'Actual RA usage illustration has prefix-inclusive147; correct control3. Document discrepancy is explicit.', 'invalid_checksum')
    add(discrepancy['corrected_constructed'], True, 'Independent arithmetic correction, explicitly not an observed assignment.')
    for value in ['t0345246801', 't-034.524.680-1', 'T-034524680-1', 'ISWC t0345246801', 'ISWC T-034524680-1', ' \t\r\n\v\fISWC T0345246801\f\v\n\r\t ']:
        add(value, True, 'Qualified exact grouped shapes plus explicit library ASCII-prefix/outer-whitespace tolerance.')
    for value in ['', ' ', 'T034524680X', 'T03452468O1', 'ISWCT0345246801', 'iswc T0345246801', 'ISWC  T0345246801', 'ISWC\tT0345246801', 'ISWC ISWC T0345246801', 'T 034524680 1', 'T-034-524-680-1', 'T034.524.6801', 'T-034.524680-1', 'T-03.452.4680-1', 'T-0034.524.680-1', 'T-034.524.68-1', 'T.034.524.680.1', 'T-034.524.680.1', 'T034524680-1', 'T--034.524.680-1', 'T-034.524.680--1', '-T0345246801', 'T0345246801-', 'T/034524680/1', 'T0345246801 extra', '\0T0345246801', '\u00a0T0345246801', '\u03a40345246801', 'T\uff10345246801', 'T-034\uff0e524.680-1', 'T\u2010034.524.680-1']:
        add(value, False, 'Outside exact ASCII grammar, marker or qualified grouping; no broad punctuation stripping.', 'invalid_format')
    for value in ['0', 'T', 'T034524680', 'T00345246801']:
        add(value, False, 'Compact ASCII alphanumeric input has wrong eleven-character width.', 'invalid_length')
    add(' ' * 117 + 'T0345246801', True, 'Original128-byte input bound precedes normalization.')
    add(' ' * 118 + 'T0345246801', False, 'Original129-byte input exceeds the pre-normalization bound.', 'input_too_large')
    return (json.dumps(rows, ensure_ascii=False, indent=4) + '\n').encode()


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    data = build()
    path = ROOT / 'tests/Oracle/fixtures/global-iswc.json'
    if args.check:
        if not path.is_file() or path.read_bytes() != data:
            raise SystemExit('ISWC source-adjudicated fixture drift')
    else:
        path.write_bytes(data)
    print(f'ISWC source-adjudicated fixture: {len(json.loads(data))} rows; no external implementation imported')
