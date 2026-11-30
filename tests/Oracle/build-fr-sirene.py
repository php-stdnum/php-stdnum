#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Read independent pre-code French vectors; no validator or external oracle runs."""
import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SOURCE = ROOT / 'tests/FR/SirenSiret/native.generated.json'


def build():
    source = json.loads(SOURCE.read_text())
    note = 'Independent pre-code construction; French SIREN / French SIRET scope structural controls. No issuance or external-oracle-run claim.'
    result = {}
    for name in ['siren', 'siret']:
        positives = source['siren_positives' if name == 'siren' else 'siret_ordinary_positives']
        assert len(positives) == (9 if name == 'siren' else 36)
        rows = [{'input': value, 'valid': True, 'note': note} for value in positives]
        for value in source[name + '_controls']:
            rows.append({'input': value, 'valid': True, 'note': note})
            rows.append({'input': value[:-1] + str((int(value[-1]) + 1) % 10), 'valid': False, 'reason': 'invalid_checksum', 'note': note})
        if name == 'siret':
            rows += [{'input': value, 'valid': False, 'reason': 'invalid_component', 'note': note} for value in source['invalid_embedded_siren']]
            rows += [{'input': row['value'], 'valid': row['valid'], **({} if row['valid'] else {'reason': 'invalid_checksum'}), 'note': note} for row in source['la_poste_constructed_cases']]
            rows += [{'input': value, 'valid': False, 'reason': 'invalid_checksum', 'note': note} for value in source['modulo5_outside_la_poste']]
        result[name] = rows
    return result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, rows in build().items():
        output = Path(__file__).parent / 'fixtures' / ('fr-' + name + '.json')
        content = (json.dumps(rows, ensure_ascii=False, indent=4) + '\n').encode()
        if args.check:
            if not output.is_file() or output.read_bytes() != content:
                raise SystemExit('French source-adjudicated fixture is missing or stale: ' + name)
        else:
            output.write_bytes(content)
        print(name, len(rows), 'independent source-adjudicated rows')


if __name__ == '__main__':
    main()
