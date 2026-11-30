#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Construct ISAN and V-ISAN spellings from independent numeric fixtures."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'isan-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
MERGED_COUNT = 103336
MERGED_SHA256 = '41dad5136bd2fe76db976a6db26258f8b4095c6eb00ddff556d00dfb574840b3'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def separated(value):
    groups = [value[p:p + 4] for p in range(0, 16, 4)] + [value[16]]
    if len(value) == 26:
        groups += [value[17:21], value[21:25], value[25]]
    return '-'.join(groups)


def build(historical=None):
    names = ['tests/Differential/CommonSet/orcid-inputs.generated.json',
             'tests/Global/Isan/native.generated.json',
             'tests/Global/Isan/faker.generated.json',
             'tests/Differential/CommonSet/build-isan-inputs.py']
    previous, native, faker = [json.loads((ROOT / n).read_text()) for n in names[:-1]]
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == 74207 and len(previous['inputs']) == 59571
    assert digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    assert native['schema_version'] == faker['schema_version'] == 1
    assert native['identities'] == ['global.isan', 'global.visan']
    assert len(native['official_examples']) == 5
    assert len(native['controls']['isan']) == len(native['controls']['visan']) == 36
    assert len(native['positional']['isan']) == 256 and len(native['positional']['visan']) == 384
    assert len(native['version_boundaries']) == 7
    assert len(faker['rows']) == 2008 and [r['seed']for r in faker['rows'][:2000]] == list(range(2000))
    inputs = set(previous['inputs'])
    def spellings(value):
        grouped = separated(value)
        return [value, value.lower(), grouped, grouped.lower(), 'ISAN ' + grouped, 'isan ' + grouped.lower()]
    for row in native['official_examples']:
        inputs.update(spellings(row['value']))
    for group in ['isan', 'visan']:
        for row in native['controls'][group] + native['body_endpoints'][group]:
            inputs.update(spellings(row['value'] if isinstance(row, dict) else row))
        for value in native['positional'][group]:
            inputs.add(value)
    for row in native['version_boundaries']:
        inputs.update(spellings(row['value']))
    for row in native['source_discrepancies']:
        inputs.update([row['printed'], row['computed']])
    for row in faker['rows']:
        assert len(row['draws_u32']) == 24
        for group in ['isan', 'visan']:
            value = row[group]
            assert len(value) == (17 if group == 'isan' else 26)
            inputs.update(spellings(value))
    anchors = ['000000003A8D0000Z', '000000003A8D0000Z000000006',
               native['version_boundaries'][-1]['value']]
    for value in anchors:
        grouped = separated(value)
        for text in spellings(value):
            for whitespace in [' ', '\t', '\n', '\r', '\v', '\f']:
                inputs.add(whitespace + text + whitespace)
            inputs.add(' ' * (128 - len(text)) + text)
            inputs.add(' ' * (129 - len(text)) + text)
        for position in range(len(value)):
            for character in '0123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefx -./\t\x00é１':
                inputs.add(value[:position] + character + value[position + 1:])
        for position in range(1, len(value)):
            for sep in [' ', '-', '--', '  ', '.', '/', '\t']:
                inputs.add(value[:position] + sep + value[position:])
        for width in range(1, 38):
            inputs.add((value + '0' * 38)[:width])
        for prefix in ['ISAN ', 'ISAN:', 'ISAN-', 'ISAN', 'V-ISAN ', 'urn:isan:', 'https://isan.org/']:
            inputs.update([prefix + value, prefix + grouped])
        inputs.update(['\u00a0' + value, value + '\u2003', grouped.replace('-', ' '), grouped.replace('-', '/')])
    values = sorted(inputs)
    if historical is not None:
        assert len(historical) == 14705 and digest(canonical(historical)) == HISTORICAL_SHA256
        prior = sorted(set(historical + previous['inputs']))
        assert len(prior) == 74207 and digest(canonical(prior)) == previous['merged_sha256']
        merged = sorted(set(historical + values))
        count, sha256 = len(merged), digest(canonical(merged))
    else:
        assert MERGED_COUNT > 74207 and MERGED_SHA256
        count, sha256 = MERGED_COUNT, MERGED_SHA256
    return {'schema': 1, 'historical_count': 14705, 'historical_sha256': HISTORICAL_SHA256,
            'sources': {name: digest((ROOT / name).read_bytes()) for name in names},
            'inputs': values, 'inputs_sha256': digest(canonical(values)), 'merged_count': count, 'merged_sha256': sha256}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--base-inputs', type=Path, default=HERE / 'base-inputs.json')
    args = parser.parse_args()
    historical = json.loads(args.base_inputs.read_text())
    document = build(historical)
    if MERGED_COUNT:
        assert document['merged_count'] == MERGED_COUNT and document['merged_sha256'] == MERGED_SHA256
    expected = (json.dumps(document, indent=2) + '\n').encode()
    if args.check:
        if not OUTPUT.is_file() or OUTPUT.read_bytes() != expected:
            raise SystemExit('The explicit ISAN/V-ISAN comparison corpus is missing or stale.')
    else:
        OUTPUT.write_bytes(expected)
    print(len(document['inputs']), 'explicit ISAN/V-ISAN/prior inputs; qualified union', document['merged_count'], document['merged_sha256'])


if __name__ == '__main__':
    main()
