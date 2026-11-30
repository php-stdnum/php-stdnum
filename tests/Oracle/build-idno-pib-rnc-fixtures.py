#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent source vectors for the fields in Moldovan state identification number of a legal unit / Serbian nine-digit tax identification number / Dominican nine-digit Registro Nacional de Contribuyentes."""
import argparse
import json
from pathlib import Path

DIRECTORY = Path(__file__).parent / 'fixtures'
FORMAT = 'invalid_format'
LENGTH = 'invalid_length'
COMPONENT = 'invalid_component'
CHECKSUM = 'invalid_checksum'


def lexical_cases(specimen):
    for index in range(len(specimen)):
        yield specimen[:index] + 'A' + specimen[index + 1:], FORMAT
    for text in ('', '+' + specimen, ' ' + specimen, specimen + '\n', specimen + '\x00',
                 '０' * len(specimen), specimen[:2] + ' ' + specimen[2:]):
        yield text, FORMAT
    for text in (specimen[:-1], specimen + '0', '0' * 128):
        yield text, LENGTH


def idno_cases():
    # HG 272/2002, Annex 2, Fig. 5 marks this value as "Exemplu".
    example = '1012001123456'
    yield from lexical_cases(example)
    yield example, None
    for lead in '023456789':
        yield lead + example[1:], COMPONENT
    for digit in '0123456789':
        yield '100000000000' + digit, None
    yield '1999999999999', None
    yield '1-012-001-12345-6', FORMAT


def pib_digit(body):
    # Hybrid ISO 7064 MOD 11,10. Start with product ten, add each digit,
    # replace a zero residue by ten, then double and reduce modulo eleven.
    product = 10
    for digit in body:
        total = (product + int(digit)) % 10
        product = (2 * (total or 10)) % 11
    return str((11 - product) % 10)


def pib_cases():
    assert pib_digit('10002094') == '3'  # Serbian Tax Administration tender, p. 4.
    assert pib_digit('10000001') == '6' and pib_digit('99999999') == '5'
    yield from lexical_cases('100000016')
    yield '1-0000-001-6', FORMAT
    yield '1000000000000', LENGTH  # JMBG class is outside the nine-digit parser.
    for body in ('00000000', '09999999', '10000000'):
        for digit in '0123456789':
            yield body + digit, COMPONENT
    # Adjacent lower/upper boundaries and all ten terminal substitutions.
    for body in ('10000001','10000002','10101010','99999998','99999999'):
        for digit in '0123456789':
            yield body + digit, None if digit == pib_digit(body) else CHECKSUM


def rnc_cases():
    # CA3762 prints 130-99999-1 as its field illustration. DGII notice
    # 17-26 independently uses the 1-2-5-1 display for the agency's own field.
    example = '130999991'
    yield from lexical_cases(example)
    for text in (example, '130-99999-1', '1-30-99999-1', '130-999999', '000-000000',
                 '000000000', '000-00000-0', '0-00-00000-0',
                 '400000000', '500000000', '999999999'):
        yield text, None
    for digit in '0123456789':
        yield '10000000' + digit, None
    for text in ('13099999100', '10000000000'):
        yield text, LENGTH
    for text in ('1-30-99999-1-', '13-0-99999-1', '13-099999-1', '13099999-1',
                 '1-30999991', '130--99999-1', '130-9999-91', '130-99999-10',
                 '130 99999 1', '1/30/99999/1', '130–99999–1',
                 '130-99999-1\n',' 1-30-99999-1','E310000000001'):
        yield text, FORMAT


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, source_reference, cases in [('md-idno', 'docs/reference/md.md#md-idno-provenance', idno_cases), ('rs-pib', 'docs/reference/rs.md#rs-pib-provenance', pib_cases),
                             ('do-rnc', 'docs/reference/do.md#do-rnc-provenance', rnc_cases)]:
        path = DIRECTORY / (name + '.json')
        existing = json.loads(path.read_text()) if path.exists() else []
        expected = [dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
                    for value, reason in cases()]
        if len({r['input'] for r in expected}) != len(expected):
            raise ValueError('Duplicate fixture for ' + name)
        if args.check:
            actual = [{k: v for k, v in row.items() if k != 'oracles'} for row in existing]
            if actual != expected:
                raise SystemExit('Source fixture drift: ' + name)
        else:
            observations = {row['input']: row['oracles'] for row in existing if 'oracles' in row}
            for row in expected:
                if row['input'] in observations:
                    row['oracles'] = observations[row['input']]
            path.write_text(json.dumps(expected, ensure_ascii=False, indent=4) + '\n')


if __name__ == '__main__':
    main()
