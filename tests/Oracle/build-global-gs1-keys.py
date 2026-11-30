#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-adjudicated GLN/SSCC fixtures, never reading production PHP."""
import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]


def build():
    fixture = json.loads((ROOT/'tests/Global/Gs1Keys/native.generated.json').read_text())
    if fixture['schema_version'] != 1 or len(fixture['official_gln']) != 3 or len(fixture['official_sscc']) != 5:
        raise ValueError('Independent GS1 key fixture population changed')
    outputs = {}
    for name, width, ai in [('gln', 13, '414'), ('sscc', 18, '00')]:
        case = [c for c in fixture['cases'] if c['width'] == width]
        if len(case) != 1:
            raise ValueError('Missing or duplicated native width')
        case = case[0]
        rows = []

        def add(value, valid, note, reason=None):
            row = dict(input=value, valid=valid, note=note)
            if reason is not None:
                row['reason'] = reason
            rows.append(row)

        for official in fixture['official_'+name]:
            add(official['value'], True, official['source_url']+' '+official['source_section']+'; illustration, not registry evidence.')
        for row in case['controls']+case['positional']:
            add(row['value'], True, 'Independent source-first whole-code sum/control search; GS1v26.0 section7.9.1; synthetic, no assignment claim.')
            add(row['value'][:-1]+str((int(row['value'][-1])+1) % 10), False, 'One changed decimal control.', 'invalid_checksum')
        for value in case['prefix_samples']+[case['leading_zero'], case['all_zero'], case['all_nine_body']]+case['extension_values']:
            add(value, True, 'Independent structural sample; no licensed prefix or registry-existence claim.')
        raw = '0'*width
        for size in [1, width-1, width+1, 13 if width == 18 else 18]:
            add('0'*size, False, 'Wrong native width; no implicit GS1 representation conversion.', 'invalid_length')
        for value in ['', '0 '+raw[1:], '0-'+raw[1:], raw[:-1]+'A', raw[:-1]+'０', raw[:-1]+'٠', '\u00a0'+raw,
                      '('+ai+')'+raw, ']C1'+ai+raw, 'https://id.gs1.org/'+ai+'/'+raw, 'urn:epc:id:'+name+':0.0']:
            add(value, False, 'Outside bare ASCII decimal syntax; wrappers are separate representations.', 'invalid_format')
        add(ai+raw, False, 'Unparenthesized AI is still outside the native width.', 'invalid_length')
        add(' '*129+raw, False, 'Original input exceeds existing128byte safety contract.', 'input_too_large')
        outputs[name] = (json.dumps(rows, ensure_ascii=False, indent=4)+'\n').encode()
    return outputs


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, data in build().items():
        path = Path(__file__).parent/f'fixtures/global-{name}.json'
        if args.check:
            if not path.is_file() or path.read_bytes() != data:
                raise SystemExit('GS1 key source-adjudicated fixture missing or stale: '+name)
        else:
            path.write_bytes(data)
        print(name, len(json.loads(data)), 'source-adjudicated rows; no external oracle/registry executed')


if __name__ == '__main__':
    main()
