#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build the bounded GLEIF corporate LEI corpus from a minimal CC0 capture.

Default and --check are offline. --acquire fetches only the same three fixed
public legal organisations and immediately discards addresses/unrelated fields.
No constructed identifier, personal/sole-trader record, officers or ownership
graph is queried. No complete API response or protected ISO source is retained.
"""
import argparse
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timezone
import json
from pathlib import Path
import re
import urllib.parse
import urllib.request

APPROVED = [
    ('506700GE1G29325QX363', 'Global Legal Entity Identifier Foundation', '2JZ4'),
    ('8I5DZWZKVSZI1NUHU748', 'JPMORGAN CHASE & CO.', 'XTIQ'),
    ('7H6GLXDRUGQFU57RNE97', 'JPMorgan Chase Bank, National Association', '62VJ'),
]
ENDPOINT = 'https://api.gleif.org/api/v1/lei-records'
VERSION = 'GLEIF API v1 / LEI-CDF 3.1'
TERMS = 'https://www.gleif.org/en/meta/lei-data-terms-of-use'
SOURCE_KEYS = {'authority', 'endpoint', 'retrieved', 'source_version', 'licence',
               'licence_url', 'terms_url', 'attribution', 'modifications', 'personal_data', 'entity_identity_source'}
EVIDENCE_KEYS = {'authority', 'source_url', 'retrieved', 'gleif'}
RECORD_KEYS = {'lei', 'legal_name', 'legal_form', 'entity_status', 'registration_status',
               'initial_registration_date', 'last_update_date', 'source_version',
               'golden_copy_publish_date', 'observed_at'}


def require(condition, message):
    if not condition:
        raise ValueError(message)


def timestamp(value):
    require(isinstance(value, str) and re.fullmatch(r'[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?Z', value), 'Real UTC timestamp required')
    return datetime.fromisoformat(value.replace('Z', '+00:00'))


def residue(lei):
    alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'
    return int(''.join(str(alphabet.index(c)) for c in lei)) % 97


def build(capture):
    require(isinstance(capture, dict) and set(capture) == {'schema_version', 'source', 'observations'} and capture['schema_version'] == 1, 'Exact LEI capture schema required')
    source = capture['source']
    require(isinstance(source, dict) and set(source) == SOURCE_KEYS, 'Minimal complete GLEIF source required')
    for key, expected in {'authority': 'Global Legal Entity Identifier Foundation (GLEIF)', 'endpoint': ENDPOINT,
                          'source_version': VERSION, 'licence': 'CC0-1.0',
                          'licence_url': 'https://creativecommons.org/publicdomain/zero/1.0/', 'terms_url': TERMS}.items():
        require(source.get(key) == expected, 'GLEIF source identity/terms mismatch: ' + key)
    for key in ['attribution', 'modifications', 'personal_data', 'entity_identity_source']:
        require(isinstance(source[key], str) and source[key].strip(), 'Nonempty attribution/privacy source required')
    timestamp(source['retrieved'])
    rows = capture['observations']
    require(isinstance(rows, list) and len(rows) == 3, 'All three fixed legal organisations required')
    values, evidence = [], {}
    for observation, (lei, name, form) in zip(rows, APPROVED):
        require(isinstance(observation, dict) and set(observation) == EVIDENCE_KEYS, 'Exact minimal GLEIF observation required')
        record = observation['gleif']
        require(isinstance(record, dict) and set(record) == RECORD_KEYS, 'Exact selected GLEIF fields required')
        require(observation['authority'] == 'gleif' and observation['source_url'] == ENDPOINT + '/' + lei, 'Exact issuer record URL required')
        require((record['lei'], record['legal_name'], record['legal_form']) == (lei, name, form), 'Fixed observed legal organisation correspondence required')
        require(record['entity_status'] == 'ACTIVE' and record['registration_status'] == 'ISSUED', 'Separately observed entity/registration status required')
        require(record['source_version'] == VERSION, 'Exact API/CDF source version required')
        observed = timestamp(observation['retrieved'])
        require(record['observed_at'] == observation['retrieved'], 'One actual observation time required')
        initial = timestamp(record['initial_registration_date'])
        updated = timestamp(record['last_update_date'])
        published = timestamp(record['golden_copy_publish_date'])
        require(initial <= updated <= observed and initial <= published <= observed, 'Impossible GLEIF reference-data chronology')
        require(residue(lei) == 1, 'Independent complete LEI modulo97 control failed')
        require(lei not in evidence, 'Duplicate GLEIF observation')
        values.append(lei)
        evidence[lei] = observation
    require(source['retrieved'] == max(row['retrieved'] for row in rows), 'Source retrieval time must equal the latest retained observation')
    return {'identifier': 'Stdnum\\Global\\Lei', 'country': None, 'scheme': 'global',
            'expectation': 'issued', 'source': source, 'values': values, 'evidence': evidence}


def acquire(source):
    def observe(approved):
        lei, name, form = approved
        url = ENDPOINT + '/' + lei
        query = urllib.parse.urlencode({'fields[lei-records]': 'lei,entity,registration'})
        with urllib.request.urlopen(url + '?' + query, timeout=30) as response:
            require(response.status == 200, 'Successful public GLEIF response required')
            data = json.load(response)
        observed = datetime.now(timezone.utc).isoformat(timespec='microseconds').replace('+00:00', 'Z')
        item = data['data']
        attributes = item['attributes']
        entity, registration = attributes['entity'], attributes['registration']
        require(item['id'] == attributes['lei'] == lei, 'GLEIF returned the wrong identifier')
        require((entity['legalName']['name'], entity['legalForm']['id']) == (name, form), 'Fixed public legal organisation changed')
        return {'authority': 'gleif', 'source_url': url, 'retrieved': observed,
                'gleif': {'lei': attributes['lei'], 'legal_name': entity['legalName']['name'],
                          'legal_form': entity['legalForm']['id'], 'entity_status': entity['status'],
                          'registration_status': registration['status'],
                          'initial_registration_date': registration['initialRegistrationDate'],
                          'last_update_date': registration['lastUpdateDate'], 'source_version': VERSION,
                          'golden_copy_publish_date': data['meta']['goldenCopy']['publishDate'], 'observed_at': observed}}
    rows = list(ThreadPoolExecutor(3).map(observe, APPROVED))
    source = source.copy()
    source['retrieved'] = max(row['retrieved'] for row in rows)
    return {'schema_version': 1, 'source': source, 'observations': rows}


def render(value):
    return (json.dumps(value, indent=2, ensure_ascii=False) + '\n').encode()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    here = Path(__file__).resolve().parent
    parser.add_argument('--capture', type=Path, default=here / 'captures/global-lei-gleif.json')
    parser.add_argument('--output', type=Path, default=here.parent / 'corpora/global-lei-issued.json')
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--acquire', action='store_true')
    args = parser.parse_args()
    require(not (args.check and args.acquire), 'Check mode is strictly offline')
    capture = json.loads(args.capture.read_bytes())
    if args.acquire:
        capture = acquire(capture['source'])
        build(capture)
        args.capture.write_bytes(render(capture))
    expected = render(build(capture))
    if args.check:
        require(args.output.is_file() and args.output.read_bytes() == expected, 'GLEIF corpus missing or stale')
    else:
        args.output.write_bytes(expected)
    print('GLEIF LEI corpus: three fixed public legal organisations, independent control, dated separate statuses')


if __name__ == '__main__':
    main()
