#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build patient, worker-tax and identity-card vectors directly from British Columbia Personal Health Number / Finnish individual tax number / Belgian citizen electronic identity card number."""

import argparse
import json
from pathlib import Path

FORMAT = 'invalid_format'
LENGTH = 'invalid_length'
COMPONENT = 'invalid_component'
CHECKSUM = 'invalid_checksum'


def damaged(text):
    for pos in range(len(text)):
        yield text[:pos] + 'X' + text[pos + 1:], FORMAT
    for value in ('', ' ' + text, text + ' ', text + '\n', text[:1] + '\0' + text[2:],
                  text[:-1] + '０', text[:4] + '/' + text[4:]):
        yield value, FORMAT


def phn():
    # Official current worked example and historical HealthNetBC field.
    yield '9698658215', None
    yield '0009123947241', None
    yield '9698 658 215', None
    yield '0009698658215', None
    # Each independent significant position changes in isolation. Follow the
    # Ministry's operation on each product; try ALL terminal digits, including
    # every single-digit proposal on bodies whose required control is 10 or 11.
    weights = (2, 4, 8, 5, 10, 9, 7, 3)
    bodies = ['00000000']
    for i in range(8):
        for digit in '19':
            bodies.append('0' * i + digit + '0' * (7 - i))
    for body in bodies:
        remainder = sum(divmod(int(d) * weight, 11)[1] for d, weight in zip(body, weights)) % 11
        for check in range(10):
            yield '9' + body + str(check), None if 11 - remainder == check else CHECKSUM
    for first in '012345678':
        yield first + '698658215', COMPONENT
    for text in ('0008698658215', '8698 658 215'):
        yield text, COMPONENT
    for text in ('0', '969865821', '09698658215', '009698658215', '00009698658215',
                 '1009698658215', '7' * 128):
        yield text, LENGTH
    for text in ('969 865 8215', '9698-658-215', '9698  658 215', '9698 658 21X',
                 '0009698 658 215', '9698 658 215 ', '9698\t658 215'):
        yield text, FORMAT
    yield from damaged('9698658215')


def tax():
    # The illustrated response in Vero's Ilmoitin instructions, p. 8, prints
    # the tax number in positions 52..63, following two separate status fields.
    for serial in range(10):
        yield '99999999999' + str(serial), None
    for pos in range(12):
        yield '0' * pos + '7' + '0' * (11 - pos), None
    yield '0' * 12, None
    for width in (1, 8, 11, 13, 128):
        yield '7' * width, LENGTH
    yield from damaged('000000000017')


def eid():
    # IT195 type 0000 and INAMI type 52 field 16: qualified production 59x
    # series. Retain controls and interior zeros without importing arithmetic
    # from the separately specified documents for consular or foreign holders.
    for third in '0123456789':
        yield '59' + third + '000004260', None
    for control in ('00', '01', '96', '97', '98', '99'):
        yield '5950000000' + control, None
    yield '595-0000042-60', None
    yield '590-0000000-01', None
    for prefix in ('00', '01', '58', '60', '61', '95', '99'):
        yield prefix + '5000004260', COMPONENT
    for width in (1, 9, 11, 13, 128):
        yield '7' * width, LENGTH
    for text in ('59-50000042-60', '595-000004260', '5950000042-60', '595 0000042 60',
                 '595-0000042-6X', '595-0000042-60 ', '595--0000042-60'):
        yield text, FORMAT
    yield from damaged('595000004260')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for basename, source_reference, cases in (('ca-bc-phn', 'docs/reference/ca.md#ca-bc-phn-provenance', phn), ('fi-veronumero', 'docs/reference/fi.md#fi-veronumero-provenance', tax),
                                 ('be-eid', 'docs/reference/be.md#be-eid-provenance', eid)):
        path = Path(__file__).with_name('fixtures') / (basename + '.json')
        rows = [dict(input=text, valid=reason is None, reason=reason, source_reference=source_reference)
                for text, reason in cases()]
        if len(rows) != len({row['input'] for row in rows}):
            raise ValueError('Duplicate input in ' + basename)
        existing = json.loads(path.read_text()) if path.exists() else []
        if args.check:
            if [{k: v for k, v in row.items() if k != 'oracles'} for row in existing] != rows:
                raise SystemExit('Fixture drift for ' + basename)
        else:
            observations = {row['input']: row['oracles'] for row in existing if 'oracles' in row}
            for row in rows:
                if row['input'] in observations:
                    row['oracles'] = observations[row['input']]
            path.write_text(json.dumps(rows, ensure_ascii=False, indent=4) + '\n')


if __name__ == '__main__':
    main()
