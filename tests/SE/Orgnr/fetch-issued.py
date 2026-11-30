#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Read two fixed authority self-identification pages; retain minimal public facts.

No identifier query is submitted and no raw HTML, personal data or legal-status
assertion is retained. A missing label/value or blocked page fails acquisition.
"""
import argparse
import datetime
import hashlib
import html
import json
import re
import urllib.request
from pathlib import Path

PAGES = [
    ('Skatteverket', '2021005448', 'https://www.skatteverket.se/omoss/varverksamhet.4.65fc817e1077c25b832800015922.html'),
    ('Statistikmyndigheten SCB', '2021000837', 'https://www.scb.se/om-scb/personuppgifter/behandling-av-personuppgifter-nar-vi-tar-fram-statistik/'),
]


def fetch(name, value, url):
    with urllib.request.urlopen(url, timeout=30) as response:
        body = response.read(2 * 1024 * 1024 + 1)
        if response.status != 200 or len(body) > 2 * 1024 * 1024:
            raise ValueError('Authority response failed status/size qualification: ' + url)
        if not response.geturl().startswith(url.split('/', 3)[0] + '//' + url.split('/')[2] + '/'):
            raise ValueError('Authority response left the expected origin: ' + url)
    text = re.sub(r'\s+', ' ', html.unescape(re.sub('<[^>]*>', ' ', body.decode())))
    display = re.escape(value[:6]) + r'[-–]?' + re.escape(value[6:])
    if not re.search(r'organisationsnummer\b.{0,80}' + display, text, re.IGNORECASE):
        raise ValueError('Missing labelled public authority identity: ' + url)
    return {'name': name, 'value': value, 'source_url': url,
            'observed_at': datetime.datetime.now(datetime.timezone.utc).isoformat().replace('+00:00', 'Z'),
            'response_sha256': hashlib.sha256(body).hexdigest()}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', required=True, type=Path)
    args = parser.parse_args()
    if args.out.exists():
        raise SystemExit('Refusing to overwrite an existing observation: ' + str(args.out))
    rows = [fetch(*page) for page in PAGES]
    corpus = {'identifier': 'Stdnum\\SE\\Orgnr', 'country': 'SE', 'expectation': 'issued',
              'source': {
                  'authority': 'Skatteverket and Statistikmyndigheten SCB',
                  'endpoint': rows[0]['source_url'], 'fetched': rows[-1]['observed_at'],
                  'method': 'Two fixed authority self-identification pages read without querying a number; explicit organisation-number labels and exact ten-digit values checked. No generated identifier was submitted.',
                  'personal_data': 'Public government-body identifiers only; no personal numbers, addresses, officers, contacts or roles retained.',
                  'attribution': 'Skatteverket and Statistikmyndigheten SCB; minimal factual selection, no endorsement implied.',
                  'reuse_basis': 'Minimal public authority identity facts. No raw pages or register database are redistributed and no blanket source licence is asserted. Selection and fixture builder are MIT.',
                  'adjudication': 'Bounded issued government-body specimens, not a census, allocation rule or perpetual existence/status guarantee. Other historical and organisation classes remain unmeasured.'},
              'values': [row['value'] for row in rows], 'observations': rows}
    args.out.write_text(json.dumps(corpus, indent=4, ensure_ascii=False) + '\n')
    print('Orgnr authority specimens: two labelled public identities; no number query or personal data.')


if __name__ == '__main__':
    main()
