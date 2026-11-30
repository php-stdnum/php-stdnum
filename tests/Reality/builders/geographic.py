#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Replay reviewed bounded issuer captures into five geographic corpora.

Usage: python3 geographic.py EVIDENCE_ROOT OUTPUT_DIRECTORY
The input is the retained official capture directory, never generated identifiers.
AU corpus files are built by the adjacent au.py over CKAN/ABR captures; this
builder checks their positive population, identity and corporate-only selection.
No network requests are made by this replay or by ordinary tests.
"""
import argparse
import json
import subprocess
import sys
from pathlib import Path

p = argparse.ArgumentParser(description=__doc__)
p.add_argument('evidence', type=Path)
p.add_argument('output', type=Path)
a = p.parse_args()
a.output.mkdir(parents=True, exist_ok=True)

def write(name, content):
    (a.output / name).write_text(json.dumps(content, ensure_ascii=False, indent=4) + '\n')

subprocess.run([sys.executable, str(Path(__file__).with_name('au.py')), str(a.evidence / 'au'), str(a.output)], check=True)

for kind, count in [('abn', 3), ('acn', 4), ('arbn', 4)]:
    data = json.loads((a.output / f'au-{kind}-issued.json').read_text())
    assert data['identifier'] == 'Stdnum\\AU\\' + kind.title()
    assert data['expectation'] == 'issued' and len(data['values']) == count
    assert data['source']['licence'] == 'CC-BY-3.0-AU'
    if 'confirmations' in data['source']:
        data['source']['confirmations'] = '; '.join(data['source']['confirmations'])
    write(f'au-{kind}-issued.json', data)

us = json.loads((a.evidence / 'us/ein-corporate-evidence.json').read_text())
records = us['records']
assert len(records) == 5
assert all(r['ORGANIZATION'] == '1' and r['SUBSECTION'] == '03' and r['STATUS'] == '01' for r in records)
write('us-ein-issued.json', {
    'identifier': 'Stdnum\\US\\Ein', 'country': 'US', 'expectation': 'issued',
    'source': {'authority': us['authority'], 'endpoint': us['source'], 'fetched': us['retrieved'],
        'method': us['selection'], 'source_sha256': us['sourceSha256'],
        'personal_data': 'Five corporate legal organisations only, IRS ORGANIZATION=1. No sole traders, ICO, addresses or natural-person identifiers.',
        'attribution': 'Internal Revenue Service, Exempt Organizations Business Master File, District of Columbia, posted ' + us['postingDate'] + '. Minimal factual records; no whole-dataset relicensing claim.',
        'adjudication': 'Issuer-published registration evidence for this bounded population only. Structural acceptance does not establish tax status, employer status or complete historical allocation.'},
    'values': [r['EIN'] for r in records]})

no = json.loads((a.evidence / 'gb-ch-no/brreg-legal-organisations.json').read_text())
rows = [r for page in no['pages'] for r in page['rows']]
assert len(rows) == 40 and len({r['number'] for r in rows}) == 40
assert all(r['legal_form'] in ['AS', 'ASA'] for r in rows)
write('no-organisasjonsnummer-issued.json', {
    'identifier': 'Stdnum\\NO\\Organisasjonsnummer', 'country': 'NO', 'expectation': 'issued',
    'source': {'authority': no['issuer'], 'endpoint': 'https://data.brreg.no/enhetsregisteret/api/enheter',
        'fetched': '2026-11-07', 'method': 'Two bounded issuer queries, 20 AS and 20 ASA records sorted by organisation number. No numbers were guessed or generated.',
        'personal_data': no['scope'], 'licence': no['licence'], 'licence_url': no['licence_url'], 'attribution': no['attribution'],
        'adjudication': 'The issuer confirms the sampled legal-organisation identifiers. No all-population, incorporation-type or MVA status inference.'},
    'values': [r['number'] for r in rows]})
print('Built five corpora with 56 issued legal-organisation observations.')
