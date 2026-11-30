#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Collect ISRC field boundaries from specification fixtures and independently sampled PRNG values."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'isrc-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
MERGED_COUNT = 49348
MERGED_SHA256 = '2bf2695db5b7962c54b3587440fa799c8fa9eb1a423668609237b214d8d1dc7d'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def build(historical=None):
    names = ['tests/Differential/CommonSet/ismn-inputs.generated.json',
             'tests/Global/Isrc/native.generated.json',
             'tests/Global/Isrc/faker.generated.json',
             'tests/Differential/CommonSet/build-isrc-inputs.py']
    previous, native, faker = [json.loads((ROOT / name).read_text()) for name in names[:-1]]
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == 37790 and len(previous['inputs']) == 23143
    assert digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    assert native['schema_version'] == faker['schema_version'] == 1
    assert native['agency_list_version'] == '2026-10' and len(native['agency_codes']) == 228
    assert faker['local_draws'] == 1 and faker['prefix'] == 'USAAA' and faker['reference_year'] == '20'
    assert len(faker['rows']) == 2010 and [r['seed'] for r in faker['rows'][:2000]] == list(range(2000))
    assert all(len(row['draws_u32']) == 1 for row in faker['rows'])
    inputs = set(previous['inputs'])
    for row in native['illustrations']:
        inputs.update([row['value'], row['printed']])
    inputs.update(native['constructed'])
    for prefix in native['nonallocatable_prefixes']:
        for year in ['00', '25', '26', '27', '99']:
            inputs.add(prefix + year + '00000')
    for row in faker['rows']:
        value = row['isrc']
        assert len(value) == 12 and value.startswith('USAAA20') and value[7:].isascii() and value[7:].isdecimal()
        inputs.update([value, value.lower(), 'ISRC ' + value[:2] + '-' + value[2:5] + '-' + value[5:7] + '-' + value[7:]])
    for a in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
        for b in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
            for year in ['00', '25', '26', '27', '99']:
                inputs.add(a + b + 'X0A' + year + '00000')
    for anchor in ['USAAA2000000', 'USAAA2099999', 'TCABC2500000', 'TCABC2600000', 'QT0A10000000', 'AA6QZ2000047']:
        printed = anchor[:2] + '-' + anchor[2:5] + '-' + anchor[5:7] + '-' + anchor[7:]
        inputs.update([anchor, anchor.lower(), printed, printed.lower(), 'ISRC ' + anchor, 'ISRC ' + printed,
                       'ISRC' + anchor, 'ISRC  ' + anchor, 'isrc ' + anchor, 'ISRC\t' + anchor,
                       '\u00a0' + anchor, anchor + '\u2003',
                       ' ' * (128 - len(anchor)) + anchor, ' ' * (129 - len(anchor)) + anchor])
        for position in range(len(anchor)):
            for character in '0123456789AZaz-.\t\x00é１':
                inputs.add(anchor[:position] + character + anchor[position + 1:])
        for position in range(1, len(anchor)):
            for separator in [' ', '-', '  ', '--', ' -', '- ', '.', '\t', '/']:
                inputs.add(anchor[:position] + separator + anchor[position:])
        for length in range(1, 19):
            inputs.add((anchor + '0' * 20)[:length])
        for whitespace in [' ', '\t', '\r', '\n', '\v', '\f']:
            inputs.update([whitespace + anchor + whitespace, whitespace + 'ISRC ' + printed + whitespace])
    values = sorted(inputs)
    if historical is not None:
        assert len(historical) == 14705 and digest(canonical(historical)) == HISTORICAL_SHA256
        previous_union = sorted(set(historical + previous['inputs']))
        assert len(previous_union) == 37790 and digest(canonical(previous_union)) == previous['merged_sha256']
        merged = sorted(set(historical + values))
        count, sha256 = len(merged), digest(canonical(merged))
    else:
        count, sha256 = MERGED_COUNT, MERGED_SHA256
    return {'schema': 1, 'historical_count': 14705, 'historical_sha256': HISTORICAL_SHA256,
            'sources': {name: digest((ROOT / name).read_bytes()) for name in names},
            'inputs': values, 'inputs_sha256': digest(canonical(values)),
            'merged_count': count, 'merged_sha256': sha256}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--base-inputs', type=Path, default=HERE / 'base-inputs.json')
    args = parser.parse_args()
    historical = json.loads(args.base_inputs.read_text())
    document = build(historical)
    if historical is not None and MERGED_COUNT:
        assert document['merged_count'] == MERGED_COUNT and document['merged_sha256'] == MERGED_SHA256
    expected = (json.dumps(document, indent=2) + '\n').encode()
    if args.check:
        if not OUTPUT.is_file() or OUTPUT.read_bytes() != expected:
            raise SystemExit('The explicit ISRC comparison corpus is missing or stale.')
    else:
        OUTPUT.write_bytes(expected)
    print(len(document['inputs']), 'explicit ISRC/prior inputs; qualified union', document['merged_count'])


if __name__ == '__main__':
    main()
