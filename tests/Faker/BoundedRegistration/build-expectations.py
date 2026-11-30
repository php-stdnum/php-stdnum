#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build independent seed-stream and boundary vectors for the seven registration and account profiles."""
import argparse
import hashlib
import json
from pathlib import Path
from runpy import run_path

HERE = Path(__file__).resolve().parent
reference = run_path(str(HERE.parent / 'Arithmetic/build-expectations.py'))
words, draw = reference['words'], reference['draw']
# These seeds place the first positive six-digit serial draw immediately either
# side of each decimal width transition, including the thousands separator.
TRANSITIONS = [297865, 709926, 106075, 698023, 2419766, 1938903, 218928, 834706, 6892796, 721209]
SEEDS = reference['SEEDS'] + TRANSITIONS
# BMF ZG annex G, error 041: residue -> lowercase Firmenbuch check letter.
LETTERS = ('a', 'b', 'd', 'f', 'g', 'h', 'i', 'k', 'm', 'p', 's', 't', 'v', 'w', 'x', 'y', 'z')


def positive_serial(stream):
    return 1 + draw(stream, 999999)


def business(stream):
    serial = positive_serial(stream)
    return f'{serial}{LETTERS[serial % 17]}'


def general_qst(stream):
    # Revenu Québec taxi display: the first ten digits are a single lexical field.
    return f'{draw(stream, 100000):05d}{draw(stream, 100000):05d}TQ0001'


def check_account(body):
    # SEB Telepay §8.1.1. Try the ten possible units using the published whole-account test.
    weights = (5, 4, 3, 2, 7, 6, 5, 4, 3, 2, 1)
    choices = [str(d) for d in range(10)
               if sum(int(c) * w for c, w in zip(body + str(d), weights, strict=True)) % 11 == 0]
    assert len(choices) <= 1
    return choices[0] if choices else None


def account(stream):
    body = f'1234{1 + draw(stream, 89):02d}{draw(stream, 10000):04d}'
    control = check_account(body)
    if control is None:
        digit = int(body[-1])
        body = body[:-1] + str(8 if digit == 9 else digit + 1)
        control = check_account(body)
    assert control is not None
    return body + control


def national_j(stream):
    # ONRC national J register, 2025, county 00. The letter has ASCII value 74.
    year, serial, county = '2025', f'{positive_serial(stream):06d}', '00'
    control = (74 + sum(int(digit) for digit in year + serial + county)) % 10
    return 'J' + year + serial + county + str(control)


def modern_vat(stream):
    # SARS IBIR-006 §7.16 figure A-5. Sum the decimal digits of each individual product.
    body = f'4{draw(stream, 100000000):08d}'
    total = sum(sum(map(int, str(int(d) * w))) for d, w in zip(body, (2, 1, 2, 1, 2, 1, 2, 1, 2), strict=True))
    return body + str((90 - total) % 10)


PROFILES = {
    'at.businessid': business,
    'ca.qst': general_qst,
    'fi.associationid': lambda r: str(positive_serial(r)),
    'is.vsk': lambda r: f'{draw(r, 1000000):06d}',
    'no.kontonummer': account,
    'ro.onrc': national_j,
    'za.vat': modern_vat,
}


def build():
    values = {name: [make(words(seed)) for seed in SEEDS] for name, make in PROFILES.items()}
    first_low, first_high, second_low, second_high = reference['SEEDS'][-6:-2]
    assert [positive_serial(words(seed)) for seed in TRANSITIONS] == [9, 10, 99, 100, 999, 1000, 9999, 10000, 99999, 100000]
    assert set(v[-1] for v in values['at.businessid']) == set(LETTERS)
    assert business(words(first_low)) == '1b' and business(words(first_high)) == '999999m'
    assert general_qst(words(first_low))[:5] == '00000' and general_qst(words(first_high))[:5] == '99999'
    assert general_qst(words(second_low))[5:10] == '00000' and general_qst(words(second_high))[5:10] == '99999'
    assert PROFILES['is.vsk'](words(first_low)) == '000000' and PROFILES['is.vsk'](words(first_high)) == '999999'
    assert check_account('1234105678') == '9'  # SEB worked account.
    assert {v[4:6] for v in values['no.kontonummer']} == {f'{i:02d}' for i in range(1, 90)}
    assert account(words(second_low))[6:10] == '0000' and account(words(second_high))[6:10] == '9999'
    assert set(v[-1] for v in values['no.kontonummer']) == set('0123456789')
    repaired = {}
    for seed in range(2000):
        rng = words(seed)
        body = f'1234{1 + draw(rng, 89):02d}{draw(rng, 10000):04d}'
        if check_account(body) is None:
            direction = 'lower' if body[-1] == '9' else 'raise'
            value = account(words(seed))
            assert int(value[6:10]) == int(body[6:]) + (-1 if direction == 'lower' else 1)
            repaired.setdefault(direction, seed)
    assert set(repaired) == {'raise', 'lower'}
    assert national_j(words(first_low)) == 'J2025000001004' and national_j(words(first_high)) == 'J2025999999007'
    assert modern_vat(words(first_low))[:9] == '400000000' and modern_vat(words(first_high))[:9] == '499999999'
    assert all({v[-1] for v in values[k]} == set('0123456789') for k in ('ro.onrc', 'za.vat'))
    anchors = {k: [42, first_low, first_high] for k in PROFILES}
    anchors['no.kontonummer'] += [second_low, second_high, *repaired.values()]
    anchors['ca.qst'] += [second_low, second_high]
    anchors['fi.associationid'] += TRANSITIONS
    result = {
        'additional_seeds': SEEDS[2000:],
        'seed_count': len(SEEDS),
        'profiles': {k: {'sha256': hashlib.sha256(''.join(v + '\n' for v in vs).encode()).hexdigest(),
                         'anchors': [[seed, PROFILES[k](words(seed))] for seed in anchors[k]]}
                     for k, vs in values.items()},
    }
    return json.dumps(result, indent=4) + '\n'


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    generated = build()
    fixture = HERE / 'expected.generated.json'
    if args.check:
        if fixture.read_text() != generated:
            raise SystemExit('Bounded registration Faker vector drift')
    else:
        fixture.write_text(generated)
    print(f'{len(SEEDS)} independent outputs for each of {len(PROFILES)} construction profiles')
