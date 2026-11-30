#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Derive an ISNI structural replay from independently frozen ISO2024 vectors.

These are source-adjudicated expectations, not external-library verdicts or
registered identities. The protected standard is not included or downloaded.
"""
import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
WEIGHTS = [10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2]


def correct(value):
    if len(value) != 16 or not value[:15].isascii() or not value[:15].isdecimal() or value[-1] not in '0123456789X':
        raise ValueError('Malformed frozen ISNI vector')
    control = 10 if value[-1] == 'X' else int(value[-1])
    if (sum(int(digit) * weight for digit, weight in zip(value[:15], WEIGHTS)) + control) % 11 != 1:
        raise ValueError('Incorrect frozen ISNI full weighted aggregate')


def build():
    source = json.loads((ROOT / 'tests/Global/Isni/native.generated.json').read_text())
    expected = {'schema_version': 1, 'identity': 'International Standard Name Identifier',
                'standard': 'ISO 27729:2024', 'edition': 2, 'publication_date': '2024-11-11',
                'body_width': 15, 'canonical_width': 16, 'weights': WEIGHTS,
                'check_weight': 1, 'target_remainder': 1}
    if any(source.get(key) != value for key, value in expected.items()):
        raise ValueError('Incorrect ISNI source identity, edition, width or MOD11-2 equation')
    if [len(source[key]) for key in ['official_examples', 'controls', 'residuals', 'positional', 'boundaries']] != [1, 11, 11, 150, 16]:
        raise ValueError('Incomplete ISNI source population')
    official = source['official_examples'][0]
    if any(official.get(key) != value for key, value in {'value': '1422458635730476', 'printed': 'ISNI 1422 4586 3573 0476', 'status': 'structural_illustration', 'body_sum': 314, 'control': 6, 'complete_sum': 320, 'remainder': 1}.items()):
        raise ValueError('Malformed or stale ISO2024 Annex A illustration')
    if [row['control'] for row in source['controls']] != list('0123456789X') or [row['body_remainder'] for row in source['residuals']] != list(range(11)):
        raise ValueError('Incomplete ISNI residual/control population')
    for value in [official['value']] + [row['value'] for row in source['controls']] + source['positional'] + source['boundaries']:
        correct(value)
    rows = []

    def add(value, valid, note, reason=None):
        row = {'input': value, 'valid': valid, 'note': note}
        if reason is not None:
            row['reason'] = reason
        rows.append(row)

    for value in [official['value'], official['printed'], '1422 4586 3573 0476']:
        add(value, True, 'ISO27729:2024 section4 and AnnexA official arithmetic illustration, not assignment evidence.')
    for row in source['controls']:
        for control in '0123456789X':
            value = row['body'] + control
            add(value, control == row['control'], 'Independent full weighted aggregate, all eleven final controls; synthetic, no assignment claim.', None if control == row['control'] else 'invalid_checksum')
    for value in source['positional'] + source['boundaries']:
        add(value, True, 'Independent source-first position/width/zero boundary; no number-prefix or all-zero-body ban.')
    for position in range(15):
        for letter in 'Xx':
            add(official['value'][:position] + letter + official['value'][position+1:], False, 'Body positions require ASCII decimal digits, X is terminal only.', 'invalid_format')
    for value in ['000000000000001x', '0000 0000 0000 001x', 'ISNI 000000000000001x', 'ISNI 1422458635730476', ' \t\r\n\v\fISNI 1422 4586 3573 0476\f\v\n\r\t ']:
        add(value, True, 'Exact sourced print grouping plus explicit ASCII final-x/outer-whitespace library tolerance.')
    for value in ['', ' ', 'ISNI1422458635730476', 'isni 1422458635730476', 'ISNI  1422458635730476', 'ISNI\t1422458635730476', 'ISNI ISNI 1422458635730476', '1422-4586-3573-0476', '1422 4586-3573 0476', '1422  4586 3573 0476', '1422\t4586 3573 0476', '1422\n4586 3573 0476', '142 2458 6357 30476', '14224586 35730476', '1422 4586 3573 047', '1422458635730476 extra', '1422458635730476.', '1422/4586/3573/0476', '\0' + official['value'], '\u00a0' + official['value'], '\uff11422458635730476', '\u0661422458635730476', '000000000000001\uff38', '0000 0000 0000 001 X', '0000-0000-0000-001X', 'https://orcid.org/0000-0000-0000-001X', 'http://isni.org/isni/000000000000001X', 'https://isni.org/isni/000000000000001X', 'ORCID 000000000000001X']:
        add(value, False, 'Outside exact ISNI ASCII grammar, marker or grouping; no automatic URI/ORCID conversion.', 'invalid_format')
    for value in ['0', '1X', '142245863573047', '01422458635730476']:
        add(value, False, 'Recognized compact decimal/final-X token with incorrect sixteen-character width.', 'invalid_length')
    add(' ' * 112 + official['value'], True, 'Original128-byte bound precedes normalization.')
    add(' ' * 113 + official['value'], False, 'Original129-byte bound before normalization.', 'input_too_large')
    return (json.dumps(rows, ensure_ascii=False, indent=4) + '\n').encode()


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    encoded = build()
    path = ROOT / 'tests/Oracle/fixtures/global-isni.json'
    if args.check:
        if not path.is_file() or path.read_bytes() != encoded:
            raise SystemExit('ISNI source-adjudicated fixture drift')
    else:
        path.write_bytes(encoded)
    print('ISNI source-adjudicated replay: ' + str(len(json.loads(encoded))) + ' rows; no registry assignment asserted')
