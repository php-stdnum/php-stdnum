#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""IFPI GRid Standard §§5–6 and Annex C; no registry or validator is used."""
import argparse
import json
from pathlib import Path
from string import ascii_uppercase, digits

ALPHABET = digits + ascii_uppercase
EXAMPLE = 'A12425GABC1234002M'


def accepts_control(value):
    # Annex C's verification condition on the complete word. Apply the
    # nonzero remainder convention before doubling the next partial product.
    product = 36
    for char in value:
        residue = (product % 37 + ALPHABET.index(char) - 1) % 36 + 1
        product = 2 * residue
    return residue == 1


def vectors():
    assert accepts_control(EXAMPLE)
    for text in (EXAMPLE, 'A1-2425G-ABC1234002-M', 'GRID:A1-2425G-ABC1234002-M',
                 'grid:' + EXAMPLE.lower(), EXAMPLE.lower()):
        yield text, None
    for last in ALPHABET:
        body = 'A1' + '0' * 14 + last
        controls = [char for char in ALPHABET if accepts_control(body + char)]
        assert len(controls) == 1
        yield body + controls[0], None
        yield body + ALPHABET[(ALPHABET.index(controls[0]) + 1) % 36], 'invalid_checksum'
    for i in range(2, len(EXAMPLE)):
        altered = '0' if EXAMPLE[i] != '0' else '1'
        yield EXAMPLE[:i] + altered + EXAMPLE[i+1:], 'invalid_checksum'
    for text in ['A2' + EXAMPLE[2:], '01' + EXAMPLE[2:]]:
        yield text, 'invalid_component'
    for text in ['A', EXAMPLE[:-1], EXAMPLE + '0', '1' * 128]:
        yield text, 'invalid_length'
    for text in ['', 'GRID:', 'GRID: ' + EXAMPLE, 'A1-2425GABC1234002M',
                 'A1-2425G-ABC1234002M', 'A1-2425G-ABC1234002-M\n',
                 'A1—2425G-ABC1234002-M', 'A1-2425G-ABC123400２-M', EXAMPLE + ' ']:
        yield text, 'invalid_format'


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    path = Path(__file__).with_name('fixtures') / 'global-grid.json'
    oracles = {r['input']: r['oracles'] for r in json.loads(path.read_text()) if 'oracles' in r} if path.exists() else {}
    rows = []
    for text, reason in dict(vectors()).items():
        row = dict(input=text, valid=reason is None, reason=reason, source_reference='docs/reference/publications-and-products.md#global-grid-provenance')
        if text in oracles:
            row['oracles'] = oracles[text]
        rows.append(row)
    encoded = json.dumps(rows, indent=4, ensure_ascii=False) + '\n'
    if args.check:
        if path.read_text() != encoded:
            raise SystemExit('GRid fixture drift')
    else:
        path.write_text(encoded)
    print(len(rows), 'GRid vectors')


if __name__ == '__main__':
    main()
