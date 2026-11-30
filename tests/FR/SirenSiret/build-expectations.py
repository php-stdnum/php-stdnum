#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Freeze independent French controls and structural Faker output before production.

Only Python integer multiplication and full-code brute-force Luhn are used. No
production PHP, Faker, external stdnum library or authority existence service is
called. All numeric test inputs are algorithm-constructed, without an issuance or
nonassignment claim. The formation sources are INSEE definitions c2047/c1841 and
the 2013 Sirene bulletin; exact evidence limitations are recorded in French SIREN / French SIRET.
"""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
MASK = (1 << 32) - 1
EDGES = [-(1 << 63), -(1 << 32), -1, 2147483648, 4294967295, 4294967296,
         (1 << 63) - 1, -42]


def luhn(value):
    total = 0
    for position, digit in enumerate(value):
        product = int(digit) * (2 if position % 2 == len(value) % 2 else 1)
        total += sum(int(character) for character in str(product))
    return total


def complete(body):
    controls = [str(control) for control in range(10) if luhn(body + str(control)) % 10 == 0]
    assert len(controls) == 1
    return body + controls[0]


class Mulberry:
    def __init__(self, seed):
        self.state = seed & MASK
        self.draws = 0

    def integer(self, low, high):
        self.state = (self.state + 0x6D2B79F5) & MASK
        value = ((self.state ^ (self.state >> 15)) * (self.state | 1)) & MASK
        value = (value ^ ((value + (((value ^ (value >> 7)) * (value | 61)) & MASK)) & MASK)) & MASK
        bits = (value ^ (value >> 14)) & MASK
        self.draws += 1
        # Exact integer division equals floor(nextFloat * inclusive span).
        return low + bits * (high - low + 1) // (1 << 32)


def fake(seed, siret):
    random = Mulberry(seed)
    body = random.integer(10_000_000, 99_999_999)
    # Library sampling policy, never a restriction on parser acceptance.
    if siret and body == 35_600_000:
        body = 35_600_001
    siren = complete(str(body))
    if not siret:
        assert random.draws == 1
        return siren
    sequence = random.integer(0, 9999)
    result = complete(siren + f'{sequence:04d}')
    assert random.draws == 2 and result[:9] != '356000000'
    return result


def native():
    bodies = ['00000000', '00000001', '00123456', '10000000', '12345678',
              '23456789', '54321098', '87654321', '99999999']
    sirens = [complete(body) for body in bodies]
    ordinary = [complete(siren + sequence) for siren in sirens for sequence in ['0000', '0001', '0010', '9999']]
    controls = {}
    siret_controls = {}
    for body in range(10_000_000, 10_000_200):
        siren = complete(str(body))
        controls.setdefault(siren[-1], siren)
        for sequence in range(10):
            siret = complete(siren + f'{sequence:04d}')
            siret_controls.setdefault(siret[-1], siret)
    assert set(controls) == set(siret_controls) == set('0123456789')
    # Complete-number-valid controls with an independently invalid SIREN.
    invalid_embedded = [complete(body + sequence) for body in ['001234567', '123456783', '356000001'] for sequence in ['0000', '0001']]
    assert all(luhn(value) % 10 == 0 and luhn(value[:9]) % 10 != 0 for value in invalid_embedded)
    special = []
    for number in range(100):
        value = '356000000' + f'{number:05d}'
        if value in ['35600000000048', '35600000000051', '35600000000056']:
            # Observed published establishments stay in the attributed corpus.
            continue
        special.append({'value': value, 'luhn_sum': luhn(value), 'digit_sum': sum(map(int, value)),
                        'valid': luhn(value) % 10 == 0 or sum(map(int, value)) % 5 == 0})
    outside = []
    for siren in [complete('00123456'), complete('12345678')]:
        for suffix in range(100):
            value = siren + f'{suffix:05d}'
            if sum(map(int, value)) % 5 == 0 and luhn(value) % 10 != 0:
                outside.append(value)
    assert outside and any(row['valid'] and row['luhn_sum'] % 10 for row in special)
    return {'schema_version': 1, 'provenance': 'Algorithm-constructed synthetic inputs; no issuance or nonassignment assertion.',
            'siren_positives': sirens, 'siret_ordinary_positives': ordinary,
            'siren_controls': [controls[str(i)] for i in range(10)],
            'siret_controls': [siret_controls[str(i)] for i in range(10)],
            'invalid_embedded_siren': invalid_embedded,
            'la_poste_constructed_cases': special, 'modulo5_outside_la_poste': outside,
            'independent_nic_counterexample': '00123456600014',
            'siren_leading_zero': '001234566', 'siret_leading_zero': '00123456600014'}


def artifacts():
    values = {'native.generated.json': native()}
    for siret in [False, True]:
        name = 'siret' if siret else 'siren'
        values[name + '-faker.generated.json'] = {'schema_version': 1, 'id': 'fr.' + name,
            'local_draws': 2 if siret else 1, 'body_min': 10_000_000, 'body_max': 99_999_999,
            'sequence_min': 0 if siret else None, 'sequence_max': 9999 if siret else None,
            'excluded_siren_body': 35_600_000 if siret else None,
            'rows': [[seed, fake(seed, siret)] for seed in list(range(2000)) + EDGES]}
    return {name: (json.dumps(value, indent=2, ensure_ascii=True) + '\n').encode() for name, value in values.items()}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    options = parser.parse_args()
    for name, data in artifacts().items():
        path = HERE / name
        if options.check:
            if not path.is_file() or path.read_bytes() != data:
                raise RuntimeError('Frozen independent expectation drift: ' + name)
        else:
            path.write_bytes(data)
        print(name, len(data), hashlib.sha256(data).hexdigest())


if __name__ == '__main__':
    main()
