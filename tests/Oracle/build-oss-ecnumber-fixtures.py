#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent test vectors for the Annex I special schemes and EC inventory."""

import argparse
import json
from pathlib import Path

FORMAT = 'invalid_format'
LENGTH = 'invalid_length'
COMPONENT = 'invalid_component'
CHECKSUM = 'invalid_checksum'


def oss():
    # Annex I, row 1, footnotes 1 to 3. Serial and final decimal are synthetic.
    # Leading zero in an ISO numeric code is part of the value.
    msi_codes = ('040 056 100 191 196 203 208 233 246 250 276 300 348 372 '
                 '380 428 440 442 470 528 616 620 642 703 705 724 752').split()
    for msi in msi_codes:
        for prefix, tail in [('EU', '000173'), ('IM', '0000173'), ('IN', '0000173')]:
            yield prefix + msi + tail, None
    for tail in '0123456789':
        yield 'EU25000000' + tail, None
    for prefix, tail in [('EU', '000000'), ('IM', '0000000'), ('IN', '0000000')]:
        for unknown in ('000', '001', '999'):
            yield prefix + unknown + tail, COMPONENT
        yield prefix + ('900' if prefix == 'EU' else '826') + tail, COMPONENT
        yield prefix + ('826' if prefix == 'EU' else '900') + tail, None
        for n in (1, 7, 8, 9, 10, 11, 126):
            if n != len(tail) + 3:
                yield prefix + '7' * n, LENGTH
        yield prefix.lower() + '040' + tail, FORMAT
    for spelling in ('', 'EU', 'EX040000173', 'DE000000000', 'EU 040000173', 'EU04000017X',
                     'EU0400-00173', 'IM040000017X', 'IN040000017３', 'IM0400000173\n'):
        yield spelling, FORMAT


def ecnumber():
    # CLP Annex VI §1.1.1.2 documents these three opening allocations.
    # The CLP historical table also demonstrates the 4-series remainder-ten case.
    for value in ('200-001-8', '400-010-9', '500-001-0', '418-070-1'):
        yield value, None
        yield value.replace('-', ''), None
    # ASCII compact, exact grouped spelling, each checksum class and every digit
    # position. Calculate directly from ECHA's printed six-term expression.
    for first in (2, 3, 4, 5):
        for tail in range(11):
            base = str(first) + str(10380 + tail)
            a, b, c, d, e, f = map(int, base)
            r = (a + 2*b + 3*c + 4*d + 5*e + 6*f) % 11
            expected = 1 if first == 4 and r == 10 else r
            for control in range(10):
                yield base + str(control), None if control == expected else CHECKSUM
    for value in ('100-000-1', '0000000', '6000006', '7000007', '8000008',
                  '9000009', '2000002', '4000093', '4000004', '5000005'):
        yield value, COMPONENT
    for value in ('A00-001-5', '100-00A-1', '200001X', '200-001–8', '200-0018',
                  '200001-8', '200-001-8\n', '200 001 8', '２００００１８', '', '2-00-001-8'):
        yield value, FORMAT
    for n in (1, 5, 6, 8, 12, 128):
        yield '2' * n, LENGTH


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, source_reference, cases in [('eu-oss', 'docs/reference/eu.md#eu-oss-provenance', oss), ('eu-ecnumber', 'docs/reference/eu.md#eu-ecnumber-provenance', ecnumber)]:
        path = Path(__file__).with_name('fixtures') / (name + '.json')
        rows = [dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
                for value, reason in cases()]
        if len(set(row['input'] for row in rows)) != len(rows):
            raise ValueError('Duplicate fixture input for ' + name)
        existing = json.loads(path.read_text()) if path.exists() else []
        if args.check:
            if [{k: v for k, v in row.items() if k != 'oracles'} for row in existing] != rows:
                raise SystemExit('Fixture drift for ' + name)
        else:
            observations = {row['input']: row['oracles'] for row in existing if 'oracles' in row}
            for row in rows:
                if row['input'] in observations:
                    row['oracles'] = observations[row['input']]
            path.write_text(json.dumps(rows, ensure_ascii=False, indent=4) + '\n')


if __name__ == '__main__':
    main()
