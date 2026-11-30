#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Select ISWC work/control specimens and independent seed values. Assignment requires register evidence."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'iswc-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
MERGED_COUNT = 57762
MERGED_SHA256 = '741ffbdbff72dbbfb7838456a5c07933c68aab762751f592c144a22b563c2742'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def build(historical=None):
    names = ['tests/Differential/CommonSet/isrc-inputs.generated.json',
             'tests/Global/Iswc/native.generated.json',
             'tests/Global/Iswc/faker.generated.json',
             'tests/Differential/CommonSet/build-iswc-inputs.py']
    previous, native, faker = [json.loads((ROOT / name).read_text()) for name in names[:-1]]
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == 49348 and len(previous['inputs']) == 34704
    assert digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    assert native['schema_version'] == faker['schema_version'] == 1
    assert native['identity'] == 'International Standard Musical Work Code'
    assert native['ordinary_prefix'] == faker['prefix'] == 'T'
    assert native['work_width'] == faker['work_width'] == 9 and native['canonical_width'] == 11
    assert native['work_range'] == ['000000001', '999999999']
    assert faker['work_range'] == [1, 999999999]
    assert native['weights'] == list(range(1, 10)) and native['prefix_contribution'] == 1
    assert faker['local_draws'] == 1 and len(faker['rows']) == 2010
    assert [r['seed'] for r in faker['rows'][:2000]] == list(range(2000))
    assert all(len(row['draws_u32']) == 1 for row in faker['rows'])
    inputs = set(previous['inputs'])
    for row in native['official_examples']:
        inputs.update([row['value'], row['printed']])
    for row in native['controls']:
        inputs.add(row['value'])
    inputs.update(native['positional'])
    inputs.update(native['boundaries'])
    inputs.add(native['all_zero_arithmetic'])
    inputs.update(native['usage_discrepancy'][key] for key in ['value', 'printed', 'corrected_constructed'])
    for row in faker['rows']:
        value = row['iswc']
        assert len(value) == 11 and value[0] == 'T' and value[1:].isascii() and value[1:].isdecimal()
        assert 1 <= int(value[1:10]) <= 999999999
        inputs.update([value, value.lower(), 'ISWC ' + value[0] + '-' + value[1:4] + '.' + value[4:7] + '.' + value[7:10] + '-' + value[10]])
    anchors = ['T0345246801', 'T0000000010', 'T9999999994', 'T0000000009', 'T3452468001', 'T3452468003']
    for anchor in anchors:
        printed = anchor[0] + '-' + anchor[1:4] + '.' + anchor[4:7] + '.' + anchor[7:10] + '-' + anchor[10]
        inputs.update([anchor, anchor.lower(), printed, printed.lower(), 'ISWC ' + anchor, 'ISWC ' + printed,
                       'ISWC' + anchor, 'ISWC  ' + anchor, 'iswc ' + anchor, 'ISWC\t' + anchor,
                       '\u00a0' + anchor, anchor + '\u2003',
                       ' ' * (128 - len(anchor)) + anchor, ' ' * (129 - len(anchor)) + anchor])
        for position in range(len(anchor)):
            for character in '0123456789AZaz-.\t\x00é１Τ':
                inputs.add(anchor[:position] + character + anchor[position + 1:])
        for position in range(1, len(anchor)):
            for separator in [' ', '-', '  ', '--', ' -', '- ', '.', '\t', '/']:
                inputs.add(anchor[:position] + separator + anchor[position:])
        for length in range(1, 19):
            inputs.add((anchor + '0' * 20)[:length])
        for whitespace in [' ', '\t', '\r', '\n', '\v', '\f']:
            inputs.update([whitespace + anchor + whitespace, whitespace + 'ISWC ' + printed + whitespace])
        for prefix in '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz':
            inputs.add(prefix + anchor[1:])
    values = sorted(inputs)
    if historical is not None:
        assert len(historical) == 14705 and digest(canonical(historical)) == HISTORICAL_SHA256
        previous_union = sorted(set(historical + previous['inputs']))
        assert len(previous_union) == 49348 and digest(canonical(previous_union)) == previous['merged_sha256']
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
            raise SystemExit('The explicit ISWC comparison corpus is missing or stale.')
    else:
        OUTPUT.write_bytes(expected)
    print(len(document['inputs']), 'explicit ISWC/prior inputs; qualified union', document['merged_count'], document['merged_sha256'])


if __name__ == '__main__':
    main()
