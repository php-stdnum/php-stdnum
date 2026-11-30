#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Extract three fixed public first-party work-code observations, never registry queries."""
import argparse
import datetime
import hashlib
import json
import re
from html.parser import HTMLParser
from pathlib import Path


class TableRows(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.rows = []
        self.row = None
        self.cell = None

    def handle_starttag(self, tag, attrs):
        if tag == 'tr':
            self.row = []
        elif tag in ('td', 'th') and self.row is not None:
            self.cell = []

    def handle_data(self, data):
        if self.cell is not None:
            self.cell.append(data)

    def handle_endtag(self, tag):
        if tag in ('td', 'th') and self.cell is not None:
            self.row.append(' '.join(' '.join(self.cell).split()))
            self.cell = None
        elif tag == 'tr' and self.row is not None:
            self.rows.append(self.row)
            self.row = None


def build(source):
    source = Path(source)
    receipt = json.loads((source / 'publisher-receipt.json').read_text())
    stamp = datetime.datetime.fromisoformat(receipt['retrieved_utc'])
    if stamp.utcoffset() != datetime.timedelta(0):
        raise ValueError('Publisher retrieval must be an actual UTC timestamp')
    raw = (source / 'publisher-work-table.html').read_bytes()
    if hashlib.sha256(raw).hexdigest() != receipt['sha256'] or len(raw) != receipt['bytes']:
        raise ValueError('Publisher source bytes differ from acquisition receipt')
    if receipt['url'] != 'https://davidpentecost.com/':
        raise ValueError('Unexpected first-party source')
    table = TableRows()
    table.feed(raw.decode('utf-8'))
    headers = [row for row in table.rows if len(row) == 10 and row[:2] == ['Op.', 'Title']]
    if len(headers) != 1 or headers[0][4] != 'International Standard Work Code':
        raise ValueError('Missing exact work-code column identity')
    expected = [('01', 'Lullaby-Mazurka', 'T3071158566'),
                ('04', 'Fantasia', 'T3071162460'),
                ('63', 'Waterfalls', 'T3113784815')]
    observations = []
    for opus, title, printed in expected:
        matches = [row for row in table.rows if len(row) == 10 and row[0] == opus]
        if len(matches) != 1 or matches[0][1] != title or matches[0][4] != printed:
            raise ValueError('Missing or changed fixed first-party work-code observation: ' + opus)
        if re.fullmatch(r'T[0-9]{10}', printed) is None:
            raise ValueError('Malformed publisher work code')
        observations.append({
            'type': 'global.iswc', 'iswc': printed.replace('-', '').replace('.', ''),
            'displayed': printed, 'title': title, 'catalogue_reference': 'Op. ' + opus,
            'source_url': receipt['url'], 'source_issuer': 'First-party composition catalogue at davidpentecost.com',
            'retrieved_utc': receipt['retrieved_utc'], 'source_sha256': receipt['sha256'],
            'source_version': 'Public catalogue as retrieved; no source publication or assignment date inferred',
            'registry_confirmed': False, 'current_rights_verified': False,
        })
    return {
        'schema_version': 1, 'evidence_kind': 'first_party_displayed_work_codes',
        'observations': observations,
        'reuse_scope': 'Three attributed work-code/title/catalogue-reference facts only. No score, image, prose, creator profile, IPI, rights or substantial catalogue is redistributed. Source material is not relicensed by MIT.',
        'limitations': 'The first party displays each ISWC for an actual listed composition. These are independent public observations, distinct from ISO/RA illustrations and synthetic values; authority assignment, preferred/merged history and present registration/rights status are not confirmed.',
    }


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--sources', required=True)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    target = Path(__file__).resolve().parent / 'observed-works.json'
    encoded = (json.dumps(build(args.sources), indent=2, ensure_ascii=False) + '\n').encode()
    if args.check:
        if not target.is_file() or target.read_bytes() != encoded:
            raise SystemExit('ISWC first-party observations drift')
    else:
        target.write_bytes(encoded)
    print('Three bounded first-party composition observations verified from exact acquired bytes')
