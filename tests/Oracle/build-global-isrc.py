#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Adjudicate IFPI structural fixtures frozen before production; no external oracle runs."""
import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]


def build():
    source = json.loads((ROOT / 'tests/Global/Isrc/native.generated.json').read_text())
    if (source['schema_version'] != 1 or source['agency_list_version'] != '2026-10'
            or len(source['agency_codes']) != 228 or len(source['constructed']) != 12
            or len(source['illustrations']) != 2):
        raise ValueError('Incomplete frozen IFPI source fixture')
    rows = []

    def add(value, valid, note, reason=None):
        row = {'input': value, 'valid': valid, 'note': note}
        if reason is not None:
            row['reason'] = reason
        rows.append(row)

    for value in source['constructed']:
        add(value, True, 'Independent pre-code structural construction, no actual allocation or recording claim.')
    for agency in ['US', 'QM', 'QZ', 'QT', 'QN', 'VV', 'XK', 'YU', 'CS', 'IM', 'PR', 'QX', 'CP', 'DG', 'ZZ', 'UK']:
        if agency not in source['agency_codes']:
            raise ValueError('Required source-qualified agency missing')
        add(agency + 'A0Z2500000', True, 'IFPI October2026 agency membership only; constructed remainder.')
    for year in ['25', '26', '27', '99']:
        add('TCABC' + year + '00000', year == '25', 'Exact October2026 TC reference-year policy, without century inference.', None if year == '25' else 'invalid_component')
    for row in source['illustrations']:
        for value in [row['value'], row['printed']]:
            add(value, False, 'Official syntactic illustration, never an issued positive; AA lacks agency membership.', 'invalid_component')
    for prefix in source['nonallocatable_prefixes']:
        for year in ['00', '99']:
            add(prefix + year + '00000', False, 'IFPI Bulletin2015/01 explicitly nonallocatable illustrative prefix.', 'invalid_component')
    for designation in ['00000', '00001', '00013', '23800', '23899', '99999']:
        add('USAAA20' + designation, True, 'Five-digit boundary only; no registrant subrange or checksum rule.')
    for value in ['usaaa2000000', 'US-AAA-20-00000', 'ISRC US-AAA-20-00000', 'ISRC usaaa2000000']:
        add(value, True, 'Qualified case normalization and exact printed envelope.')
    for value in ['', 'US AAA 20 00000', 'US-AAA-20-0000', 'US--AAA-20-00000', 'USAAA2A00000', '1SAAA2000000', 'USAAA200000A', 'isrc USAAA2000000', 'US.AAA.20.00000', '\u00a0USAAA2000000', 'USAAA2\uff1000000', 'ISRC  USAAA2000000']:
        add(value, False, 'Outside the qualified ASCII grammar or exact printed envelope.', 'invalid_format')
    for value in ['0', 'USAAA200000', 'USAAA20000000']:
        add(value, False, 'Wrong compact character width.', 'invalid_length')
    return (json.dumps(rows, indent=4, ensure_ascii=False) + '\n').encode()


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    data = build()
    target = ROOT / 'tests/Oracle/fixtures/global-isrc.json'
    if args.check:
        if not target.is_file() or target.read_bytes() != data:
            raise SystemExit('ISRC source-adjudicated fixture drift')
    else:
        target.write_bytes(data)
    print(f'ISRC source-adjudicated fixture:{len(json.loads(data))}rows; no external oracle execution')
