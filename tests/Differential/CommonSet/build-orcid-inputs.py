#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Collect ORCID official format illustrations, arithmetic specimens and deterministic synthetic examples."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'orcid-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
MERGED_COUNT = 74207
MERGED_SHA256 = '4d24fd837f444b427367a473af1a17613dc7832f7c8c56e9be618ee52d4a6569'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def grouped(value):
    return '-'.join(value[position:position + 4] for position in range(0, 16, 4))


def build(historical=None):
    names = ['tests/Differential/CommonSet/isni-inputs.generated.json',
             'tests/Global/Orcid/native.generated.json',
             'tests/Global/Orcid/faker.generated.json',
             'tests/Differential/CommonSet/build-orcid-inputs.py']
    previous, native, faker = [json.loads((ROOT / name).read_text()) for name in names[:-1]]
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == 66206 and len(previous['inputs']) == 51569
    assert digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    assert native['schema_version'] == faker['schema_version'] == 1
    assert native['identity'] == 'Open Researcher and Contributor ID' and native['registry_id'] == 'global.orcid'
    assert native['body_width'] == 15 and native['canonical_width'] == 16
    assert native['weights'] == [10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2]
    assert len(native['controls']) == 11 and len(native['positional']) == 150
    assert faker['prefix'] == '00000002' and faker['local_draws'] == 7
    assert [r['seed'] for r in faker['rows'][:2000]] == list(range(2000))
    assert len(faker['rows']) == 2008 and all(len(row['draws_u32']) == 7 for row in faker['rows'])
    inputs = set(previous['inputs'])
    for row in native['official_examples']:
        inputs.update([row['value'], row['grouped'], row['uri']])
    inputs.update(row['value'] for row in native['controls'])
    inputs.update(native['positional'])
    inputs.update(native['boundaries'])
    for row in faker['rows']:
        value = row['orcid']
        assert len(value) == 16 and value[:15].isascii() and value[:15].isdecimal() and value[15] in '0123456789X'
        display = grouped(value)
        inputs.update([value, value.lower(), display, display.lower(), 'https://orcid.org/' + display])
    anchors = ['0000000218250097', '0000000151093700', '000000021694233X',
               '0000000000000001', '000000000000001X', '9999999999999995']
    for anchor in anchors:
        display = grouped(anchor)
        uri = 'https://orcid.org/' + display
        inputs.update([anchor, anchor.lower(), display, display.lower(), uri,
                       'https://sandbox.orcid.org/' + display, 'https://other.example/' + display,
                       'http://orcid.org/' + display, 'https://orcid.org/' + anchor,
                       'https://isni.org/isni/' + anchor, 'ISNI ' + display.replace('-', ' '),
                       'https://orcid.org.evil.example/' + display, 'https://orcid.org:443/' + display,
                       'https://user@orcid.org/' + display, uri + '/', uri + '?q=1', uri + '#fragment',
                       uri.replace('0000', '%30%30%30%30', 1), 'https://ORCID.ORG/' + display,
                       '\u00a0' + anchor, anchor + '\u2003',
                       ' ' * (128 - len(anchor)) + anchor, ' ' * (129 - len(anchor)) + anchor,
                       ' ' * (128 - len(uri)) + uri, ' ' * (129 - len(uri)) + uri])
        for position in range(len(anchor)):
            for character in '0123456789XxAZaz-.\t\x00é１':
                inputs.add(anchor[:position] + character + anchor[position + 1:])
        for position in range(1, len(anchor)):
            for separator in [' ', '-', '  ', '--', ' -', '- ', '.', '\t', '/']:
                inputs.add(anchor[:position] + separator + anchor[position:])
        for length in range(1, 24):
            inputs.add((anchor + '0' * 24)[:length])
        for whitespace in [' ', '\t', '\r', '\n', '\v', '\f']:
            inputs.update([whitespace + anchor + whitespace, whitespace + display + whitespace,
                           whitespace + uri + whitespace])
    values = sorted(inputs)
    if historical is not None:
        assert len(historical) == 14705 and digest(canonical(historical)) == HISTORICAL_SHA256
        previous_union = sorted(set(historical + previous['inputs']))
        assert len(previous_union) == 66206 and digest(canonical(previous_union)) == previous['merged_sha256']
        merged = sorted(set(historical + values))
        count, sha256 = len(merged), digest(canonical(merged))
    else:
        assert MERGED_COUNT > 66206 and MERGED_SHA256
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
            raise SystemExit('The explicit ORCID comparison corpus is missing or stale.')
    else:
        OUTPUT.write_bytes(expected)
    print(len(document['inputs']), 'explicit ORCID/prior inputs; qualified union', document['merged_count'], document['merged_sha256'])


if __name__ == '__main__':
    main()
