#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build LEI and banking comparison inputs from independent formation fixtures."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
TARGET = HERE / 'lei-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
MERGED_COUNT = 16975
MERGED_SHA256 = 'ff3072944093106b9c849abc7b72a3d1f1bdf13e741a590c511c8b011e77563e'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    # PHP leaves ASCII DEL literal and escapes non-ASCII code points.
    return ''.join(json.dumps(character)[1:-1] if ord(character) >= 128 else character
                   for character in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def build():
    names = ['tests/Differential/CommonSet/bank-inputs.generated.json',
             'tests/Global/Lei/native.generated.json', 'tests/Global/Lei/faker.generated.json',
             'tests/Global/Iban/registry-103.json']
    bank, native, faker, iban = [json.loads((REPO / name).read_text()) for name in names]
    assert bank['historical_count'] == 14705 and bank['historical_sha256'] == HISTORICAL_SHA256
    assert len(bank['inputs']) == 1171 and digest(canonical(bank['inputs'])) == bank['inputs_sha256']
    assert native['schema_version'] == faker['schema_version'] == 1
    assert native['id'] == faker['id'] == 'global.lei'
    assert len(native['synthetic_positives']) == 42 and len(native['residues']) == 97
    assert len(native['legacy_equivalents']) == 3 and len(faker['rows']) == 2008
    anchor = native['published_anchor']['value']
    assert anchor == '506700GE1G29325QX363' and len(anchor) == 20
    inputs = set(bank['inputs'])
    inputs.add(anchor)
    inputs.add(anchor.lower())
    for key in ['synthetic_positives', 'residues', 'legacy_equivalents']:
        for row in native[key]:
            inputs.add(row['value'])
            inputs.add(row['value'].lower())
    # A bounded independent seeded subset, not the production Faker.
    for row in faker['rows'][:10] + faker['rows'][-8:]:
        inputs.add(row[1])
    for position in range(20):
        for character in '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ':
            inputs.add(anchor[:position] + character + anchor[position + 1:])
        for character in [' ', '-', '.', '_', '\t', '\x00', 'é', '１']:
            inputs.add(anchor[:position] + character + anchor[position + 1:])
    for width in range(1, 25):
        inputs.add((anchor + 'ABCD')[:width])
    for whitespace in [' ', '\t', '\r', '\n', '\v', '\f']:
        inputs.add(whitespace + anchor + whitespace)
    inputs.update(['', '\u00a0' + anchor, anchor + '\u2003', ' ' * 108 + anchor,
                   ' ' * 109 + anchor, '9' * 128, '9' * 129])
    # Independently solve both congruences under the actual AT20/5!n11!n form.
    # These joint readings prove why detection must preserve an ambiguity.
    profile = next(row for row in iban['profiles'] if row['country'] == 'AT')
    assert profile['length'] == 20 and profile['bban'] == '5!n11!n'
    expand = lambda text: ''.join(str(ord(c) - 55) if 'A' <= c <= 'Z' else c for c in text)
    joint = []
    for control in range(2, 99):
        prefix = 'AT' + str(control).zfill(2)
        body_remainder = (1 - int(expand(prefix)) * pow(10, 16, 97)) % 97
        for serial in range(1, 10):
            value = prefix + str(body_remainder + 97 * serial).zfill(16)
            if int(expand(value[4:] + value[:4])) % 97 == 1 and 2 <= int(value[-2:]) <= 98:
                assert int(expand(value)) % 97 == 1 and value[4:6] == '00'
                joint.append(value)
                inputs.update([value, value.lower()])
    assert len(joint) == 9
    values = sorted(inputs)
    assert len(values) == 2273 and digest(canonical(values)) == 'f08786eaa1d7d6cc0160e4f5672bd1d3adef5e7e5d28a509cbfe8d621792d287'
    return {'schema': 1, 'historical_count': 14705, 'historical_sha256': HISTORICAL_SHA256,
            'sources': {name: digest((REPO / name).read_bytes()) for name in names},
            'inputs': values, 'inputs_sha256': digest(canonical(values)),
            'merged_count': MERGED_COUNT, 'merged_sha256': MERGED_SHA256}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--base-inputs', type=Path, default=HERE / 'base-inputs.json')
    args = parser.parse_args()
    document = build()
    if args.base_inputs:
        old = json.loads(args.base_inputs.read_text())
        assert len(old) == 14705 and digest(canonical(old)) == HISTORICAL_SHA256
        merged = sorted(set(old + document['inputs']))
        assert len(merged) == MERGED_COUNT and digest(canonical(merged)) == MERGED_SHA256
    expected = (json.dumps(document, indent=2) + '\n').encode()
    if args.check:
        if not TARGET.is_file() or TARGET.read_bytes() != expected:
            raise SystemExit('The independent LEI comparison corpus is missing or stale.')
    else:
        TARGET.write_bytes(expected)
    print(str(len(document['inputs'])) + ' explicit banking+LEI inputs; qualified union ' + str(MERGED_COUNT))


if __name__ == '__main__':
    main()
