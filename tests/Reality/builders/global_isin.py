#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Rebuild four attributed observations; no validator, generated code or network."""
import argparse
import datetime
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
CAPTURE = Path(__file__).parent / 'captures/global-isin-instruments.json'
OUTPUT = ROOT / 'tests/Reality/corpora/global-isin-issued.json'
IDENTITIES = [
    ('US0378331005', 'Apple Inc.', 'Equity', 'Deutsche Börse', 'https://live.deutsche-boerse.com/equity/apple-inc'),
    ('DE000BAY0017', 'Bayer AG', 'Equity', 'Deutsche Börse', 'https://live.deutsche-boerse.com/equity/bayer-ag'),
    ('DE000BASF111', 'BASF', 'share', 'BASF', 'https://www.basf.com/global/en/investors/calendar-and-publications/service-for-shareholders/faq/share-and-dividend'),
    ('FR0000121014', 'LVMH', 'share', 'LVMH', 'https://www.lvmh.com/en/investors/frequently-asked-questions'),
]
SOURCE_FIELDS = {'authority', 'endpoint', 'retrieved', 'source_version', 'licence',
                 'attribution', 'modifications', 'personal_data'}


def build(capture):
    if not isinstance(capture, dict) or set(capture) != {'schema_version', 'source', 'observations'}:
        raise ValueError('Unexpected instrument capture fields')
    if capture.get('schema_version') != 1 or len(capture.get('observations', [])) != 4:
        raise ValueError('Four bounded instrument observations are required')
    if not isinstance(capture['source'], dict) or set(capture['source']) != SOURCE_FIELDS:
        raise ValueError('Unexpected source attribution fields')
    if any(not isinstance(capture['source'][key], str) or not capture['source'][key] for key in SOURCE_FIELDS):
        raise ValueError('Missing source attribution')
    values, evidence, times = [], {}, []
    for row, expected in zip(capture['observations'], IDENTITIES, strict=True):
        if set(row) != {'authority', 'publisher', 'source_url', 'retrieved', 'instrument'}:
            raise ValueError('Unexpected observation fields')
        record = row['instrument']
        if set(record) != {'isin', 'name', 'type', 'source_version'}:
            raise ValueError('Unexpected instrument fields')
        if any(not isinstance(value, str) or not value for value in record.values()):
            raise ValueError('Instrument facts must be nonempty strings')
        facts = (record['isin'], record['name'], record['type'], row['publisher'], row['source_url'])
        if facts != expected or row['authority'] != 'isin-public-instrument' or not record['source_version']:
            raise ValueError('Wrong instrument or publisher correspondence')
        stamp = datetime.datetime.strptime(row['retrieved'], '%Y-%m-%dT%H:%M:%S.%fZ')
        if stamp.strftime('%Y-%m-%dT%H:%M:%S.%fZ') != row['retrieved']:
            raise ValueError('Malformed UTC observation')
        values.append(record['isin'])
        evidence[record['isin']] = row
        times.append(row['retrieved'])
    if capture['source']['retrieved'] != max(times):
        raise ValueError('Source timestamp does not correspond to observations')
    return {'identifier': 'Stdnum\\Global\\Isin', 'country': None, 'scheme': 'global',
            'expectation': 'issued', 'source': capture['source'], 'values': values, 'evidence': evidence}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    content = json.dumps(build(json.loads(CAPTURE.read_text())), ensure_ascii=False, indent=2) + '\n'
    if args.check:
        if not OUTPUT.is_file() or OUTPUT.read_bytes() != content.encode():
            raise SystemExit('ISIN instrument corpus is missing or stale')
    else:
        OUTPUT.write_text(content)
    print('Four attributed public instrument observations: exact corpus bytes')


if __name__ == '__main__':
    main()
