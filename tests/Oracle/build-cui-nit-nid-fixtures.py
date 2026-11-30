#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent synthetic vectors for RENIEC CUI, DGII assigned NIT and Mauritian NIC."""
import argparse
import json
from pathlib import Path

FORMAT = 'invalid_format'
LENGTH = 'invalid_length'


def cui():
    # RENIEC: the eight digits identify a person. Its printed verifier used to
    # be a letter. Only the shape of the separate display field is qualified.
    for value in ('00000000', '00000017', '00900070', '99999999'):
        yield value, None
    for verifier in '0123456789ABJKZ':
        yield '00000017-' + verifier, None
    # RENIEC's museum chronology shows the ISO ID-02 blue DNI with the
    # historical uppercase letter immediately after the eight red CUI digits.
    for letter in 'ABJKZ':
        yield '00000017' + letter, None
    for width in (1, 7, 9, 10, 11, 128):
        yield '0' * width, LENGTH
    for value in ('', '000A0017', '0000001X-4', '00000017-', '00000017--4',
                  '00000017-44', '0000001-7', '000000170-1', '00000017-k',
                  '00000017k', '00000017BK', '00000017 4', '00000017 - 4', '00000017/4',
                  '00000017-４', '00000０17', '00000017-4\n', '\x0000000017',
                  '00000017\n', ' 00000017', '00000017 ', ' 00000017-4'):
        yield value, FORMAT


def nit():
    # DGII asks for fourteen digits in electronic exchange and illustrates
    # four, six, three and one on paper. Fictitious values cover both forms.
    for groups in [('0000', '000000', '000', '0'), ('0000', '311299', '999', '1'),
                   ('9999', '000000', '000', '9'), ('0101', '290200', '001', '0'),
                   ('9999', '991399', '999', '9')]:
        yield ''.join(groups), None
        yield '-'.join(groups), None
    for suffix in '0123456789':
        yield '0000000000001' + suffix, None
    for width in (1, 8, 9, 13, 15, 17, 128):
        yield '0' * width, LENGTH
    for value in ('', '000X3112999991', '0000-311299-999-X', '0000-31129X-999-1',
                  '0000-311299-99X-1', '000X-311299-999-1', '000-0311299-999-1',
                  '0000-31129-9999-1', '0000-311299-99-91', '0000311299999-1',
                  '0000-3112999991', '0000-311299-9991', '0000 311299 999 1',
                  '0000-311299-999-１', ' 0000-311299-999-1', '0000-311299-999-1\n',
                  '\x0000003112999991', '00000000-0', '00003112999991\t'):
        yield value, FORMAT


def nid():
    # MNIS 2024 specimen, statutory layouts, MRA and MauPass. Invented
    # combinations do not assume an issuer-wide birth-date or control test.
    for value in ('Q290200000000Z', 'q290200000000z', 'M0000000000000',
                  'Z9999999999999', 'a010101000001A', 'A010101000001a',
                  'z311299999999G', 'X310299000000F'):
        yield value, None
    for suffix in '0123456789ABCDEFGHZ':
        yield 'R311300000001' + suffix, None
    for value in ('A', '123456789', 'Q290200000000', 'Q2902000000000XY', 'A' + '0' * 127):
        yield value, LENGTH
    for index in range(1, 13):
        yield 'Q' + '0' * (index - 1) + 'A' + '0' * (12 - index) + 'Z', FORMAT
    for value in ('', '0290200000000Z', 'Q290X00000000Z', 'Q290200000000-',
                  'Q290200000000 ', 'Q290200000000Z\n', ' Q290200000000Z',
                  'Q290200000000Ｚ', 'Q２90200000000Z', 'É290200000000Z',
                  'Q290200000000\x00', 'Q290200-000000Z', 'Q290200000000.Z'):
        yield value, FORMAT


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for filename, source_reference, cases in [('pe-cui', 'docs/reference/pe.md#pe-cui-provenance', cui), ('sv-nit', 'docs/reference/sv.md#sv-nit-provenance', nit),
                                 ('mu-nid', 'docs/reference/mu.md#mu-nid-provenance', nid)]:
        path = Path(__file__).parent / 'fixtures' / (filename + '.json')
        existing = json.loads(path.read_text()) if path.exists() else []
        rows = [dict(input=text, valid=reason is None, reason=reason, source_reference=source_reference)
                for text, reason in cases()]
        if len({row['input'] for row in rows}) != len(rows):
            raise ValueError('Duplicate fixture in ' + filename)
        if args.check:
            if [{k: v for k, v in row.items() if k != 'oracles'} for row in existing] != rows:
                raise SystemExit('Source fixture drift: ' + filename)
        else:
            observed = {row['input']: row['oracles'] for row in existing if 'oracles' in row}
            for row in rows:
                if row['input'] in observed:
                    row['oracles'] = observed[row['input']]
            path.write_text(json.dumps(rows, ensure_ascii=False, indent=4) + '\n')


if __name__ == '__main__':
    main()
