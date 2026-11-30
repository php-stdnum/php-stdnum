#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Export frozen source-first expectations with measured pinned oracle labels.

Run compare-oracles.py first and pass its result.json to --observations. This
builder reads no runtime implementation or PHP verdict. Expected reason slots
come from the native contracts; external verdicts annotate
their differences and never choose the library's expected answer.
"""
import argparse
import importlib.util
import json
from pathlib import Path
import sys

sys.dont_write_bytecode = True
HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


def load_module(name, path):
    spec = importlib.util.spec_from_file_location(name, path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--observations', type=Path, required=True)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    recipe = load_module('central_company_oracle_recipe', HERE / 'compare-oracles.py')
    pins = load_module('central_company_oracle_pins', ROOT / 'tests/Oracle/build-py-js-coverage.py')
    observed = json.loads(args.observations.read_bytes())
    expected_pins = {key: pins.PINS[key] for key in ['python', 'javascript']}
    if observed['pins'] != expected_pins:
        raise ValueError('Observations use different package archives')
    inputs = recipe.authored_inputs(ROOT)
    # Frozen native expectations: shape-only EE/CZ; SI control and exact syntax.
    reasons = {
        'ee.registrikood': [None] * 23 + ['invalid_format'] * 5 + ['invalid_length'],
        'cz.ico': [None] * 17 + ['invalid_format'] * 5 + ['invalid_length'] * 2,
        'si.maticna': [None] * 17 + ['invalid_checksum'] * 3 + ['invalid_format'] * 5 + ['invalid_checksum'],
    }
    sources = {
        'ee.registrikood': ('docs/reference/ee.md#ee-registrikood-provenance', 'Eight-digit RIK/OECD identity; deliberate no-control/prefix rejection policy. Other numeric probes are synthetic, never assigned-identity claims.'),
        'cz.ico': ('docs/reference/cz.md#cz-ico-provenance', 'ROS historical-safe eight-digit acceptance, separate ordinary control diagnostic; synthetic mismatches do not assert historical assignment.'),
        'si.maticna': ('docs/reference/si.md#si-maticna-provenance', 'Decree30/2019 arts10/11 and ZPRS-2 transition; independent six-digit products, ten-position unit identity and explicit input policy.'),
    }
    for identity, values in inputs.items():
        if len(values) != len(reasons[identity]):
            raise ValueError('Frozen native selection differs')
        external = {}
        for project in ['python', 'javascript']:
            result = observed['results'][project]
            if result['version'] != expected_pins[project]['version']:
                raise ValueError('Measured release differs')
            rows = result['values'].get(identity)
            if rows is not None and [row['input'] for row in rows] != values:
                raise ValueError('Measured input population/order differs: ' + project + ':' + identity)
            external[project] = rows
        rows = []
        source_reference, default_note = sources[identity]
        for index, (value, reason) in enumerate(zip(values, reasons[identity])):
            note = default_note
            if identity == 'ee.registrikood' and value == '70000310':
                note = 'RIK own agency registry code, official Contacts page; bounded published institutional identity, no registry query.'
            if identity == 'cz.ico' and value == '47117061':
                note = 'Government ROS worked ADDO example; illustrative, not an issued-identity claim.'
            if identity == 'cz.ico' and value == '00025593':
                note = 'ČSÚ own institutional IČO on the official ROS specification cover; bounded historical public specimen.'
            if identity == 'si.maticna' and value in ['5048664000', '5048664004', '5048664026', '5048664028']:
                note = 'AJPES January2026 developer manual corporate FRUCTAL entity/unit specimen; full supplied unit reference retained.'
            row = {'input': value, 'valid': reason is None, 'note': note, 'source_reference': source_reference}
            if reason is not None:
                row['reason'] = reason
            row['oracles'] = {}
            for project, observations in external.items():
                version = expected_pins[project]['version']
                if observations is None:
                    row['oracles'][project] = {'version': version, 'available': False,
                                               'note': 'No standalone counterpart in this pinned distribution; neighboring identifiers are not substituted.'}
                else:
                    source = observations[index]
                    row['oracles'][project] = {'version': version, 'available': True,
                                               'valid': source['valid'], 'compact': source['compact'],
                                               'validated': source['validated'], 'error': source['error']}
            rows.append(row)
        target = ROOT / 'tests/Oracle/fixtures' / (identity.replace('.', '-') + '.json')
        data = (json.dumps(rows, ensure_ascii=False, indent=2) + '\n').encode()
        if args.check:
            if not target.is_file() or target.read_bytes() != data:
                raise SystemExit('Oracle corpus differs: ' + str(target))
        else:
            target.write_bytes(data)
    print('Three source-adjudicated corpora match: EE29, CZ24, SI26; measured oracle labels only.')


if __name__ == '__main__':
    main()
