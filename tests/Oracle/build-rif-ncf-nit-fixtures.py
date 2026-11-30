#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source vectors for SENIAT RIF, DGII NCF and SAT conventional NIT."""
import argparse
import json
from pathlib import Path

FORMAT = 'invalid_format'
LENGTH = 'invalid_length'
COMPONENT = 'invalid_component'


def rif():
    # SENIAT manual 70.20.90.019 sections 3.3.1 and 5.2, plus the tax
    # superintendent's 2015 announcement of the administrative C series.
    for prefix in 'VEJPGC':
        for digits in ('000000000', '001000009', '999999999'):
            yield prefix + digits, None
            yield prefix.lower() + '-' + digits[:8] + '-' + digits[8:], None
    for suffix in '0123456789':
        yield 'E00100100' + suffix, None
    for value in ('', 'V', 'V--1', 'V-000000000', 'V00000000-0', ' V000000000',
                  'V000000000\n', 'V-0000000-00', 'V 00000000 0', 'V00000000K',
                  'V０00000000', 'V00000000\x00', '0000000000'):
        yield value, FORMAT
    for letter in 'ABDFHIKLMNOQRSTUWXYZ':
        yield letter + '000000000', COMPONENT
    for width in (1, 7, 8, 10, 11, 127):
        yield 'J' + '0' * width, LENGTH


def ncf():
    # DGII Cuaderno Práctico: historical positions 1|2|3|3|2|8,
    # two designated ranges of series, the listed types, serial starts at 1.
    historical_types = (1, 2, 3, 4, 11, 12, 13, 14, 15)
    printable_types = historical_types + (16, 17)
    electronic_types = (31, 32, 33, 34, 41, 43, 44, 45, 46, 47)
    for example in ('A020010210100000005', 'P010010010200032705'):
        yield example, None
    for series in 'ABCDEFGHIJPQRSTU':
        yield series + '00000000' + '01' + '00000001', None
        yield series + '99999999' + '15' + '99999999', None
    for code in range(100):
        digits = str(code).zfill(2)
        yield 'A02001021' + digits + '00000008', None if code in historical_types else COMPONENT
        yield 'B' + digits + '00000001', None if code in printable_types else COMPONENT
        yield 'E' + digits + '0000000001', None if code in electronic_types else COMPONENT
    for series in 'AP':
        yield series + '020010210100000000', COMPONENT
    for value in ('B0100000000', 'B1799999999', 'E310000000000', 'E479999999999',
                  '00000000B0100000001', 'B010000000100000000',
                  '00000000B1799999999', 'B179999999900000000'):
        yield value, None
    for text in ('00000000B9900000001', 'B990000000100000000'):
        yield text, COMPONENT
    for value in ('', 'ABC', 'E31000000000K', '-B0100000001', 'B01-00000001',
                  'A02001021010000000０', 'E310000000001\n', 'B0100 000001',
                  ' E310000000001', '00000001B0100000001', '00000000E310000000001',
                  'B0100000001\x00', 'NIF123456000000001', '123456789'):
        yield value, FORMAT
    for series in 'KLMNOVWXYZ':
        yield series + '000000000100000001', COMPONENT
    for value in ('A1', 'P01001001020003270', 'B010000001', 'B01000000001',
                  'E31000000001', 'E31000000000001', 'A' + '9' * 127):
        yield value, LENGTH
    # Field is case-folded for entry, independently of presentation.
    yield 'b0100000522', None
    yield '00000000b0100000001', None


def nit():
    # SAT FEL Annex on *NIT*, not the later CUI verifier. The issuer gives
    # widths 2..12, a numeric body and decimal/K verifier. Retain zeros.
    for width in range(2, 13):
        for suffix in '0123456789K':
            yield '0' * (width - 1) + suffix, None
    for value in ('22255559', '2225555-9', '1234567K', '1234567_k', '1-0',
                  '9' * 12, ' 0.0.12 - k . ', '.1 ._ K .', '00000000001k'):
        yield value, None
    for value in ('', 'CF', 'C/F', 'Consumidor Final', '.', ' . ', 'KK', '12A',
                  '12-34', '12__K', '_1K', '12-K0', '12-K-', '1\x00K', '1\tK',
                  '１２Ｋ', '1\nK', '1/9', 'K1', '12\u00a0K'):
        yield value, FORMAT
    for value in ('0', 'K', '0' * 13, '0' * 12 + 'K', '9' * 128):
        yield value, LENGTH


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, source_reference, cases in [('ve-rif', 'docs/reference/ve.md#ve-rif-provenance', rif), ('do-ncf', 'docs/reference/do.md#do-ncf-provenance', ncf), ('gt-nit', 'docs/reference/gt.md#gt-nit-provenance', nit)]:
        path = Path(__file__).parent / 'fixtures' / (name + '.json')
        existing = json.loads(path.read_text()) if path.exists() else []
        expected = [dict(input=text, valid=reason is None, reason=reason, source_reference=source_reference)
                    for text, reason in cases()]
        if len({row['input'] for row in expected}) != len(expected):
            raise ValueError('Duplicate input in ' + name)
        if args.check:
            actual = [{k: v for k, v in row.items() if k != 'oracles'} for row in existing]
            if actual != expected:
                raise SystemExit('Source fixture drift: ' + name)
        else:
            observed = {row['input']: row['oracles'] for row in existing if 'oracles' in row}
            for row in expected:
                if row['input'] in observed:
                    row['oracles'] = observed[row['input']]
            path.write_text(json.dumps(expected, indent=4, ensure_ascii=False) + '\n')


if __name__ == '__main__':
    main()
