#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Rebuild independent examples for the cited Caribbean and Pacific TIN formats."""

import argparse
import json
from pathlib import Path


def decimal_boundaries(canonical, lengths):
    for length in lengths:
        yield '4' * length, 'invalid_length'
    for position in range(len(canonical)):
        yield canonical[:position] + 'A' + canonical[position + 1:], 'invalid_format'
    for value in ('', canonical + '\n', '\0' + canonical[1:], '０' * len(canonical),
                  ' ' + canonical, canonical + ' ', canonical[:2] + '.' + canonical[2:],
                  canonical[:2] + '/' + canonical[2:], canonical[:2] + '-' + canonical[2:]):
        yield value, 'invalid_format'


def fiji():
    # The 2025 registration table describes old allocation classes, but the
    # issuer's sample invoice in the 2023 VAT Facts brochure, p. 2, uses 29.
    # Exercise each published class and the gaps without inferring issuance.
    for code in ('00', '01', '09', '10', '26', '27', '28', '29', '30', '40',
                 '50', '60', '70', '75', '80', '90', '99'):
        yield code + '0000042', None
    yield '29-00000-0-5', None  # FRCS illustrative Shop & Spend invoice

    for digit in '0123456789':
        yield '290000004' + digit, None
        yield '01000005' + digit, None
    for code in ('01', '26', '28', '30', '50', '90', '99'):
        yield code + '00000042', 'invalid_component'
    # Format illustrated by the FRCA chief executive in 2015, with a
    # constructed payload. No uncontrolled removal of unrelated separators.
    for value in ('01-00000-4-2', '75-00000-3-1'):
        yield value, None
    for value in ('00-00000-4-2', '29-00000-4-2'):
        yield value, None
    for value in ('010-0000-4-2', '01-0000-04-2', '01-000004-2', '01-00000-42',
                  '01-00000-4-2\n', '01-00000-4-22', '29-00000-4-22', '01 00000 4 2'):
        yield value, 'invalid_format'
    yield from decimal_boundaries('010000042', (1, 8, 11, 128))


def barbados():
    # Each TAMIS number starts with 1; the remaining twelve positions are
    # digits (Barbados jurisdiction submission, section II).
    for prefix in '0123456789':
        yield prefix + '000000000042', None if prefix == '1' else 'invalid_component'
    for digit in '0123456789':
        yield '100000000005' + digit, None
    yield '1999999999999', None
    yield 'REG101364', 'invalid_format'  # BRA's example pending-registration reference
    yield from decimal_boundaries('1000000000042', (1, 10, 12, 14, 128))


def visible_six():
    for digit in '0123456789':
        yield '00004' + digit, None
    yield '999999', None
    yield from decimal_boundaries('000042', (1, 5, 7, 8, 10, 128))


def belize():
    yield from visible_six()
    # Belize's 2016 jurisdiction submission specifies all four examples
    # for one fictional holder. Only the first six digits identify the holder.
    yield '000005', None
    for value in ('00000510', '00000513', '00000566', '00004210'):
        yield value, 'invalid_length'
    yield '000005-66', 'invalid_format'
    yield '0000050', 'invalid_length'  # the modern hidden digit is never required


def grenada():
    # Six digits in Grenada's pre-migration jurisdiction submission, §II.
    # The VAT enactment makes the VAT identifier tax-specific. No G-TAX
    # generation, VAT suffix or check equation is inferred from the examples.
    yield from visible_six()
    yield '00004200', 'invalid_length'
    yield '000042-00', 'invalid_format'
    yield '000000', None


def cook_islands():
    # The jurisdiction submission's NNNNN applies to individuals and entities.
    # Vary each position independently, including the first and last digits.
    for position in range(5):
        for digit in '123456789':
            yield '0' * position + digit + '0' * (4 - position), None
    for value in ('00000', '00042', '99999'):
        yield value, None
    yield from decimal_boundaries('00042', (1, 4, 6, 128))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    options = parser.parse_args()
    for key, source_reference, cases in [('fj-tin', 'docs/reference/fj.md#fj-tin-provenance', fiji), ('bb-tin', 'docs/reference/bb.md#bb-tin-provenance', barbados),
                            ('bz-tin', 'docs/reference/bz.md#bz-tin-provenance', belize), ('gd-tin', 'docs/reference/gd.md#gd-tin-provenance', grenada),
                            ('ck-rmd', 'docs/reference/ck.md#ck-rmd-provenance', cook_islands)]:
        path = Path(__file__).with_name('fixtures') / (key + '.json')
        prior = json.loads(path.read_text()) if path.exists() else []
        observations = {row['input']: row['oracles'] for row in prior if 'oracles' in row}
        rows = []
        for value, reason in cases():
            row = dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
            if value in observations:
                row['oracles'] = observations[value]
            rows.append(row)
        assert len(rows) == len({row['input'] for row in rows})
        payload = json.dumps(rows, ensure_ascii=False, indent=4) + '\n'
        if options.check:
            if path.read_text() != payload:
                raise SystemExit('Fixture drift: ' + key)
        else:
            path.write_text(payload)
        print(key, len(rows))


if __name__ == '__main__':
    main()
