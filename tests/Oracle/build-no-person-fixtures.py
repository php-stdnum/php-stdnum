#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build source-adjudicated NO personal fixtures from frozen pre-code equations.

No production PHP, third-party oracle or live authority service determines an
expected verdict. --check verifies exact deterministic fixture bytes.
"""
from pathlib import Path
import argparse
import json


def build(d_number):
    source = Path(__file__).resolve().parents[1] / 'NO/PersonIdentifiers/vectors.json'
    frozen = json.loads(source.read_bytes())['rows']
    selected = {}
    tag = 'D' if d_number else 'FNR'
    def add(input_value, valid, reason, note):
        if input_value not in selected:
            selected[input_value] = {'input': input_value, 'valid': valid, **({'reason': reason} if reason else {}), 'note': note}
    for label, row in frozen.items():
        own = row['d_number'] == d_number
        include = own and (
            label.startswith('official-')
            or 'integration-' in label
            or label.startswith(tag + '-calendar-')
            or label.startswith(tag + '-wrong-marker-')
            or label.startswith(tag + '-sum1-') and ('-branch0' in label or '-r1-branch1' in label or '-r0-branch' in label)
            or d_number and label in {
                'D-extended-YY00-individual199-branch0', 'D-extended-YY00-individual200-branch0',
                'D-extended-YY00-individual499-branch0', 'D-extended-YY39-individual499-branch0',
                'D-extended-YY40-individual600-branch0', 'D-extended-YY40-individual610-branch0',
                'D-extended-YY99-individual999-branch0',
            }
        )
        if include:
            reason = None if row['structural'] else ('invalid_checksum' if row['component'] else 'invalid_component')
            note = 'Frozen source-derived ' + row['provenance'] + '; default historical/2032 structural policy. Not issued-person evidence or an executed third-party-oracle result.'
            add(row['value'], row['structural'], reason, note)
    # Deliberately wrong controls on otherwise valid numeric components.
    for label, row in frozen.items():
        if row['d_number'] == d_number and '-all-controls-r' in label and not row['structural'] and row['component']:
            if row['residue1'] in (0, 1, 2, 3) and row['residue2'] != 0:
                add(row['value'], False, 'invalid_checksum', 'Independent source equation: chosen first control requires a different definite second control.')
                break
    for label, row in frozen.items():
        if row['d_number'] == d_number and '-all-controls-r' in label and row['component'] and row['residue1'] > 3 and row['residue2'] == 0:
            add(row['value'], False, 'invalid_checksum', 'Independent source equation: definite second control cannot rescue an unsupported first-control residue.')
            break
    wrong = '01010000110' if d_number else '41010000023'
    add(wrong, False, 'invalid_component', 'The sibling Norwegian personal identifier retains its distinct numeric day marker and is not converted.')
    for value in ['', ' ', '010100 00110', '010100-00110', 'NO01010000110', '+01010000110', '０１０１００００１１０', '٠١٠١٠٠٠٠١١٠', '01010000110\n', '\x0041010000023']:
        add(value, False, 'invalid_format', 'Explicit library ASCII identity boundary: no separator, prefix, Unicode or whitespace conversion.')
    for value in ['0', '0000000000', '000000000000', '0' * 128]:
        add(value, False, 'invalid_length', 'Nonempty ASCII digits with incorrect width; canonical identity requires eleven original digits.')
    add('0' * 129, False, 'input_too_large', 'Original 128-byte input bound precedes lexical, component and checksum checks.')
    return list(selected.values())


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for d_number, name in [(False, 'no-fodselsnummer'), (True, 'no-dnummer')]:
        rows = build(d_number)
        content = (json.dumps(rows, ensure_ascii=False, indent=4) + '\n').encode()
        target = Path(__file__).with_name('fixtures') / (name + '.json')
        if args.check:
            assert target.read_bytes() == content, name + ' fixture byte drift'
        else:
            target.write_bytes(content)
        print(name, len(rows), 'source-adjudicated rows', 'identical' if args.check else 'written')


if __name__ == '__main__':
    main()
