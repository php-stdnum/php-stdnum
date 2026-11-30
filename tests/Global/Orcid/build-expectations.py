#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-first ORCID arithmetic/PRNG expectations; imports no production code.

ORCID's structure page names MOD11-2 and fifteen body digits. Controls below
are found by exhaustive weighted completion (Annex A of ISO27729:2024), then
checked against a separately written unreduced ORCID recurrence. No value is
submitted to a registry or claimed assigned/authenticated.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
SOURCE = 'https://support.orcid.org/hc/en-us/articles/360006897674-Structure-of-the-ORCID-Identifier'
WEIGHTS = [pow(2, position, 11) for position in range(15, 0, -1)]
MASK = 2**32 - 1


def weighted(body):
    assert len(body) == 15 and body.isascii() and body.isdecimal()
    products = [int(digit) * weight for digit, weight in zip(body, WEIGHTS)]
    candidates = [control for control in range(11) if (sum(products) + control) % 11 == 1]
    assert len(candidates) == 1
    return candidates[0], products


def iterative(body):
    total = 0
    for digit in body:
        total = (total + int(digit)) * 2
    return (12 - total % 11) % 11


def code(body):
    control, _ = weighted(body)
    assert control == iterative(body)
    return body + ('X' if control == 10 else str(control))


def grouped(raw):
    return '-'.join(raw[index:index + 4] for index in range(0, 16, 4))


def sample(seed):
    state = seed & MASK
    body, words = '00000002', []
    for _ in range(7):
        state = (state + 0x6D2B79F5) & MASK
        word = ((state ^ (state >> 15)) * (state | 1)) & MASK
        word ^= (word + (((word ^ (word >> 7)) * (word | 61)) & MASK)) & MASK
        word = (word ^ (word >> 14)) & MASK
        words.append(word)
        body += str(word * 10 // 2**32)
    return code(body), words


def build():
    assert WEIGHTS == [10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2]
    official = []
    for value in ['0000000218250097', '0000000151093700', '000000021694233X']:
        control, products = weighted(value[:15])
        assert code(value[:15]) == value
        official.append({'value': value, 'grouped': grouped(value), 'uri': 'https://orcid.org/' + grouped(value),
                         'body_sum': sum(products), 'control_value': control,
                         'complete_sum': sum(products) + control, 'status': 'official_structural_illustration', 'source': SOURCE})
    controls, residues = {}, {}
    for suffix in range(100):
        body = str(suffix).zfill(15)
        value = code(body)
        control, products = weighted(body)
        row = {'body': body, 'value': value, 'body_sum': sum(products), 'body_remainder': sum(products) % 11,
               'control': value[-1], 'control_value': control}
        controls.setdefault(control, row)
        residues.setdefault(row['body_remainder'], row)
    assert set(controls) == set(residues) == set(range(11))
    positional = [code('0' * position + str(digit) + '0' * (14 - position))
                  for position in range(15) for digit in range(10)]
    # Numeric body neighbours of all four exact source-printed range endpoints.
    range_bodies = [15000000, 35000000, 900000000000, 900100000000]
    boundaries = [code(str(body + offset).zfill(15)) for body in range_bodies for offset in [-1, 0, 1]]
    boundaries += [code('0' * 15), code('1' + '0' * 14), code('9' * 15), code('000000020000000'), code('000000029999999')]
    native = {
        'schema_version': 1, 'identity': 'Open Researcher and Contributor ID', 'registry_id': 'global.orcid',
        'source': SOURCE, 'source_observed_date': '2026-11-10', 'control_standard': 'ISO/IEC 7064:2003 MOD 11-2',
        'comparison_standard': 'ISO 27729:2024 Annex A', 'body_width': 15, 'canonical_width': 16,
        'weights': WEIGHTS, 'check_weight': 1, 'target_remainder': 1,
        'official_examples': official, 'controls': [controls[index] for index in range(11)],
        'residuals': [residues[index] for index in range(11)], 'positional': positional, 'boundaries': boundaries,
        'typical_ranges': [['0000-0001-5000-0007', '0000-0003-5000-0001'], ['0009-0000-0000-0000', '0009-0010-0000-0000']],
        'sampling_prefix': '00000002', 'sampling_body_min': '000000020000000', 'sampling_body_max': '000000029999999',
    }
    seeds = list(range(2000)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                               4294967338, -9223372036854775808, 9223372036854775807]
    faker = {'schema_version': 1, 'algorithm': 'mulberry32', 'local_draws': 7, 'body_width': 15,
             'prefix': '00000002', 'digit_range': [0, 9],
             'policy': 'Local structural arithmetic only. No ORCID registration, assignment or authentication.',
             'rows': [{'seed': seed, 'orcid': sample(seed)[0], 'draws_u32': sample(seed)[1]} for seed in seeds]}
    assert {row['orcid'][-1] for row in faker['rows'][:2000]} == set('0123456789X')
    assert all(15000000 <= int(row['orcid'][:15]) <= 35000000 for row in faker['rows'])
    return {'native.generated.json': native, 'faker.generated.json': faker}


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, data in build().items():
        encoded = (json.dumps(data, indent=2, ensure_ascii=False) + '\n').encode()
        target = HERE / name
        if args.check:
            if not target.is_file() or target.read_bytes() != encoded:
                raise SystemExit('ORCID independent fixture drift: ' + name)
        else:
            target.write_bytes(encoded)
    print('ORCID: 3 official illustrations;11 controls/residues;150 positional;17 boundaries;2008 seven-draw seed cases; ' + ('exact' if args.check else 'written'))
