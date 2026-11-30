#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Select BIC and IBAN witnesses from the country table, synthetic strings and published format examples."""

from pathlib import Path
import argparse
import hashlib
import json
import re

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
TARGET = HERE / 'bank-inputs.generated.json'


def digest(data):
    return hashlib.sha256(data).hexdigest()


def canonical(value):
    # Identical to PHP's default JSON encoding for this string-only population.
    return json.dumps(value, ensure_ascii=True, separators=(',', ':')).replace('/', '\\/').encode()


def build():
    sources = [REPO / p for p in ['tests/Global/Iban/vectors.generated.json',
               'tests/Global/Bic/NativeTest.php', 'tests/Global/Bic/expected.generated.json', 'src/Iso.php']]
    iban, native_path, seeded, iso_path = sources
    inputs = [row[1] for row in json.loads(iban.read_text())['rows']]
    native = native_path.read_text()
    former_section = re.search(r'\$former = \[(.*?)\];', native, re.S).group(1)
    former = re.findall(r"'([A-Z]{2})'", former_section)
    assert len(former) == len(set(former)) == 25
    current = re.findall(r"case [A-Z]{2} = '([A-Z]{2})';", iso_path.read_text())
    # The 249 ISO assignments exclude EU and the Registry's user-assigned XK.
    # SWIFT's independent XK exception enters the banking inputs below.
    current = [country for country in current if country not in {'EU', 'XK'}]
    assert len(current) == len(set(current)) == 249
    for country in [*current, *former, 'XK']:
        inputs += ['A0B1' + country + '00', 'A0B1' + country + '00000']
    inputs += re.findall(r"=> \['([A-Za-z0-9]{7,12})'", native)
    for row in json.loads(seeded.read_text())['rows'][:10]:
        inputs += row[1:]
    inputs = sorted(set(inputs))
    assert len(inputs) == 1171
    input_digest = digest(canonical(inputs))
    assert input_digest == '3213ac68a7431ddfe8ce55e345a46f4c16dbc90bf1ee557ddfdc25bb1d89f9ee'
    document = {
        'schema': 1,
        'historical_count': 14705,
        'historical_sha256': 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb',
        'sources': {str(path.relative_to(REPO)): digest(path.read_bytes()) for path in sources},
        'inputs': inputs,
        'inputs_sha256': input_digest,
        # Independently frozen before this loader; run.php verifies both facts.
        'merged_count': 15876,
        'merged_sha256': 'daf21bbb9cdc117c0de7065c3791ae85b04484bc375d1ba22713dee460339d27',
    }
    return (json.dumps(document, indent=2) + '\n').encode()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    expected = build()
    if args.check:
        if not TARGET.is_file() or TARGET.read_bytes() != expected:
            raise SystemExit('The optional banking comparison corpus is missing or stale.')
    else:
        TARGET.write_bytes(expected)
    print('1171 independent banking inputs; qualified union 15876; no assignment claim.')


if __name__ == '__main__':
    main()
