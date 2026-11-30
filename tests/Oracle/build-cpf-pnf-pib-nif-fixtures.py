#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent civil and tax identifier boundaries from Costa Rican personal cédula / Bulgarian personal number of a foreigner (ЛНЧ) / Montenegrin eight-digit PIB / Algerian numéro d’identification fiscale."""
import argparse
import json
from pathlib import Path

FIXTURES = Path(__file__).with_name('fixtures')
FORMAT = 'invalid_format'
LENGTH = 'invalid_length'


def decimal_faults(width):
    for position in range(width):
        yield '0' * position + 'X' + '0' * (width - position - 1), FORMAT
    for value in ('', ' ' + '7' * width, '7' * width + '\n', '7' * width + '\0',
                  '７' * width, '٧' * width, '+' + '7' * width):
        yield value, FORMAT


def cpf_cases():
    # Synthetic libro/asiento pairs with significant zeros. Decree 15126-H-PLAN
    # art. 1(a), TSE training and Hacienda/BCCR interface spellings.
    for region in '123456789':
        yield region + '00010002', None
        yield region + '-0001-0002', None
        yield region + ' 0001 0002', None
        yield '0' + region + '00010002', None
        yield '0' + region + '-0001-0002', None
    for width in (1, 2, 3, 4):
        for size in (1, 2, 3, 4):
            yield '9-' + '7' * width + '-' + '8' * size, None
    # Article 1(a) separately labels a two-position verifier. The modern civil
    # number is the nine intervening digits. These are lexical, unassigned cases.
    for control in ('00', '01', '36', '99'):
        yield '0800010002' + control, None
    yield '999999999', None
    yield '100000000', None
    for width in (1, 7, 8, 11, 13, 128):
        yield '1' * width, LENGTH
    for value in ('000000000', '0000000000', '000000000000', '1100010002',
                  '110001000236', '0-0001-0002', '00-0001-0002', '03-12-24',
                  '01 0001 0002', '1 001 0002', '1-0001 0002', '1 0001-0002',
                  '1--2', '1-4-', '1-12345-7', '1-7-12345', '1-0001-0002-36',
                  '1–0001–0002', ' 1-2-3', '1-2-3\n', '3-101-000001'):
        yield value, FORMAT
    yield from decimal_faults(9)


def pnf_cases():
    for digit in '0123456789':
        # The standalone personal contract has no universal checksum, date of
        # birth, citizenship or legal-status inference. All last digits survive.
        yield '000000001' + digit, None
        yield digit + '999999999', None
    for width in (1, 8, 9, 11, 12, 128):
        yield '0' * width, LENGTH
    for value in ('BG0000000010', '000 000 0010', '000000001-0'):
        yield value, FORMAT
    yield from decimal_faults(10)


def pib_cases():
    # The 2018 Tax Administration procurement cover identifies the authority's
    # own PIB. The newer fiscalization specification illustrates a separate test
    # number. Neither last digit matches the 2026 rule's ISO 7064 MOD 11,10.
    yield '02010658', None
    yield '91806031', None
    # Calculate the 004/26 profile independently, from its incorporated ISO
    # definition. The parser also accepts pre-regulation eight-digit PIBs.
    for body in ('0000000', '1000000', '0000001', '9876543'):
        product = 10
        for digit in body:
            residue = (product + int(digit)) % 10
            product = ((residue or 10) * 2) % 11
        yield body + str((11 - product) % 10), None
    for digit in '0123456789':
        yield '7777777' + digit, None
    for width in (1, 6, 7, 9, 12, 13, 128):
        yield '0' * width, LENGTH
    for value in ('ME02010658', '0201065-8', '02 010 658'):
        yield value, FORMAT
    yield from decimal_faults(8)


def nif_cases():
    # Exact widths from CNRC; no issuance, class-prefix or control assumption.
    for width in (15, 20):
        for digit in '0123456789':
            yield digit + '0' * (width - 2) + digit, None
        yield from decimal_faults(width)
    # Separate bounded print layouts from the ONS D4 head-office example and
    # the Ministry of Housing's procurement identification block.
    for value in ('0 000 00 0000001 23', '0000 000 00 0001 23',
                  '9 876 54 3210000 01', '9876 543 21 0000 01'):
        yield value, None
    # Tébessa's procurement notice 16/DUAC/2026 prints 4.4.5.2 fields.
    for value in ('0000.0000.00000.01', '9876.5432.10000.01'):
        yield value, None
    for value in ('0000.0000.0000.001', '0000.0000.00000 01',
                  '0000 0000.00000.01', '0000..0000.00000.01',
                  '0000.0000.00000.01.', '0000.0000.00000.01.00001'):
        yield value, FORMAT
    for width in (1, 13, 14, 16, 17, 18, 19, 21, 128):
        yield '7' * width, LENGTH
    for value in ('0-000-00-0000001-23', '0 000 00 0000001 23 001',
                  '0 000 00 000001 023', '0 000  00 0000001 23',
                  '0000 000 0X 0001 23', '000000000000001.00',
                  'NIF000000000000001', '0000 000 00 0001 23 '):
        yield value, FORMAT


def freeze(stem, source_reference, cases, check):
    rows = {}
    for value, reason in cases:
        row = dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
        if value in rows and rows[value] != row:
            raise ValueError(f'Contradictory {stem} case')
        rows[value] = row
    file = FIXTURES / (stem + '.json')
    old = json.loads(file.read_text()) if file.exists() else []
    if check:
        if [{k: v for k, v in row.items() if k != 'oracles'} for row in old] != list(rows.values()):
            raise SystemExit('Fixture drift: ' + stem)
    else:
        for row in old:
            if 'oracles' in row and row['input'] in rows:
                rows[row['input']]['oracles'] = row['oracles']
        file.write_text(json.dumps(list(rows.values()), ensure_ascii=False, indent=4) + '\n')
    print(stem, len(rows))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for stem, source_reference, build in [('cr-cpf', 'docs/reference/cr.md#cr-cpf-provenance', cpf_cases), ('bg-pnf', 'docs/reference/bg.md#bg-pnf-provenance', pnf_cases),
                             ('me-pib', 'docs/reference/me.md#me-pib-provenance', pib_cases), ('dz-nif', 'docs/reference/dz.md#dz-nif-provenance', nif_cases)]:
        freeze(stem, source_reference, build(), args.check)
