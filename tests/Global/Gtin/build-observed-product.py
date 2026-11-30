#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Extract one minimal public FDA GUDID GS1 DI from an acquired HTML page.

Read the regulator's actual page bytes, not a typed surrogate. The capture stays
outside Git. This tool performs no network request and accepts no generated DI.
Example:
  python3 tests/Global/Gtin/build-observed-product.py \
    --capture /path/to/gudid.html \
    --retrieved-at 2026-11-09T20:47:00.923078Z --check
"""
import argparse
from datetime import datetime
from html.parser import HTMLParser
import json
from pathlib import Path
import re

SOURCE = 'https://accessgudid.nlm.nih.gov/devices/00763000274412'


class PublicText(HTMLParser):
    def __init__(self):
        super().__init__()
        self.text = []
        self.ignored = 0

    def handle_starttag(self, tag, attrs):
        if tag in ['script', 'style']:
            self.ignored += 1

    def handle_endtag(self, tag):
        if tag in ['script', 'style']:
            self.ignored -= 1

    def handle_data(self, data):
        if not self.ignored:
            self.text.append(data)


def render(capture, retrieved):
    stamp = datetime.fromisoformat(retrieved.replace('Z', '+00:00'))
    if stamp.utcoffset().total_seconds() != 0 or not retrieved.endswith('Z'):
        raise ValueError('Expected an actual UTC retrieval timestamp.')
    parser = PublicText()
    parser.feed(capture.decode())
    text = ' '.join(' '.join(parser.text).split())
    fields = [('Brand Name:', 'Version or Model:'), ('Version or Model:', 'Commercial Distribution Status:'),
              ('Company Name:', 'Primary DI Number:'), ('Primary DI Number:', 'Issuing Agency:'),
              ('Issuing Agency:', 'Commercial Distribution End Date:'),
              ('Public Version Date:', 'Public Version Number:'), ('Public Version Number:', 'DI Record Publish Date:')]
    values = {}
    for label, following in fields:
        matches = re.findall(re.escape(label) + r'\s*(.*?)\s*' + re.escape(following), text)
        if len(matches) != 1 or not matches[0]:
            raise ValueError('Expected one nonempty public device field: ' + label)
        values[label] = matches[0]
    if values['Primary DI Number:'] != '00763000274412' or values['Issuing Agency:'] != 'GS1':
        raise ValueError('Capture is not the independently selected GS1 device record.')
    if values['Company Name:'] != 'MEDTRONIC, INC.' or values['Brand Name:'] != 'DBS™' or values['Version or Model:'] != '3391S-40':
        raise ValueError('Capture names another public device.')
    row = {'gtin14': values['Primary DI Number:'], 'issuing_agency': values['Issuing Agency:'],
           'labeler': values['Company Name:'], 'brand': values['Brand Name:'], 'model': values['Version or Model:'],
           'authority': 'FDA GUDID, published by NIH National Library of Medicine', 'source_url': SOURCE,
           'source_version': 'Public Version ' + values['Public Version Number:'] + ', ' + values['Public Version Date:'],
           'retrieved_at': retrieved}
    return (json.dumps({'schema_version': 1, 'observations': [row]}, indent=2, ensure_ascii=False) + '\n').encode()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--capture', required=True, type=Path)
    parser.add_argument('--retrieved-at', required=True)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    data = render(args.capture.read_bytes(), args.retrieved_at)
    target = Path(__file__).with_name('observed-products.json')
    if args.check:
        if not target.is_file() or target.read_bytes() != data:
            raise SystemExit('Public GS1 product fixture missing or stale against captured regulator page.')
    else:
        target.write_bytes(data)
    print('Public regulator fixture: one observed GS1 device identifier; no generated lookup or status assertion')


if __name__ == '__main__':
    main()
