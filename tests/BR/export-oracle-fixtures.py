#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Reproduce Brazilian source-adjudicated fixtures from pinned actual observations.

No PHP validator or external oracle runs here. --check reads the complete measured
input streams and the source-first case recipe, then checks deterministic output.
"""
import argparse
import importlib.util
import json
from pathlib import Path
import sys

sys.dont_write_bytecode = True
HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


def load(name, path):
    spec = importlib.util.spec_from_file_location(name, path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--observations', type=Path, required=True)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    recipe = load('br_oracle_recipe', HERE / 'compare-oracles.py')
    pins = load('br_oracle_pins', ROOT / 'tests/Oracle/build-py-js-coverage.py')
    observed = json.loads(args.observations.read_bytes())
    if observed['pins'] != {key: pins.PINS[key] for key in ['python', 'javascript']}:
        raise ValueError('The actual observations use different package pins')
    cases = recipe.authored_cases(ROOT)
    for project in ['python', 'javascript']:
        result = observed['results'][project]
        if result['version'] != pins.PINS[project]['version']:
            raise ValueError('The observed release differs')
        for identity, rows in cases.items():
            if [row['input'] for row in result['values'][identity]] != [row['input'] for row in rows]:
                raise ValueError('The observed source-first population/order differs')
    for identity, rows in cases.items():
        exported = []
        for index, row in enumerate(rows):
            exported.append({**row, 'source_reference': 'docs/reference/br.md#br-cpf-provenance' if identity == 'br.cpf' else 'docs/reference/br.md#br-cnpj-provenance',
                'note': 'Independent source-first RFB control/format expectation; synthetic or explicitly published RFB specimen, not a holder or assignment guarantee.',
                'oracles': {project: {'version': observed['results'][project]['version'], 'available': True,
                    **{k: v for k, v in observed['results'][project]['values'][identity][index].items() if k != 'input'}} for project in ['python', 'javascript']}})
        target = ROOT / 'tests/Oracle/fixtures' / (identity.replace('.', '-') + '.json')
        data = (json.dumps(exported, ensure_ascii=False, indent=2) + '\n').encode()
        if args.check:
            if target.read_bytes() != data:
                raise ValueError('Brazilian fixture differs: ' + str(target))
        else:
            target.write_bytes(data)
    print('Source-adjudicated Brazilian corpora match: CPF43/CNPJ147, measured labels only.')


if __name__ == '__main__':
    main()
