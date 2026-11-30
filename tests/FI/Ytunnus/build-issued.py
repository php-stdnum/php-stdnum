#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Capture only Vero's own public agency Business ID; never query synthetic IDs."""

import argparse
import datetime
import html
import json
from pathlib import Path
import re
import urllib.request

URL = ('https://www.vero.fi/en/businesses-and-corporations/taxes-and-charges/'
       'payments/making-payments-from-other-countries/')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--fetch', action='store_true', required=True,
                        help='Explicitly retrieve the public authority page')
    parser.add_argument('--out', type=Path, required=True)
    args = parser.parse_args()
    with urllib.request.urlopen(URL, timeout=30) as response:
        if response.headers.get_content_type() != 'text/html':
            raise SystemExit('Expected Vero HTML')
        raw = response.read(1_048_577)
    if len(raw) > 1_048_576:
        raise SystemExit('Authority page exceeds1MiB capture bound')
    text = html.unescape(re.sub(r'<[^>]+>', ' ', raw.decode('utf-8')))
    text = re.sub(r'\s+', ' ', text)
    values = set(re.findall(r'The Tax Administration[’\']s Business ID is\s+(\d{7}-\d)', text))
    updated = re.search(r'Page last updated\s+(\d{1,2}/\d{1,2}/\d{4})', text)
    if len(values) != 1 or updated is None:
        raise SystemExit('Named authority identity or page date missing/ambiguous')
    value = values.pop()
    retrieved = datetime.datetime.now(datetime.timezone.utc).isoformat().replace('+00:00', 'Z')
    version = f'Making payments from other countries, page last updated{updated[1]}; own government-body Business ID explicitly named.'
    result = {
        'identifier': 'Stdnum\\FI\\Ytunnus', 'country': 'FI', 'expectation': 'issued',
        'source': {
            'authority': 'Verohallinto (Finnish Tax Administration)',
            'endpoint': URL, 'retrieved': retrieved, 'source_version': version,
            'licence': 'Minimal public identifier fact with attribution; no source prose or bulk register relicensed.',
            'attribution': 'Finnish Tax Administration / Verohallinto, own official payment-information page.',
            'modifications': 'Retained only the government-body identifier, authority, source URL/date and retrieval UTC; no status or taxpayer inference.',
            'personal_data': 'Government agency only; no natural persons, sole traders, addresses or financial account data.',
        },
        'values': [value],
        'observations': {value: {
            'authority': 'vero-public', 'source_url': URL, 'retrieved': retrieved,
            'name': 'Verohallinto', 'source_version': version,
            'limitations': 'One current authority-published positive; not a historical census, universal issuance proof or registration-status oracle.',
        }},
    }
    args.out.write_text(json.dumps(result, ensure_ascii=False, indent=2) + '\n')
    print(f'Captured one named government-body Business ID; {len(raw)} source bytes')


if __name__ == '__main__':
    main()
