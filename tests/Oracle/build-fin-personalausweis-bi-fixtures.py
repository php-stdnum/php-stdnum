#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Civil-register and identity-document fixtures from Azerbaijani personal identification number / German identity card serial number / Angolan citizen identity card number / Mozambican civil identification number on the Bilhete de Identidade."""
import argparse
import json
from pathlib import Path
from string import ascii_uppercase, digits


def boundaries(sample, invalid_lengths):
    for length in (*invalid_lengths, 128):
        yield '4' * length, 'invalid_length'
    for value in ('', sample + '\n', ' ' + sample, sample + ' ', sample.lower(),
                  '０' + sample[1:], sample[:-1] + '\0', sample[:2] + '-' + sample[2:]):
        yield value, 'invalid_format'


def fin():
    # Ministry of Economy's origin-certificate guide and State Tax fig. 8.
    sample = '0AZ7K2Q'
    yield sample, None
    for char in digits + ascii_uppercase:
        yield char * 7, 'invalid_format' if char in 'IO' else None
    for pos in range(7):
        for bad in ('I', 'O', '.', 'i'):
            yield sample[:pos] + bad + sample[pos+1:], 'invalid_format'
    yield from boundaries(sample, (1, 6, 8, 9))


def personalausweis():
    # § 2(8), Annex 3 no. 9; the Foreign Office allocation note; BMI March 2025.
    yield '000000042', None
    yield '000000000', None
    yield 'LZ6311T47', None  # BMI's explicitly fictional 2024 MUSTER card.
    yield 'L7C4MN2RX', None
    for char in ascii_uppercase:
        yield char + '00000042', None if char in 'LMNPRTVWXY' else 'invalid_format'
        yield char + '0000042', None  # Separate temporary/replacement serial.
        yield 'LJ' + char + '7' * 6, 'invalid_format' if char in 'ABDEIOQSU' else None
    yield 'LNYTGWMFP', None  # Pre-November 2023 all-letter exception.
    yield 'L0YTGWMFP', None  # Pre-November 2021 zero.
    for pos in range(8):
        yield 'Z0000042'[:pos] + '!' + 'Z0000042'[pos+1:], 'invalid_format'
    for value in ('00000042', '000C00042', 'L123456C', '0000000A'):
        yield value, 'invalid_format'
    yield from boundaries('L7C4MN2RX', (1, 6, 7, 10))


def angolan_bi():
    # Nine sequence digits, two alphanumerics, two version places, one control digit.
    yield '000000042AB017', None
    for pair in ('00', 'AA', 'X0', '0X', 'ZZ'):
        for version in ('00', '01', '99', 'A0'):
            yield '000000000' + pair + version + '4', None
    for digit in digits:
        yield '999999999XX99' + digit, None
    for pos in (*range(9), 13):
        yield '000000042AB017'[:pos] + 'X' + '000000042AB017'[pos+1:], 'invalid_format'
    yield from boundaries('000000042AB017', (1, 10, 13, 15))


def mozambican_bi():
    # DNIC retrospective, slides 6–8 and 15. All holder examples are synthetic
    # except the issuer's expressly marked SPECIMEN (slide 8).
    for value in ('0000042', '0000000', '004200007Z', '000000000A',
                  '110100005500C', '010100000042A', '9999999999999'):
        yield value, None
    for char in ascii_uppercase + digits:
        yield '000000000042' + char, None
    for pos in range(12):
        yield '1' * pos + 'A' + '1' * (11-pos) + 'B', 'invalid_format'
    for value in ('00000A0', '0000000000', 'A00000000B', 'AA0000001'):
        yield value, 'invalid_length' if len(value) == 9 else 'invalid_format'
    yield from boundaries('010100000042A', (1, 6, 8, 11, 12, 14))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    options = parser.parse_args()
    profiles = [('az-fin', 'docs/reference/az.md#az-fin-provenance', fin), ('de-personalausweis', 'docs/reference/de.md#de-personalausweis-provenance', personalausweis),
                ('ao-bi', 'docs/reference/ao.md#ao-bi-provenance', angolan_bi), ('mz-bi', 'docs/reference/mz.md#mz-bi-provenance', mozambican_bi)]
    for name, source_reference, cases in profiles:
        path = Path(__file__).with_name('fixtures') / (name + '.json')
        existing = json.loads(path.read_text()) if path.exists() else []
        oracles = {row['input']: row['oracles'] for row in existing if 'oracles' in row}
        rows = []
        for value, reason in cases():
            row = dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
            if value in oracles:
                row['oracles'] = oracles[value]
            rows.append(row)
        assert len(rows) == len({r['input'] for r in rows}), name
        output = json.dumps(rows, ensure_ascii=False, indent=4) + '\n'
        if options.check:
            if path.read_text() != output:
                raise SystemExit('Fixture drift: ' + name)
        else:
            path.write_text(output)
        print(name, len(rows))


if __name__ == '__main__':
    main()
