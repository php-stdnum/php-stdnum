#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Rebuild two bounded French issuer corpora from minimal capture; no network."""
import argparse
import datetime
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
CAPTURE = Path(__file__).parent / 'captures/fr-sirene-organisations.json'
IDENTITIES = [
    ('120027016', '12002701600563', 'INSTITUT NATIONAL DE LA STATISTIQUE ET DES ETUDES ECONOMIQUES (INSEE)', '7120', 'https://recherche-entreprises.api.gouv.fr/search?q=120027016&minimal=true&include=siege'),
    ('552049447', '55204944776279', 'SOCIETE NATIONALE SNCF (SNCF)', '5599', 'https://recherche-entreprises.api.gouv.fr/search?q=552049447&minimal=true&include=siege'),
    ('356000000', '35600000000048', 'LA POSTE', '5510', 'https://recherche-entreprises.api.gouv.fr/search?q=356000000&minimal=true&include=siege'),
    ('356000000', '35600000000051', 'LA POSTE', '5510', 'https://recherche-entreprises.api.gouv.fr/search?q=35600000000051&per_page=1'),
]
SOURCE_FIELDS = {'authority', 'endpoint', 'retrieved', 'source_version', 'licence', 'attribution', 'modifications', 'personal_data'}


def build(capture):
    if not isinstance(capture, dict) or set(capture) != {'schema_version', 'source', 'observations'}:
        raise ValueError('Unexpected French organisation capture fields')
    if capture.get('schema_version') != 1 or not isinstance(capture.get('observations'), list) or len(capture['observations']) != 4:
        raise ValueError('Four bounded French organisation observations are required')
    source = capture.get('source')
    if not isinstance(source, dict) or set(source) != SOURCE_FIELDS:
        raise ValueError('Unexpected French source attribution fields')
    if any(not isinstance(value, str) or not value for value in source.values()):
        raise ValueError('French source context must contain nonempty strings')
    if source['authority'] != 'French public administration / INSEE Sirene register' or source['endpoint'] != 'https://recherche-entreprises.api.gouv.fr/search':
        raise ValueError('Unqualified French source')
    times = []
    for row, expected in zip(capture['observations'], IDENTITIES, strict=True):
        if not isinstance(row, dict) or set(row) != {'authority', 'source_url', 'retrieved', 'insee'}:
            raise ValueError('Unexpected French organisation observation fields')
        record = row['insee']
        if not isinstance(record, dict) or set(record) != {'siren', 'siret', 'name', 'legal_form_code', 'source_version'}:
            raise ValueError('Unexpected French legal-unit fields')
        if any(not isinstance(value, str) or not value for value in record.values()):
            raise ValueError('French identifier facts must be nonempty strings')
        facts = (record['siren'], record['siret'], record['name'], record['legal_form_code'], row['source_url'])
        if facts != expected or row['authority'] != 'insee-sirene-public':
            raise ValueError('Wrong legal-unit, establishment or source correspondence')
        stamp = datetime.datetime.strptime(row['retrieved'], '%Y-%m-%dT%H:%M:%S.%fZ')
        if stamp.strftime('%Y-%m-%dT%H:%M:%S.%fZ') != row['retrieved']:
            raise ValueError('Malformed French UTC observation')
        times.append(row['retrieved'])
    if source['retrieved'] != max(times):
        raise ValueError('French source timestamp must equal the latest observation')
    corpora = {}
    for kind in ('siren', 'siret'):
        rows = capture['observations'][:3] if kind == 'siren' else capture['observations']
        values = [row['insee'][kind] for row in rows]
        selected_source = dict(source, retrieved=max(row['retrieved'] for row in rows))
        corpora['fr-' + kind + '-issued.json'] = {
            'identifier': 'Stdnum\\FR\\' + kind.capitalize(), 'country': 'FR', 'expectation': 'issued',
            'source': selected_source, 'values': values, 'evidence': dict(zip(values, rows, strict=True)),
        }
    return corpora


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, corpus in build(json.loads(CAPTURE.read_text())).items():
        content = (json.dumps(corpus, ensure_ascii=False, indent=2) + '\n').encode()
        output = ROOT / 'tests/Reality/corpora' / name
        if args.check:
            if not output.is_file() or output.read_bytes() != content:
                raise SystemExit('French organisation corpus is missing or stale: ' + name)
        else:
            output.write_bytes(content)
    print('French Sirene corpus bytes: three legal units, four establishments')


if __name__ == '__main__':
    main()
