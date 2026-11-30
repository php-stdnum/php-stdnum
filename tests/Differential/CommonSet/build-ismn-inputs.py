#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Collect modern and historical ISMN spellings from the public format fixtures."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'ismn-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
MERGED_COUNT = 37790
MERGED_SHA256 = 'cf06c94bdc15c81e3c4321d54097539f879ef4d8d130dec7a1f9936209c74aec'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def build(historical=None):
    names = ['tests/Differential/CommonSet/issn-inputs.generated.json',
             'tests/Global/Ismn/native.generated.json',
             'tests/Global/Ismn/faker.generated.json',
             'tests/Differential/CommonSet/build-ismn-inputs.py']
    previous, native, faker = [json.loads((ROOT / name).read_text()) for name in names[:-1]]
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == 30797 and len(previous['inputs']) == 16148
    assert digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    assert native['schema_version'] == faker['schema_version'] == 1 and faker['local_draws'] == 7
    assert len(native['official_examples']) == 5 and len(native['controls']) == 10
    assert len(native['boundaries']) == 20 and len(faker['rows']) == 2008
    assert [row['seed'] for row in faker['rows'][:2000]] == list(range(2000))
    assert all(len(row['draws_u32']) == 7 for row in faker['rows'])
    inputs = set(previous['inputs'])
    for row in native['official_examples']:
        inputs.update([row['value'], row['printed']])
    for row in native['controls']:
        inputs.add(row['value'])
    for row in native['boundaries']:
        inputs.update([row['value'], row['separated'], row['legacy']])
    for key in ['positional', 'zero_boundaries', 'misgrouped']:
        inputs.update(native[key])
    for row in faker['rows']:
        value = row['ismn']
        assert len(value) == 13 and value.startswith('9790') and value.isascii() and value.isdecimal()
        inputs.update([value, 'M' + value[4:]])
    for anchor in ['9790230671187', '9790345246805', '9790000000001', '9790999999993']:
        legacy = 'M' + anchor[4:]
        for value in [anchor, legacy]:
            inputs.update([value, value.lower(), 'ISMN ' + value, 'ISMN' + value,
                           'ISMN  ' + value, 'ismn ' + value, 'ISMN\t' + value,
                           '\u00a0' + value, value + '\u2003',
                           ' ' * (128 - len(value)) + value, ' ' * (129 - len(value)) + value])
            for position in range(len(value)):
                for character in '0123456789mMXAZ-.\t\x00é１':
                    inputs.add(value[:position] + character + value[position + 1:])
            for position in range(1, len(value)):
                for separator in [' ', '-', '  ', '--', ' -', '- ', '.', '\t', '/']:
                    inputs.add(value[:position] + separator + value[position:])
            for length in range(1, 19):
                inputs.add((value + '0' * 20)[:length])
            for whitespace in [' ', '\t', '\r', '\n', '\v', '\f']:
                inputs.update([whitespace + value + whitespace,
                               whitespace + 'ISMN ' + value + whitespace])
    values = sorted(inputs)
    if historical is not None:
        assert len(historical) == 14705 and digest(canonical(historical)) == HISTORICAL_SHA256
        previous_union = sorted(set(historical + previous['inputs']))
        assert len(previous_union) == 30797 and digest(canonical(previous_union)) == previous['merged_sha256']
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
            raise SystemExit('The explicit ISMN comparison corpus is missing or stale.')
    else:
        OUTPUT.write_bytes(expected)
    print(len(document['inputs']), 'explicit ISMN/prior inputs; qualified union', document['merged_count'])


if __name__ == '__main__':
    main()
