#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Reproduce the Spanish, Senegalese and Dutch authority boundaries in Spanish excise activity and establishment code / Senegalese enterprise and association identification number / Dutch institution code (BRIN)."""

import argparse
import json
from pathlib import Path
from string import ascii_uppercase, digits

FORMAT = 'invalid_format'
LENGTH = 'invalid_length'


def cae():
    # Art. 41 (1995), RD 87/2005 transitory provision 3, and the activity keys
    # in EHA/3948/2006 and HFP/626/2023. No allocator or verifier is simulated.
    for prefix in ('', 'ES000'):
        for office, activity, sequence in (('00', '00', '000'), ('01', 'C1', '017'),
                                          ('56', 'AX', '999'), ('99', '9Z', '024')):
            for letter in ('A', 'Z'):
                yield prefix + office + activity + sequence + letter, None
    for activity in ('DH', 'EH', 'L0', 'L1', 'L7', 'V1'):
        yield 'ES00008' + activity + '007Q', None
    for letter in ascii_uppercase:
        yield 'ES00001C1007' + letter, None
    for text in ('ES00001AXA07Q', 'ES00001AX0A7Q', 'ES00001AX00AQ'):
        # Modern regulation calls these three characters, without defining the
        # complete allocation alphabet. The 1995 text expressly required digits.
        yield text, None
        yield text[5:], FORMAT
    for text in ('1', '01C100Q', '001C1007Q', 'ES00001C100Q', 'ES00001C10007Q', '7' * 128):
        yield text, LENGTH
    for text in ('', '01c1007Q', 'ES00001C1007q', 'es00001C1007Q', 'ES00001C1007Ñ',
                 'DE00001C1007Q', 'ES00101C1007Q', 'ES01001C1007Q', 'ES10001C1007Q',
                 'ES000A1C1007Q', 'ES0001AC1007Q', 'ES00001C10070', '01010017',
                 'ES00001C1007Q\n', 'ES00001C1007Q ', ' ES00001C1007Q'):
        yield text, FORMAT
    for i in range(13):
        sample = 'ES00001C1007Q'
        yield sample[:i] + '-' + sample[i + 1:], FORMAT


def ninea():
    # Both decrees' art. 8 specify the rightmost check position. Neither
    # publishes the equation. Exercise every terminal, preserving the zeros.
    for width in (7, 9):
        for digit in digits:
            yield '0' * (width - 1) + digit, None
        yield '9' * width, None
        for i in range(width):
            yield '0' * i + 'X' + '0' * (width - i - 1), FORMAT
    for width in (1, 5, 6, 8, 10, 11, 12, 13, 14, 128):
        yield '1' * width, LENGTH
    for text in ('', '00000071T2', '0000000071T2', '000000007 1T2', '007-0007',
                 '0000000 ', ' 0000000', '000000０', '0000007\n', '\x000000007'):
        yield text, FORMAT


def brin():
    # DUO institutional field from its HO data-exchange specification. The
    # branch field is separate. The two SS values are the Edu-K test schools.
    for text in ('06SS', '10SS', '00AA', '99ZZ', '17AZ'):
        yield text, None
    for letter in ascii_uppercase:
        yield '07' + letter + letter, None
    for digit in digits:
        yield digit * 2 + 'AX', None
    for text in ('1', '00A', '00AAB', '00AA00', '00AA01', '00AA99', '123456789', '9' * 128):
        yield text, LENGTH
    for text in ('', 'A0BB', '0ABB', '00A1', '001A', '00aa', '00aA', '00Aa',
                 '00 AA', '00-AA', '00.AA', ' 00AA', '00AA ', '00AA\n', '00AÅ', '０0AA'):
        yield text, FORMAT


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for key, source_reference, cases in [('es-cae', 'docs/reference/es.md#es-cae-provenance', cae), ('sn-ninea', 'docs/reference/sn.md#sn-ninea-provenance', ninea), ('nl-brin', 'docs/reference/nl.md#nl-brin-provenance', brin)]:
        path = Path(__file__).with_name('fixtures') / (key + '.json')
        rows = [dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
                for value, reason in cases()]
        if len({row['input'] for row in rows}) != len(rows):
            raise ValueError('Duplicate input for ' + key)
        existing = json.loads(path.read_text()) if path.is_file() else []
        observations = {row['input']: row['oracles'] for row in existing if 'oracles' in row}
        for row in rows:
            if row['input'] in observations:
                row['oracles'] = observations[row['input']]
        encoded = json.dumps(rows, ensure_ascii=False, indent=4) + '\n'
        if args.check:
            if path.read_text() != encoded:
                raise SystemExit('Fixture drift for ' + key)
        else:
            path.write_text(encoded)
        print(key, len(rows))


if __name__ == '__main__':
    main()
