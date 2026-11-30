#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Add DOI examples and graphic characters from the independent Unicode 17 fixture. Native byte tests cover malformed UTF-8."""
import argparse
import hashlib
import json
from pathlib import Path
from urllib.parse import quote

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'doi-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
PREVIOUS_COUNT = 103336
PREVIOUS_SHA256 = '41dad5136bd2fe76db976a6db26258f8b4095c6eb00ddff556d00dfb574840b3'
MERGED_COUNT = 124897
MERGED_SHA256 = '76b9a3adda792ac000255b59a7f5491f3c268cbaa7b1e248ae0a8643bbea867b'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def build(historical=None):
    names = ['tests/Differential/CommonSet/isan-inputs.generated.json',
             'tests/Global/Doi/native.generated.json', 'tests/Global/Doi/faker.generated.json',
             'tests/Global/Doi/unicode.generated.json',
             'tests/Differential/CommonSet/build-doi-inputs.py']
    previous, native, faker, unicode = [json.loads((ROOT / name).read_text()) for name in names[:-1]]
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == PREVIOUS_COUNT and previous['merged_sha256'] == PREVIOUS_SHA256
    assert len(previous['inputs']) == 88701 and digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    assert native['official_count'] == 6 and len(native['rows']) == 53
    assert faker['algorithm'] == 'mulberry32' and faker['local_draws'] == 16 and len(faker['rows']) == 2008
    assert unicode['unicode_version'] == '17.0.0' and len(unicode['samples']) == 6154
    values = set(previous['inputs'])
    for row in native['rows']:
        values.update([row['input'], row['canonical'], row['uri']])
    for row in faker['rows']:
        value = row['doi']
        values.update([value, 'https://doi.org/' + value, value.upper(), 'DOI:' + value])
    for cp, valid in unicode['samples']:
        if not 0xD800 <= cp <= 0xDFFF:
            char = chr(cp)
            values.update(['10.1/a' + char + 'z', 'https://doi.org/10.1/a' + quote(char, safe='') + 'z'])
    for prefix in ['10', '10.', '10.0', '10.01', '10.1', '10.123456789012345678901234567890',
                   '10.1.2', '10.000.00.1', '11.1', '100.1', '10..1', '10.1.', '10.1.2.3.4']:
        for suffix in ['', 'a', '/', 'a/b', 'a//b', '.', '..', './a', 'a/../b', '%', '%2F', '+', '?x#y', 'a b', 'é', 'É', '\u0301', '\x00', '\t', '\u200d']:
            values.add(prefix + '/' + suffix)
    for value in ['10.1000/182', '10.1/A+B/%2f?x#y', '10.123.004/a//b', '10.1/éÉiİıß', '10.1/a b']:
        uri = 'https://doi.org/' + value
        values.update([value, uri])
        for representation in [value, uri, 'http://doi.org/' + value, 'https://dx.doi.org/' + value, 'doi:' + value, 'DOI: ' + value]:
            for whitespace in [' ', '\t', '\n', '\r', '\v', '\f', '\u00a0']:
                values.update([whitespace + representation, representation + whitespace, whitespace + representation + whitespace])
            for width in [127, 128, 129, 256]:
                values.add(representation + 'a' * max(0, width - len(representation.encode())))
        for authority in ['evil.example', 'doi.org.evil.example', 'doi.org:443', 'u@doi.org', 'doi.org@evil.example', 'doi.org.', 'doi.org:80']:
            values.add('https://' + authority + '/' + value)
        for escape in ['%', '%0', '%GG', '%00', '%09', '%0a', '%2F', '%2f', '%252F', '%25252F', '%C0%AF', '%ED%A0%80', '%F4%90%80%80', '%C3', '%80', '%20', '%23', '%3F']:
            values.add('https://doi.org/' + value + escape)
    inputs = sorted(values)
    if historical is not None:
        assert len(historical) == 14705 and digest(canonical(historical)) == HISTORICAL_SHA256
        prior = sorted(set(historical + previous['inputs']))
        assert len(prior) == PREVIOUS_COUNT and digest(canonical(prior)) == PREVIOUS_SHA256
        merged = sorted(set(historical + inputs))
        count, sha256 = len(merged), digest(canonical(merged))
    else:
        assert MERGED_COUNT and MERGED_SHA256
        count, sha256 = MERGED_COUNT, MERGED_SHA256
    return {'schema': 1, 'historical_count': 14705, 'historical_sha256': HISTORICAL_SHA256,
            'sources': {name: digest((ROOT / name).read_bytes()) for name in names},
            'inputs': inputs, 'inputs_sha256': digest(canonical(inputs)),
            'merged_count': count, 'merged_sha256': sha256}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--base-inputs', type=Path, default=HERE / 'base-inputs.json')
    args = parser.parse_args()
    document = build(json.loads(args.base_inputs.read_text()))
    if MERGED_COUNT:
        assert document['merged_count'] == MERGED_COUNT and document['merged_sha256'] == MERGED_SHA256
    expected = (json.dumps(document, indent=2) + '\n').encode()
    if args.check:
        assert OUTPUT.read_bytes() == expected, 'The DOI comparison input artifact drifted.'
    else:
        OUTPUT.write_bytes(expected)
    print(len(document['inputs']), 'explicit DOI/prior inputs; qualified union', document['merged_count'], document['merged_sha256'])


if __name__ == '__main__':
    main()
