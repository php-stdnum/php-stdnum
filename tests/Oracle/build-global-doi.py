#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""DOI source-adjudicated replay; no competitor or registry verdicts."""
import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]


def build():
    source = json.loads((ROOT / 'tests/Global/Doi/native.generated.json').read_text())
    assert source['schema_version'] == 1 and source['official_count'] == 6
    assert len(source['rows']) == 53
    assert [row['input'] for row in source['rows'][:6]] == [
        '10.5594/SMPTE.ST2067-21.2020', '10.26321/Á.GUTIÉRREZ.ZARZA.02.2018.03',
        '10.26321/á.gutiérrez.zarza.02.2018.03', '10.1000/123456',
        '10.1038/issn.1476-4687', '10.1000/456#789']
    rows = []

    def add(value, valid, note, reason=None):
        row = {'input': value, 'valid': valid, 'note': note}
        if reason is not None:
            row['reason'] = reason
        rows.append(row)

    for row in source['rows']:
        add(row['input'], True, row['basis'])
        add(row['uri'], True, 'Handbook p41 component encoding applied independently to the source/synthetic string; no request.')
    for point in range(0x20, 0x7F):
        add('10.1/' + chr(point), True, 'Every Basic Latin Graphic character; solidus/hash/query/percent remain bare suffix content.')
    for point in list(range(32)) + list(range(127, 160)):
        add('10.1/a' + chr(point) + 'b', False, 'Unicode Control type is excluded from Graphic; never trimmed.', 'invalid_format')
    for point in [0xAD, 0x200B, 0x200D, 0x2028, 0x2029, 0xFEFF, 0xE000, 0xFDD0, 0x10FFFF]:
        add('10.1/' + chr(point), False, 'Unicode Format/private-use/noncharacter is not Graphic.', 'invalid_format')
    for value in ['', '/', 'x', '10/x', '10./x', '.1/x', '10..1/x', '10.1./x', '10.a/x', '10.1a/x',
                  '10,1/x', '10.1', '10.1/', '10.١/x', '١٠.1/x', '１０.1/x', '10．1/x', '10.1／x',
                  ' 10.1/a', '\t10.1/a', '10.1/a\n']:
        note = 'Empty suffix is an explicit component-presence interpretation, not a verified numeric minimum.' if value == '10.1/' else 'ASCII numeric nonempty prefix components, literal slash and Graphic input requirements.'
        add(value, False, note, 'invalid_format')
    for envelope in ['http://doi.org/', 'HTTPS://doi.org/', 'https://DOI.ORG/', 'https://dx.doi.org/',
                     'https://doi.org:443/', 'https://u@doi.org/', 'https://doi.org@evil.example/',
                     'https://doi.org.evil.example/', 'https://doi.org./', 'https://www.doi.org/',
                     'https://evil.example/', 'doi:', 'DOI:', 'urn:doi:', 'doi.org/', '//doi.org/']:
        add(envelope + '10.1/a', False, 'Outside selected exact proxy representation; not a generic source invalidity verdict.', 'invalid_format')
    for suffix in ['a/b', 'a#fragment', 'a?query', 'a b', 'é', 'a,b', 'a%', 'a%2', 'a%GG',
                   '%00', '%09', '%0A', '%7F', '%C0%AF', '%E0%80%AF', '%ED%A0%80', '%F4%90%80%80',
                   '%EF%BB%BF', '%E2%80%A8', '%E2%80%A9', '%E2%80%8D', 'a\\b']:
        add('https://doi.org/10.1/' + suffix, False, 'Strict proxy alphabet, complete escapes, UTF8 and Graphic requirements; content never truncated.', 'invalid_format')
    for value in ['https://doi.org/10%2E1/a', 'https://doi.org/10.1%2Fa', 'https://doi.org//10.1/a',
                  'https://doi.org/./10.1/a', 'https://doi.org/10.1/', 'https://doi.org/10.1', 'https://doi.org/abc']:
        add(value, False, 'Selected proxy requires literal numeric prefix and separator, followed by a suffix.', 'invalid_format')
    for value in ['10.1/' + 'a' * 123, '9' * 124 + '.1/x']:
        assert len(value.encode()) == 128
        add(value, True, 'Exactly128 original bytes, no normative maximum inferred.')
    for value in ['10.1/' + 'a' * 124, '9' * 125 + '.1/x', ' ' * 129, 'https://doi.org/10.1/' + 'a' * 108]:
        assert len(value.encode()) == 129
        add(value, False, 'Original129byte safety refusal before any decoding; not a standard invalidity claim.', 'input_too_large')
    return (json.dumps(rows, ensure_ascii=False, indent=4) + '\n').encode()


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    expected = build()
    target = ROOT / 'tests/Oracle/fixtures/global-doi.json'
    if args.check:
        if not target.is_file() or target.read_bytes() != expected:
            raise SystemExit('DOI source-adjudicated fixture drift')
    else:
        target.write_bytes(expected)
    print('DOI source-adjudicated replay: ' + str(len(json.loads(expected))) + ' rows; no assignment/resolution verdict')
