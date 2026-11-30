#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Rebuild the Austrian FN, Israeli company and Icelandic VAT authority vectors."""
import argparse
import json
from pathlib import Path

FORMAT = 'invalid_format'
LENGTH = 'invalid_length'
CONTROL = 'invalid_checksum'
COMPONENT = 'invalid_component'


def austrian():
    # BMF annex G lists the letters in residue order. Serial 340 is exactly
    # twenty seventeens. Check every letter against each of the seventeen rows.
    letters = 'abdfghikmpstvwxyz'
    for residue, expected_letter in enumerate(letters):
        for letter in letters:
            yield str(340 + residue) + letter, None if letter == expected_letter else CONTROL
    for value in ('17a', '000017a', 'FN 000017-a', 'FN17 A', '0a', '000000a',
                  '1b', '999999m', '900003i', 'FN 900003 i'):
        yield value, None
    # These include the two width illustrations in the Ediktsdatei field help.
    for value in ('17b', '0e', '123456b', '9876a', '17c', '17Z', '999999z'):
        yield value, CONTROL
    for value in ('0000017a', '1234567a', '9' * 127 + 'z'):
        yield value, LENGTH
    for value in ('', 'a', '17', 'F17a', 'FN  17a', 'FN-17a', '17-a ', '1 7a', '١٧a',
                  '17ä', '17AA', '\n17a', '17a\n', '17\x00a', 'FNA', 'UID 17a', '1/7a',
                  '000017--a', '17\ta', '\t17a', 'A' * 128):
        yield value, FORMAT


def israeli():
    # SI 4186 and Ministry of Justice series tables. Issuer records include a
    # non-Luhn number, so all suffixes survive within a qualified series.
    for prefix in ('51', '52', '56', '591'):
        for digit in range(10):
            yield prefix.ljust(8, '0') + str(digit), None
    for prefix in range(100):
        if prefix not in (51, 52, 56):
            yield str(prefix).zfill(2) + '4444441', COMPONENT
    for value in ('51-000000-3', '52-001446-5', '59-100000-9', '56-000001-0', '520014465'):
        yield value, None
    for value in ('', '51 000000 3', '51-00000-03', '51000000-3', '51-0000003', '51--000000-3',
                  '5-1000000-3', '51-00A000-3', '510000003\n', '５１００００００３', '51000000\x003',
                  'ח.פ. 510000003', ' 510000003', '51/000000/3'):
        yield value, FORMAT
    for value in ('5', '51', '51000000', '0510000003', '5' * 128):
        yield value, LENGTH
    for value in ('53-000000-0', '590000000', '592000000'):
        yield value, COMPONENT


def icelandic():
    # Skatturinn's 2004 and 2026 software fields admit five and six decimal
    # places, respectively. Peppol uses the country-prefixed presentation.
    for width in (5, 6):
        for digit in range(10):
            value = str(digit) * width
            yield value, None
            yield 'IS' + value, None
    for value in ('00017', '000017', '98765', '123456', 'IS00017', 'IS000017', 'IS123456'):
        yield value, None
    for value in ('', 'IS', 'is00017', 'VSK00017', 'IS 00017', 'IS-00017', '000 17',
                  '00017-', '\n00017', '00017\n', '+00017', '０００１７', '٠٠٠١٧', 'A0000',
                  '0000A', 'IS000017!', 'ISIS00017', '00\x00017'):
        yield value, FORMAT
    for value in ('0', '0000', '0000000', 'IS0000', 'IS0000000', '9999999999', 'IS' + '9' * 126, '9' * 128):
        yield value, LENGTH


def freeze(stem, source_reference, cases, check):
    file = Path(__file__).with_name('fixtures') / (stem + '.json')
    previous = json.loads(file.read_text()) if file.exists() else []
    observations = {row['input']: row['oracles'] for row in previous if 'oracles' in row}
    rows = []
    for value, reason in cases:
        row = dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
        if value in observations:
            row['oracles'] = observations[value]
        rows.append(row)
    if len(rows) != len({row['input'] for row in rows}):
        raise ValueError(f'Duplicate input in {stem}')
    encoded = json.dumps(rows, ensure_ascii=False, indent=4) + '\n'
    if check:
        if not file.is_file() or file.read_text() != encoded:
            raise SystemExit(f'Fixture drift in {stem}')
    else:
        file.write_text(encoded)
    print(stem, len(rows))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    check = parser.parse_args().check
    freeze('at-businessid', 'docs/reference/at.md#at-businessid-provenance', austrian(), check)
    freeze('il-hp', 'docs/reference/il.md#il-hp-provenance', israeli(), check)
    freeze('is-vsk', 'docs/reference/is.md#is-vsk-provenance', icelandic(), check)
