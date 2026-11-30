#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build independent bounded arithmetic Faker vectors from the per-field source equations."""
import argparse
import hashlib
import json
import runpy
from pathlib import Path

HERE = Path(__file__).resolve().parent
PRNG = runpy.run_path(str(HERE.parent / 'Arithmetic/build-expectations.py'))
SEEDS = PRNG['SEEDS']
WORDS = PRNG['words']
CUPS_LETTERS = 'TRWAGMYFPDXBNJZSQVHLCKE'


def integer(stream, first, last):
    return first + next(stream) * (last - first + 1) // (1 << 32)


def body_digits(stream, width):
    return str(integer(stream, 0, 10 ** width - 1)).zfill(width)


def weighted(text, weights):
    return sum(int(char) * weight for char, weight in zip(text, weights, strict=True))


def mod11_body(stream, first, last, weights):
    """Inspect candidate units in the original decimal block, without crossing a period or series."""
    body = str(integer(stream, first, last))
    units = int(body[-1])
    for candidate_units in (units, units + 1 if units < 9 else units - 1):
        stem = body[:-1] + str(candidate_units)
        residue = weighted(stem, weights) % 11
        if residue < 10:
            return stem, str(residue)
    raise AssertionError('Changing the units by one must yield a representable residue.')


def unp(stream):
    stem, digit = mod11_body(stream, 10000000, 18999999, (29, 23, 19, 17, 13, 7, 5, 3))
    return stem + digit


def nit(stream):
    stem = str(integer(stream, 800000000, 899999999))
    # DIAN MUISCA applies primes 3, 7, ... from units to the left.
    r = weighted(stem, (41, 37, 29, 23, 19, 17, 13, 7, 3)) % 11
    return stem + '-' + str([0, 1, 9, 8, 7, 6, 5, 4, 3, 2, 1][r])


def cups(stream):
    body = '0987' + body_digits(stream, 6) + body_digits(stream, 6)
    a, b = divmod(int(body) % 529, 23)
    return 'ES' + body + CUPS_LETTERS[a] + CUPS_LETTERS[b]


def ecnumber(stream):
    stem, digit = mod11_body(stream, 200001, 299999, (1, 2, 3, 4, 5, 6))
    return stem[:3] + '-' + stem[3:] + '-' + digit


def luhn(body):
    for digit in '0123456789':
        contributions = [int(value) * (2 if i % 2 else 1)
                         for i, value in enumerate(reversed(body + digit))]
        if sum(sum(map(int, str(n))) for n in contributions) % 10 == 0:
            return body + digit
    raise AssertionError('No Luhn digit')


def hp(stream):
    return luhn(str(integer(stream, 51, 52)) + body_digits(stream, 6))


def pib(stream):
    body = body_digits(stream, 7)
    # Verify the whole word against the ISO 7064 recurrence.
    return PRNG['hybrid'](body, 10)


def account(stream):
    stem = body_digits(stream, 6)
    # IRD 2026/27 D weights 7…1. Find a completing decimal digit directly.
    units = int(stem[-1])
    for candidate_units in (units, units + 1 if units < 9 else units - 1):
        prefix = stem[:-1] + str(candidate_units)
        for digit in '0123456789':
            base = prefix + digit
            if weighted(base, (7, 6, 5, 4, 3, 2, 1)) % 11 == 0:
                return '0865230' + base + '0' + body_digits(stream, 3)
    raise AssertionError('Moving the weight-two digit must expose a decimal completion.')


def ruc(stream):
    body = str(integer(stream, 80000000, 89999999))
    r = weighted(body[::-1], tuple(range(2, 10))) % 11
    return body + '-' + str([0, 0, 9, 8, 7, 6, 5, 4, 3, 2, 1][r])


def inn(stream):
    body = '7702' + body_digits(stream, 5)
    return body + str(weighted(body, (2, 4, 10, 3, 5, 9, 4, 6, 8)) % 11 % 10)


def tin(stream):
    return luhn('0' + body_digits(stream, 8))


CONSTRUCT = {
    'by.unp': unp, 'co.nit': nit, 'es.cups': cups, 'eu.ecnumber': ecnumber,
    'il.hp': hp, 'me.pib': pib, 'nz.bank_account': account, 'py.ruc': ruc,
    'ru.inn': inn, 'za.tin': tin,
}


def build():
    # Independent publication anchors in the corresponding identifier profiles.
    q, r = divmod(int('0987543210987654') % 529, 23)
    assert CUPS_LETTERS[q] + CUPS_LETTERS[r] == 'ZF'
    assert weighted('1954512', (7, 6, 5, 4, 3, 2, 1)) % 11 == 0
    assert luhn('52001446') == '520014465'
    assert weighted('200001', tuple(range(1, 7))) % 11 == 8
    assert luhn('000133905') == '0001339050'
    result = {}
    for identifier, construct in CONSTRUCT.items():
        rows = [construct(WORDS(seed)) for seed in SEEDS]
        low, high, low2, high2, *_ = rows[-6:]
        if identifier == 'by.unp':
            assert low == '100000007' and high == '189999998'
        elif identifier == 'co.nit':
            assert low.startswith('800000000-') and high.startswith('899999999-')
        elif identifier == 'es.cups':
            assert low[6:12] == low2[12:18] == '000000' and high[6:12] == high2[12:18] == '999999'
            assert all({v[i] for v in rows} == set(CUPS_LETTERS) for i in (-1, -2))
        elif identifier == 'eu.ecnumber':
            assert low == '200-001-8' and high.startswith('299-999-')
        elif identifier == 'il.hp':
            assert low[:2] == '51' and high[:2] == '52' and low2[2:8] == '000000' and high2[2:8] == '999999'
        elif identifier == 'me.pib':
            assert low[:7] == '0000000' and high[:7] == '9999999'
        elif identifier == 'nz.bank_account':
            assert low[7:14] == '0000000' and high[7:14] == '9999981'
            assert low2[-4:] == '0000' and high2[-4:] == '0999'
        elif identifier == 'py.ruc':
            assert low.startswith('80000000-') and high.startswith('89999999-')
        elif identifier == 'ru.inn':
            assert low[:9] == '770200000' and high[:9] == '770299999'
        elif identifier == 'za.tin':
            assert low == '0000000000' and high[:9] == '099999999'
        if identifier != 'es.cups':
            index = 13 if identifier == 'nz.bank_account' else -1
            assert {v[index] for v in rows} == set('0123456789')
        indices = [0, 1, 2, 3, 42, *range(len(SEEDS) - 6, len(SEEDS))]
        result[identifier] = {
            'anchors': [[SEEDS[i], rows[i]] for i in indices],
            'sha256': hashlib.sha256(''.join(x + '\n' for x in rows).encode()).hexdigest(),
        }
    return json.dumps({'seed_count': len(SEEDS), 'additional_seeds': SEEDS[2000:], 'rows': result}, indent=4) + '\n'


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    expected = build()
    target = HERE / 'expected.generated.json'
    if args.check:
        if target.read_text() != expected:
            raise SystemExit('Independent bounded arithmetic Faker expectations differ')
    else:
        target.write_text(expected)
    print(f'{len(SEEDS)} reference seeds for each of {len(CONSTRUCT)} bounded arithmetic generators')
