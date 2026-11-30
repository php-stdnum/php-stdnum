#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Replay independent postal examples against the pinned external Python distribution."""
import argparse
import hashlib
import importlib
import json
from pathlib import Path
import sys
import tarfile
import tempfile

HERE = Path(__file__).resolve().parent
FORMAT, LENGTH, COMPONENT = 'invalid_format', 'invalid_length', 'invalid_component'


def examples():
    # The authority-derived PHP verdicts are independent of both implementations.
    # Directory entries and boundary examples are identified in Austrian Postleitzahl / Spanish código postal / PostNL postcode in the European Netherlands / Swedish postnummer.
    return [
        ('at.postleitzahl', 'at-postleitzahl', 'docs/reference/at.md#at-postleitzahl-provenance', {
            None: ['1220', '1011', '3741', '1000', '1502', '1001', '9999'],
            COMPONENT: ['0000', '0999'], LENGTH: ['122', '11220'],
            FORMAT: ['A-1220', '1220 ', '12 20', '１２２０', '', '1220\n'],
        }),
        ('es.postal_code', 'es-postalcode', 'docs/reference/es.md#es-postal-code-provenance', {
            None: ['09692', '45012', '29400', '01000', '50999', '51000', '52999', '38001'],
            COMPONENT: ['00000', '53000', '99999'], LENGTH: ['9692', '009692'],
            FORMAT: ['ES-09692', '09 692', '09692 ', '０９６９２', '', '09692\n'],
        }),
        ('nl.postcode', 'nl-postcode', 'docs/reference/nl.md#nl-postcode-provenance', {
            None: ['6832 AM', '1052MA', '6880 AC', '1020BC', '1000AA', '9999ZZ', '1001ST', '2600FI'],
            COMPONENT: ['0001 AB', '1234SA', '1234 SD', '1234SS'], LENGTH: ['683AM', '68321AM'],
            FORMAT: ['6832 am', '6832-AM', '6832  AM', '6832A M', 'A832AM', '6832A2', '', '6832AM\n'],
        }),
        ('se.postnummer', 'se-postnummer', 'docs/reference/se.md#se-postnummer-provenance', {
            None: ['123 45', '11181', '120 35', '20701', '98999', '32000', '48999', '49000', '99999'],
            COMPONENT: ['01234', '000 00'], LENGTH: ['2345', '123456'],
            FORMAT: ['12 345', '123  45', '123-45', 'SE-123 45', '123 45 ', '１２３４５', '', '12345\n'],
        }),
    ]


def observe(root, release, modules, check):
    sys.path.insert(0, str(root))
    for name, stem, source_reference, groups in examples():
        records = [r for r in modules if r.get('identity') == name]
        if len(records) != 1 or records[0]['project'] != 'python':
            raise ValueError(f'Expected exactly one Python-only export for {name}')
        module = importlib.import_module('stdnum.' + name)
        source = Path(module.__file__).resolve()
        if source != root / records[0]['source_path'] or hashlib.sha256(source.read_bytes()).hexdigest() != records[0]['source_sha256']:
            raise ValueError(f'Incorrect oracle module for {name}')
        rows = []
        for reason, values in groups.items():
            for value in values:
                expected = reason is None
                actual = module.is_valid(value)
                if type(actual) is not bool:
                    raise ValueError(f'Unexpected oracle return for {name}')
                rows.append(dict(input=value, valid=expected, reason=reason, source_reference=source_reference, oracles={
                    'python': dict(version=release['python']['version'], module=name, available=True, valid=actual),
                    'javascript': dict(version=release['javascript']['version'], available=False),
                }))
        if len({row['input'] for row in rows}) != len(rows):
            raise ValueError(f'Duplicate case for {name}')
        encoded = json.dumps(rows, ensure_ascii=False, indent=4) + '\n'
        target = HERE / 'fixtures' / (stem + '.json')
        if check:
            if not target.exists() or target.read_text() != encoded:
                raise SystemExit(f'Fixture drift in {target.name}')
        else:
            target.write_text(encoded)
        differences = sum(row['valid'] != row['oracles']['python']['valid'] for row in rows)
        print(f'{name}: {len(rows)} cases, {differences} boolean differences')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--python-archive', required=True, type=Path, help='Cached pinned python-stdnum source distribution')
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    scan = json.loads((HERE / 'py-js-coverage.generated.json').read_text())
    pin = scan['pins']['python']
    if args.python_archive.stat().st_size != pin['bytes'] or hashlib.sha256(args.python_archive.read_bytes()).hexdigest() != pin['sha256']:
        raise SystemExit('Python distribution differs from the pinned inventory')
    with tempfile.TemporaryDirectory(prefix='postal-oracle-') as temporary:
        with tarfile.open(args.python_archive) as package:
            package.extractall(temporary, filter='data')
        root = Path(temporary) / ('python_stdnum-' + pin['version'])
        observe(root, scan['pins'], scan['modules'], args.check)


if __name__ == '__main__':
    main()
