#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build GS1 structure comparisons from published examples and independent lexical mutations."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'gtin-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
MERGED_COUNT = 20907
MERGED_SHA256 = '8eb6f6f5af75e3209f993214c990b64d9863521bcd48bc205eec3303e7e38786'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(character)[1:-1] if ord(character) >= 128 else character
                   for character in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def build(historical=None):
    names = ['tests/Differential/CommonSet/fr-sirene-inputs.generated.json',
             'tests/Global/Gtin/native.generated.json',
             'tests/Global/Gtin/faker.generated.json',
             'tests/Global/Gtin/observed-products.json',
             'tests/Differential/CommonSet/build-gtin-inputs.py']
    previous, native, faker, observed = [json.loads((ROOT / name).read_text()) for name in names[:-1]]
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == 19679 and len(previous['inputs']) == 4992
    assert digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    assert native['schema_version'] == faker['schema_version'] == 1
    assert native['widths'] == [8, 12, 13, 14] and len(native['official_examples']) == 8
    assert [row['width'] for row in faker['cases']] == native['widths']
    inputs = set(previous['inputs'])
    inputs.update(row['value'] for row in native['official_examples'])
    inputs.update(native['indicator_values'])
    inputs.update([native['upce']['text'], native['upce']['gtin12']])
    for row in native['padding_pairs']:
        assert row['padded'] == row['value'].rjust(14, '0')
        inputs.update([row['value'], row['padded']])
    for row in native['cases']:
        width = row['width']
        assert len(row['controls']) == 10 and {r['digit'] for r in row['controls']} == set(range(10))
        inputs.update([row['all_zero'], row['leading_zero']])
        for group in ['controls', 'positional', 'prefix_values']:
            inputs.update(value['value'] for value in row[group])
        anchor = row['leading_zero']
        assert len(anchor) == width and anchor.startswith('0')
        for position in range(width):
            for character in '0123456789 AZ-.\t\x00é１':
                inputs.add(anchor[:position] + character + anchor[position + 1:])
        for length in range(1, 17):
            inputs.add((anchor + '0' * 16)[:length])
        for whitespace in [' ', '\t', '\r', '\n', '\v', '\f']:
            inputs.add(whitespace + anchor + whitespace)
            inputs.add(anchor[:3] + whitespace + anchor[3:])
        inputs.update(['', 'GTIN' + anchor, '(01)' + anchor, '\u00a0' + anchor,
                       anchor + '\u2003', ' ' * (128 - width) + anchor,
                       ' ' * (129 - width) + anchor, '-'.join(anchor)])
    for row in faker['cases']:
        assert len(row['rows']) == 2008 and row['local_draws'] == row['width'] - 1
        inputs.update(value for seed, value in row['rows'][:10] + row['rows'][-8:])
    # Retain the bounded observed product fixture as data, without promotion to
    # a universal allocation/ownership/existence inference from these digits.
    def source_numbers(value):
        if isinstance(value, dict):
            for child in value.values():
                yield from source_numbers(child)
        elif isinstance(value, list):
            for child in value:
                yield from source_numbers(child)
        elif isinstance(value, str) and value.isascii() and value.isdigit() and len(value) in [8, 12, 13, 14]:
            yield value
    inputs.update(source_numbers(observed))
    values = sorted(inputs)
    if historical is not None:
        assert len(historical) == 14705 and digest(canonical(historical)) == HISTORICAL_SHA256
        merged = sorted(set(historical + values))
        merged_count, merged_hash = len(merged), digest(canonical(merged))
    else:
        merged_count, merged_hash = MERGED_COUNT, MERGED_SHA256
    return {'schema': 1, 'historical_count': 14705, 'historical_sha256': HISTORICAL_SHA256,
            'sources': {name: digest((ROOT / name).read_bytes()) for name in names},
            'inputs': values, 'inputs_sha256': digest(canonical(values)),
            'merged_count': merged_count, 'merged_sha256': merged_hash}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--base-inputs', type=Path, default=HERE / 'base-inputs.json')
    args = parser.parse_args()
    historical = json.loads(args.base_inputs.read_text())
    document = build(historical)
    if historical is not None:
        assert document['merged_count'] == MERGED_COUNT and document['merged_sha256'] == MERGED_SHA256
    expected = (json.dumps(document, indent=2) + '\n').encode()
    if args.check:
        if not OUTPUT.is_file() or OUTPUT.read_bytes() != expected:
            raise SystemExit('The explicit GS1 comparison corpus is missing or stale.')
    else:
        OUTPUT.write_bytes(expected)
    print(len(document['inputs']), 'explicit GS1/prior inputs; qualified union', document['merged_count'])


if __name__ == '__main__':
    main()
