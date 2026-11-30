#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build synthetic civil, residence-card and foreign taxpayer fields from the corresponding identifier profiles."""

import argparse
import json
from pathlib import Path

FORMAT = 'invalid_format'
LENGTH = 'invalid_length'
COMPONENT = 'invalid_component'


def non_digits(sample):
    for i in range(len(sample)):
        yield sample[:i] + 'X' + sample[i + 1:], FORMAT
    for text in ('', ' ' + sample, sample + ' ', sample + '\n', sample + '\0', '０' + sample[1:]):
        yield text, FORMAT


def guatemala():
    # RENAP's 8 assigned positions, printed verifier and two 2-position fields.
    for i in range(13):
        yield '0' * i + '8' + '0' * (12 - i), None
    for digit in '0123456789':
        yield '00000420' + digit + '0099', None
        yield '0000 0420' + digit + ' 0099', None
    for size in (1, 9, 12, 14, 128):
        yield '1' * size, LENGTH
    for text in ('0000-04200-0099', '000 004200 0099', '000004200 0099',
                 '0000 0420 00099', '0000 04200  0099', '0000\t04200 0099'):
        yield text, FORMAT
    yield from non_digits('0000042000099')


def peru():
    # The CE field in two designs, preserving each printed position. The
    # legacy eleven-digit value excludes the adjacent CE label on the card.
    for width in (9, 11):
        for i in range(width):
            yield '0' * i + '6' + '0' * (width - i - 1), None
    for size in (1, 5, 8, 10, 12, 128):
        yield '1' * size, LENGTH
    for text in ('N00000042', 'CE00000000042', 'CE 00000000042', '000-000-042',
                 '000000000-42', '0000000/42'):
        yield text, FORMAT
    yield from non_digits('000000042')


def paraguay():
    # Police serials start at one. Duplicate owners can have distinct
    # single-letter suffixes. Formatting dots mark full groups of three.
    for text in ('7', '04', '0000042', '0.000.042', '123.042', '000.042-B',
                 '000042-B', '000042B', '042-A', '09-X', '42Z', '1' * 128):
        yield text, None
    for letter in ('A', 'B', 'D', 'M', 'Z'):
        yield '000.000.042-' + letter, None
    for text in ('0', '000', '000.000', '000-A', '0.000.000-B'):
        yield text, COMPONENT
    for text in ('', ' 000042', '000042 ', '4.2', '1.23', '1111.000', '1..042',
                 '.042', '4.002.', '42-3', '42-AB', '42b', '42-b', 'B42',
                 '42–B', '42-B\0', '000\n', '０42', '42--B'):
        yield text, FORMAT


def bolivia():
    # The root and optional duplicate complement share a holder record.
    # Preserve the hyphen so an all-decimal complement remains distinct.
    for text in ('0', '04', '0000042', '0000042-1B', '0000042-00', '0000042-AA',
                 '0000042-Z0', '0000042-9Z', '0000000', '1' * 128, '2' * 125 + '-1J'):
        yield text, None
    for text in ('', '-1A', '0000042-', '0000042-A', '0000042-123', '0000042--A',
                 '0000042–1A', '0000042-1a', '0000042-1Ñ', '0000042-1B LP',
                 '0000042 LP', '0000042LP', 'E-0000042', '0000042/1B',
                 '0000042-1B\n', '0000042\0', '０000042'):
        yield text, FORMAT


def uruguay():
    # Jurisdiction's NIE body consists of 9 followed by seven positions.
    for digit in '0123456789':
        yield '90000042' + digit, None
    for i in range(1, 9):
        yield '9' + '0' * (i - 1) + '5' + '0' * (8 - i), None
    for digit in '012345678':
        yield digit + '00000427', COMPONENT
    for size in (1, 7, 8, 10, 12, 128):
        yield '9' * size, LENGTH
    for text in ('90.000.042-7', '90000042-7', '9000 00427'):
        yield text, FORMAT
    yield from non_digits('900000427')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    profiles = [('gt-cui', 'docs/reference/gt.md#gt-cui-provenance', guatemala), ('pe-ce', 'docs/reference/pe.md#pe-ce-provenance', peru),
                ('py-cedula', 'docs/reference/py.md#py-cedula-provenance', paraguay), ('bo-ci', 'docs/reference/bo.md#bo-ci-provenance', bolivia),
                ('uy-nie', 'docs/reference/uy.md#uy-nie-provenance', uruguay)]
    for key, source_reference, cases in profiles:
        path = Path(__file__).with_name('fixtures') / (key + '.json')
        rows = [dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
                for value, reason in cases()]
        if len({r['input'] for r in rows}) != len(rows):
            raise ValueError('Duplicate input for ' + key)
        previous = json.loads(path.read_text()) if path.is_file() else []
        observed = {r['input']: r['oracles'] for r in previous if 'oracles' in r}
        for row in rows:
            if row['input'] in observed:
                row['oracles'] = observed[row['input']]
        payload = json.dumps(rows, indent=4, ensure_ascii=False) + '\n'
        if args.check:
            if not path.is_file() or path.read_text() != payload:
                raise SystemExit('Fixture drift for ' + key)
        else:
            path.write_text(payload)
        print(key, len(rows))


if __name__ == '__main__':
    main()
