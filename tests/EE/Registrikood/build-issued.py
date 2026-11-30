#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Capture RIK's own published agency code; never call a registry lookup."""

import argparse
import datetime
import html
import json
from pathlib import Path
import re
import urllib.request

URL = 'https://www.rik.ee/en/asutusest/kontaktid'
LIMIT = 1_048_576


def extract(raw):
    text = html.unescape(re.sub(r'<[^>]+>', ' ', raw.decode('utf-8')))
    text = re.sub(r'\s+', ' ', text)
    if 'Registrite ja Infosüsteemide Keskus' not in text or 'General contact details' not in text:
        raise ValueError('Named RIK agency contact context is absent')
    codes = re.findall(r'Registry code\s*:\s*([0-9]{8})(?![0-9])', text)
    if len(codes) != 1:
        raise ValueError('Named RIK agency registry code is absent or ambiguous')
    return codes[0]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--fetch', action='store_true', required=True)
    parser.add_argument('--out', type=Path, required=True)
    args = parser.parse_args()
    request = urllib.request.Request(URL, headers={'User-Agent': 'php-stdnum-source-capture/1.0'})
    with urllib.request.urlopen(request, timeout=30) as response:
        if response.headers.get_content_type() != 'text/html':
            raise SystemExit('Expected official RIK HTML')
        raw = response.read(LIMIT + 1)
    if len(raw) > LIMIT:
        raise SystemExit('Official page exceeds1MiB capture bound')
    code = extract(raw)
    retrieved = datetime.datetime.now(datetime.timezone.utc).isoformat().replace('+00:00', 'Z')
    version = 'Undated RIK Contacts page; own agency code explicitly labelled Registry code.'
    result = {
        'identifier': 'Stdnum\\EE\\Registrikood', 'country': 'EE', 'expectation': 'issued',
        'source': {
            'authority': 'Registrite ja Infosüsteemide Keskus (RIK)',
            'endpoint': URL, 'retrieved': retrieved, 'source_version': version,
            'licence': 'Minimal factual agency identifier with attribution; no page prose or registry dataset relicensed.',
            'attribution': 'RIK / Centre of Registers and Information Systems, official Contacts page.',
            'modifications': 'Retained only the agency code, institution and source context; no contacts, bank accounts or natural-person information.',
            'personal_data': 'Government agency only; no natural persons or sole traders.',
        },
        'values': [code],
        'observations': {code: {
            'authority': 'rik-public', 'source_url': URL, 'retrieved': retrieved,
            'name': 'Registrite ja Infosüsteemide Keskus', 'source_version': version,
            'limitations': 'One authority-published agency code; no historical census, all-issued guarantee, current registration or existence oracle.',
        }},
    }
    args.out.write_text(json.dumps(result, ensure_ascii=False, indent=2) + '\n')
    print(f'Captured one named RIK agency code; {len(raw)} source bytes')


if __name__ == '__main__':
    main()
