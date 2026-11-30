#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""ISO 6346 formation and corrected Table A.1 expectations, without PHP imports.

The BIC identification figure supplies BICU1234565. Synthetic vectors and
mulberry32 output imply neither allocation nor nonassignment. See README.md.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
VALUES = dict(zip('ABCDEFGHIJKLMNOPQRSTUVWXYZ',
                  [10, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 23, 24,
                   25, 26, 27, 28, 29, 30, 31, 32, 34, 35, 36, 37, 38]))
MASK = 2**32 - 1


def residue(body):
    assert len(body) == 10 and body[:3].isascii() and body[:3].isupper()
    assert body[3] in 'UJZ' and body[4:].isascii() and body[4:].isdecimal()
    return sum((VALUES[c] if c in VALUES else int(c)) * 2**i
               for i, c in enumerate(body)) % 11


def checked(body):
    return body + str(residue(body) % 10)


def draws(seed):
    state = seed & MASK
    out = []
    for _ in range(10):
        state = (state + 0x6D2B79F5) & MASK
        t = ((state ^ (state >> 15)) * (state | 1)) & MASK
        t = (t ^ ((t + (((t ^ (t >> 7)) * (t | 61)) & MASK)) & MASK)) & MASK
        out.append((t ^ (t >> 14)) & MASK)
    return out


def oracle_rows(native):
    """Export already independent source-first observations; no external oracle run."""
    rows = []

    def add(value, valid, note, reason=None):
        row = {'input': value, 'valid': valid, 'note': note}
        if reason is not None:
            row['reason'] = reason
        rows.append(row)

    values = native['official'] + native['owners'] + native['serials'] + native['categories'] + native['controls'] + native['boundaries']
    values += [row['value'] for row in native['remainders']]
    for value in dict.fromkeys(values):
        assert checked(value[:10]) == value
        add(value, True, 'Published BIC/ISO illustration or independent source-first formation; no allocation or existence claim.')
    for value in native['controls']:
        wrong = value[:10] + str((int(value[10]) + 1) % 10)
        assert checked(wrong[:10]) != wrong
        add(wrong, False, 'Independent changed check digit.', 'invalid_checksum')
    for value in native['official']:
        for width in [1, 2]:
            add(value[:4] + ' ' * width + value[4:10] + ' ' + value[10], True,
                'ISO 6346:2022 section7.2.1.1 horizontal layout: at least one space before serial, one before control.')
    for value in ['A', 'A' * 10, 'BICU123456', 'BICU12345655', 'A' * 12, 'A' * 128]:
        add(value, False, 'Wrong canonical width using ASCII identifier characters.', 'invalid_length')
    for value in ['', 'BICR1234565', 'BICX1234565', '123U1234565', 'B1CU1234565', 'BICU12345A5',
                  'BICU123456X', 'bicu1234565', 'BicU1234565', 'BIC U 123456 5', 'BICU 123456  5',
                  'BICU 1234565', 'BICU123456 5', 'BICU-123456-5', '(BICU1234565)',
                  'ISO6346:BICU1234565', 'BICU１２３４５６5', 'BICU١٢٣٤٥٦5', 'BICU1234565\0']:
        add(value, False, 'Outside the sourced ASCII container formation and horizontal layout.', 'invalid_format')
    for padding in [' ', '\t', '\n', '\r', '\v', '\f', '\0', '\x7f', '\u00a0', '\u2003', '\u200b', '\ufeff']:
        add(padding + 'BICU1234565', False, 'No outer whitespace, control or Unicode normalization.', 'invalid_format')
        add('BICU1234565' + padding, False, 'No outer whitespace, control or Unicode normalization.', 'invalid_format')
    add('A' * 129, False, 'Original input exceeds the shared128byte API budget; no identifier rule is consulted.', 'input_too_large')
    add('BICU' + ' ' * 117 + '123456 5', False,
        'Original horizontal input exceeds the shared128byte API budget before normalization.', 'input_too_large')
    return rows


def build():
    assert checked('BICU123456') == 'BICU1234565'
    assert checked('ABZU001234') == 'ABZU0012343'
    assert checked('ZEPU003725') == 'ZEPU0037255'
    owners = [checked('AAA'[:p] + c + 'AAA'[p + 1:] + 'U000000')
              for p in range(3) for c in VALUES]
    serials = []
    for position in range(6):
        for digit in '0123456789':
            serial = '000000'[:position] + digit + '000000'[position + 1:]
            serials.append(checked('AAAU' + serial))
    controls, remainders = {}, {}
    for number in range(100):
        body = 'AAAU' + str(number).zfill(6)
        value = checked(body)
        controls.setdefault(value[-1], value)
        remainders.setdefault(residue(body), value)
    assert set(controls) == set('0123456789') and set(remainders) == set(range(11))
    native = {'schema_version': 1, 'official': ['BICU1234565', 'ABZU0012343', 'ZEPU0037255'],
              'owners': owners, 'serials': serials,
              'categories': [checked('AAA' + c + '000000') for c in 'UJZ'],
              'controls': [controls[c] for c in '0123456789'],
              'remainders': [{'remainder': r, 'value': remainders[r]} for r in range(11)],
              'boundaries': [checked(x) for x in ['AAAU000000', 'ZZZZ999999',
                                                'BICU000001', 'BICJ000000', 'BICZ999999']]}
    seeds = list(range(2000)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                                 4294967338, -9223372036854775808, 9223372036854775807]
    rows = []
    for seed in seeds:
        d = draws(seed)
        owner = ''.join(chr(65 + n * 26 // 2**32) for n in d[:3])
        category = 'UJZ'[d[3] * 3 // 2**32]
        serial = ''.join(str(n * 10 // 2**32) for n in d[4:])
        rows.append({'seed': seed, 'value': checked(owner + category + serial),
                     'draws_u32': d})
    return {HERE / 'native.generated.json': native,
            HERE / 'faker.generated.json': {'schema_version': 1, 'algorithm': 'mulberry32',
                                            'local_draws': 10, 'rows': rows},
            HERE.parents[1] / 'Oracle/fixtures/global-iso6346.json': oracle_rows(native)}


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for path, data in build().items():
        rendered = json.dumps(data, indent=2) + '\n'
        if args.check:
            if not path.is_file() or path.read_text() != rendered:
                raise SystemExit('ISO 6346 fixture drift: ' + str(path))
        else:
            path.write_text(rendered)
    print('ISO 6346 independent expectations: BIC anchor,78 owner positions,60 serial positions,'
          '3 categories,10 controls,11 residues,2008 seeds; ' + ('exact' if args.check else 'written'))
