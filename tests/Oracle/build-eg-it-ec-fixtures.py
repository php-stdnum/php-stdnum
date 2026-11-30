#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-first vectors for the ETA TRN, AIFA package code and Ecuadorian cédula."""
import argparse
import json
from pathlib import Path

FORMAT = 'invalid_format'
LENGTH = 'invalid_length'
CONTROL = 'invalid_checksum'
COMPONENT = 'invalid_component'
ARABIC = str.maketrans('0123456789', '٠١٢٣٤٥٦٧٨٩')
ALPHABET = '0123456789BCDFGHJKLMNPQRSTUVWXYZ'


def lexical(example, invalid_widths):
    for i in range(len(example)):
        yield example[:i] + '?' + example[i + 1:], FORMAT
    for text in ('', ' ' + example, example + '\n', example + '\0', '０' * len(example)):
        yield text, FORMAT
    for width in invalid_widths:
        yield '0' * width, LENGTH


def egyptian():
    # ETA SDK prints the first two as example inputs. Egyptian Gazette 386/2023
    # prints Arabic-Indic digits. The taxpayer’s public contract illustrates grouping.
    for raw in ('123456789', '999999999', '000000000', '000000001', '010100000'):
        grouped = '-'.join([raw[:3], raw[3:6], raw[6:]])
        for text in (raw, grouped, raw.translate(ARABIC), grouped.translate(ARABIC)):
            yield text, None
    yield from lexical('123456789', (1, 8, 10, 14, 128))
    for text in ('123-45-6789', '123456-789', '123-456789', '123 456 789',
                 '123.456.789', '١٢٣–٤٥٦–٧٨٩', '۱۲۳۴۵۶۷۸۹'):
        yield text, FORMAT


def ecuadorian():
    # Resolution 140 and the Registro Civil FAQ describe 30 and former 50.
    # Nine-digit cédulas appear independently in judgment 388-16-EP/21 §66.
    for stem in ('019000000', '240000000', '300000000', '500000000', '999999999'):
        yield stem, None
        for end in ('0', '1', '9'):
            yield stem + end, None
            yield stem + '-' + end, None
    yield from lexical('3000000001', (1, 8, 11, 13, 128))
    for text in ('12345678-9', '30000000-01', '300000000--1', '300000000–1',
                 '300000000 1', '30-00000001', '3000000001-0'):
        yield text, FORMAT


def base32(number):
    encoded = ''
    for _ in range(6):
        number, digit = divmod(number, 32)
        encoded = ALPHABET[digit] + encoded
    assert number == 0
    return encoded


def italian():
    # Published paired AIFA numbers in official decision 25A06294.
    for decimal, barcode in (('051436018', '1K1QHL'), ('051436032', '1K1QJ0'),
                             ('051436057', '1K1QJT'), ('051436083', '1K1QKM')):
        assert base32(int(decimal)) == barcode
        for form in (decimal, barcode, 'A' + decimal):
            yield form, None
    # Section 3 of the Italian Ministry's 2025 annex. Compute the check in
    # decimal, then independently convert it by successive Euclidean division.
    for body in ('00000000', '00000001', '00000049', '00000050', '00000123',
                 '00002048', '00999999', '09123456', '09999999'):
        total = sum(int(x) for x in body[::2])
        for x in body[1::2]:
            tens, units = divmod(2 * int(x), 10)
            total += tens + units
        for end in range(10):
            raw = body + str(end)
            reason = None if end == total % 10 else CONTROL
            yield raw, reason
            yield base32(int(raw)), reason
    yield from lexical('051436018', (1, 5, 7, 8, 10, 11, 128))
    for value in (100000000, 999999999, 1000000000, 2**30 - 1):
        yield base32(value), COMPONENT
    yield '100000000', COMPONENT
    for value in ('1K1QHA', '1K1QHE', '1K1QHI', '1K1QHO', '1k1qhl', 'A1K1QHL',
                  'a051436018', 'A05143601', 'A0514360180', 'A05143601Q', '*1K1QHL*',
                  'EU/1/00/123/001', '716051436018'):
        yield value, LENGTH if value.isascii() and value.isdigit() else FORMAT


FIXTURES = Path(__file__).with_name('fixtures')


def write(stem, source_reference, cases, check):
    expected = [{'input': value, 'valid': reason is None, 'reason': reason, 'source_reference': source_reference}
                for value, reason in cases]
    if len(expected) != len({row['input'] for row in expected}):
        raise ValueError('Duplicate input: ' + stem)
    file = FIXTURES / (stem + '.json')
    old = json.loads(file.read_text()) if file.exists() else []
    if check:
        if [{k: v for k, v in row.items() if k != 'oracles'} for row in old] != expected:
            raise SystemExit('Independent fixture drift: ' + stem)
    else:
        observations = {row['input']: row['oracles'] for row in old if 'oracles' in row}
        for row in expected:
            if row['input'] in observations:
                row['oracles'] = observations[row['input']]
        file.write_text(json.dumps(expected, ensure_ascii=False, indent=4) + '\n')
    print(stem, len(expected))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    write('eg-tn', 'docs/reference/eg.md#eg-tn-provenance', egyptian(), args.check)
    write('it-aic', 'docs/reference/it.md#it-aic-provenance', italian(), args.check)
    write('ec-ci', 'docs/reference/ec.md#ec-ci-provenance', ecuadorian(), args.check)
