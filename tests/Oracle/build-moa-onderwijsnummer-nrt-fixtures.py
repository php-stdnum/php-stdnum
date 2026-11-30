#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build independent DBD memorandum, DUO education and Andorran tax examples."""
import argparse
import json
from pathlib import Path
from string import ascii_uppercase

FORMAT = 'invalid_format'
LENGTH = 'invalid_length'
CHECK = 'invalid_checksum'
COMPONENT = 'invalid_component'


def moa():
    # DBD notice §2, three different registrations have separate class codes:
    # memorandum 4/6, incorporation 5/7, partnerships 2/3. The class moved
    # from the sixth to the fourth position. A bare value has no edition tag.
    for digit in '0123456789':
        current = f'010{digit}51900001'
        old = f'01083{digit}470018'
        reason = None if digit in '46' else COMPONENT
        yield current + '8', reason
        yield old + '0', reason
        yield f'0 10 {digit} 519 00001 8', reason
        yield f'0 10 83 {digit} 47 0018 0', reason
        yield '010451900001' + digit, None
    # This compact spelling can be a memorandum under either edition.
    yield '0104564700187', None
    # Here the explicit group boundaries pick the other edition's class.
    yield '0 10 45 6 47 0018 7', None
    yield '0 10 5 647 00018 0', COMPONENT
    yield '0 10 56 4 70 0018 0', None
    yield '0105647000180', None
    for lead in '123456789':
        yield lead + '104569000018', COMPONENT
    for width in (1, 12, 14, 128):
        yield '1' * width, LENGTH
    base = '0104569000018'
    for p in range(13):
        yield base[:p] + 'X' + base[p + 1:], FORMAT
    for value in ('', '0-10-4-569-00001-8', '0  10 4 569 00001 8',
                  '0 10 4 569 000018', '0 10 83 4 47 00180', '0 10 83 4 47 0018 0 ',
                  ' 0104569000018', '0104569000018\n', '+0104569000018',
                  '0/10/4/569/00001/8', '０１０４５６９００００１８', '0104569\x0000018'):
        yield value, FORMAT


def onderwijsnummer():
    # DUO formula (HO 26.3.1): body remainder is the final digit PLUS five.
    # Fixed one-hot pairs were read from weights 9,8,7,6,5,4,3,2. The second
    # group exercises every remainder 0..10 via two adjacent rolling counters.
    for value in ('100000004', '010000003', '001000002', '000100001', '000010000',
                  '000002003', '000000201', '000000031', '000000043', '000000055',
                  '000000080', '300000000', '990000005'):
        yield value, None
    bodies = ('00000000', '00000001', '00000002', '00000003', '00000004',
              '00000005', '00000006', '00000007', '00000008', '00000009', '00000030')
    for body, terminal in zip(bodies, (None, None, None, 1, 3, 5, None, None, 0, 2, 4)):
        for digit in range(10):
            yield body + str(digit), None if digit == terminal else CHECK
    # Opposing examples for both sides of the ordinary BSN test and the
    # modulo-of-both-sides variant when the terminal would exceed five.
    for value in ('100000009', '000000006', '000000018', '000000060'):
        yield value, CHECK
    for width in (1, 8, 10, 128):
        yield '1' * width, LENGTH
    for value in ('', '000-000-031', '000 000 031', '00000003X', '000000031\n',
                  '\t000000031', '+000000031', '0000\x000031', '０００００００３１'):
        yield value, FORMAT


def nrt():
    # Jurisdiction sheet §II documents ten leading taxpayer classes. Tax
    # Department form 050 describes the general positional envelope. No
    # unmatched class/control letter or body range is a universal rejection.
    for letter in ascii_uppercase:
        yield letter + '000042Z', None
        yield 'L799999' + letter, None
    for value in ('F - 099999 - G', 'F-099999-G', 'F099999G', 'f099999g',
                  'f-099999-g', 'f - 099999 - g', 'F699999X', 'F700000X',
                  'A000001O', 'E000000I', 'O000000A', 'P999999U',
                  'D-000042 –Z'):
        yield value, None
    for body in ('0', '00000', '0000000', '8' * 126):
        yield 'F' + body + 'G', LENGTH
    for value in ('', '099999G', 'F099999', 'F-099999G', 'F099999-G', 'F--099999--G',
                  'F-099999 - G', 'F - 099999-G', 'F 099999 G', 'F  -  099999  -  G',
                  'F-09 9999-G', '1-099999-G', 'F-099999-1', 'F-09999X-G',
                  'F - 099999  - G', 'D-000042–Z', 'D–000042 –Z', 'É099999G', 'F099999Ñ', 'F０９９９９９G',
                  'F099999G\n', ' F099999G', 'F099\x00999G'):
        yield value, FORMAT


def freeze(name, source_reference, cases, check):
    fixtures = Path(__file__).with_name('fixtures') / (name + '.json')
    existing = json.loads(fixtures.read_text()) if fixtures.exists() else []
    observations = {row['input']: row['oracles'] for row in existing if 'oracles' in row}
    rows = {}
    for value, reason in cases():
        row = dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
        if value in observations:
            row['oracles'] = observations[value]
        if value in rows and rows[value] != row:
            raise ValueError('Conflicting independent fixture for ' + name)
        rows[value] = row
    encoded = json.dumps(list(rows.values()), indent=4, ensure_ascii=False) + '\n'
    if check:
        if fixtures.read_text() != encoded:
            raise SystemExit('Fixture drift in ' + name)
    else:
        fixtures.write_text(encoded)
    print(name, len(rows))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    check = parser.parse_args().check
    freeze('th-moa', 'docs/reference/th.md#th-moa-provenance', moa, check)
    freeze('nl-onderwijsnummer', 'docs/reference/nl.md#nl-onderwijsnummer-provenance', onderwijsnummer, check)
    freeze('ad-nrt', 'docs/reference/ad.md#ad-nrt-provenance', nrt, check)
