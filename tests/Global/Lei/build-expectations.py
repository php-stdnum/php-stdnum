#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent LEI controls (Python arbitrary integers) and seeded test policy.

No PHP source, validator, Faker or generated number lookup is used. ISO 17442
expands A..Z to 10..35, appends 00 to the eighteen-character body and subtracts
the Euclidean remainder from 98. Published identity anchors are not generated.
The Faker expectation uses the separately frozen library sampling policy, not
an assertion of issuer allocation: 5067 + 00 + twelve 0..9/A..Z draws.
"""
import argparse
import json
from pathlib import Path

MASK = (1 << 32) - 1
ALNUM = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'
PREFIX = '506700'


def expanded(value):
    return ''.join(str(ALNUM.index(c)) if c.isalpha() else c for c in value)


def number(body):
    assert len(body) == 18 and all(c in ALNUM for c in body)
    return body + f'{98 - int(expanded(body) + "00") % 97:02d}'


def words(seed):
    state = seed & MASK
    while True:
        state = (state + 0x6D2B79F5) & MASK
        value = ((state ^ (state >> 15)) * (state | 1)) & MASK
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & MASK)) & MASK
        yield (value ^ (value >> 14)) & MASK


def fake(seed):
    stream = words(seed)
    return number(PREFIX + ''.join(ALNUM[next(stream) * 36 // (1 << 32)] for _ in range(12)))


def render():
    cases = [
        ('all zeros retain width', '0' * 18),
        ('leading zero issuer', '000100ABCDEFGHIJKL'),
        ('alphabetic issuer', 'AZI900ABCDEFGHIJKL'),
        ('unallocated prefix is not looked up', 'ZZZZ00ZYXWVUTSRQPO'),
        ('nonzero reserved tuple is not dated by text', 'A0B1ZZ000000000000'),
        ('legacy-style free body', 'ABCDEFGHIJKLMNOPQR'),
    ]
    cases += [('complete ' + c + ' mapping', c * 18) for c in ALNUM]
    positives = [{'label': label, 'value': number(body), 'body': body,
                  'expanded': expanded(body), 'remainder_with_00': int(expanded(body) + '00') % 97}
                 for label, body in cases]
    # Enumerate every residue using independent whole-number arithmetic.
    residues = {}
    for tail in range(10000):
        body = '506700' + f'{tail:012d}'
        rem = int(expanded(body) + '00') % 97
        residues.setdefault(rem, {'remainder': rem, 'value': number(body)})
        if len(residues) == 97:
            break
    assert len(residues) == 97
    legacy = []
    # Mathematical equivalent representations, admitted without issue-date
    # verification by the documented compatibility policy, not modern issuance.
    for pair, ordinary in [('00', '97'), ('01', '98'), ('99', '02')]:
        item = next(row for row in residues.values() if row['value'].endswith(ordinary))
        value = item['value'][:-2] + pair
        assert int(expanded(value)) % 97 == 1
        legacy.append({'label': 'legacy residue-equivalent control ' + pair, 'value': value})
    anchor = '506700GE1G29325QX363'
    assert number(anchor[:18]) == anchor and int(expanded(anchor)) % 97 == 1
    native = {'schema_version': 1, 'id': 'global.lei',
              'published_anchor': {'value': anchor, 'source_url': 'https://www.gleif.org/en/organizational-identity/lei-vlei/the-legal-entity-identifier-lei',
                                   'meaning': 'GLEIF publishes its own LEI; no current registration inferred'},
              'synthetic_positives': positives, 'residues': [residues[i] for i in range(97)],
              'legacy_equivalents': legacy}
    seeds = list(range(2000)) + [-1, -42, (1 << 31) - 1, (1 << 32) - 1,
                                 1 << 32, (1 << 32) + 42, -(1 << 63), (1 << 63) - 1]
    faker = {'schema_version': 1, 'id': 'global.lei', 'prefix': PREFIX,
             'alphabet': ALNUM, 'local_draws': 12, 'rows': [[seed, fake(seed)] for seed in seeds]}
    return {name: (json.dumps(value, indent=2) + '\n').encode()
            for name, value in [('native.generated.json', native), ('faker.generated.json', faker)]}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for filename, content in render().items():
        target = Path(__file__).with_name(filename)
        if args.check:
            if not target.is_file() or target.read_bytes() != content:
                raise SystemExit('LEI expectation fixture missing or stale: ' + filename)
        else:
            target.write_bytes(content)
    print('LEI independent expectations: 42 synthetic bodies, 97 residues, 3 legacy controls, 2008 seeds')


if __name__ == '__main__':
    main()
