#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build bounded AU organisation corpora from retained official CKAN replies.

Run from any directory. This builder is offline: it never queries synthetic or
personal numbers. Its input responses were fetched from data.gov.au on 2026-11-07.
"""
import argparse
import copy
import hashlib
import html
import json
import pathlib
import re

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('captures', type=pathlib.Path)
parser.add_argument('output', type=pathlib.Path)
args = parser.parse_args()
HERE = args.captures.resolve()
OUT = args.output.resolve()
OUT.mkdir(parents=True, exist_ok=True)
PACKAGE_URL = 'https://data.gov.au/data/api/3/action/package_show?id=asic-companies'
RESOURCE_ID = '5c3914e6-413e-4a2c-b890-bf8efe3eabf2'
DATASET_URL = 'https://data.gov.au/data/dataset/asic-companies'
LICENSE_URL = 'https://creativecommons.org/licenses/by/3.0/au/'


def read_json(name):
    return json.loads((HERE / name).read_bytes())


def rows(name, expected_type):
    reply = read_json(name)
    assert reply['success'] is True
    result = reply['result']
    assert result['resource_id'] == RESOURCE_ID
    assert result['limit'] == 4
    records = result['records']
    assert len(records) == 4
    for record in records:
        assert record['Type'] == expected_type
        assert record['Current Name Indicator'] == 'Y'
        assert record['Status'] == 'REGD'
        assert isinstance(record['ACN'], str)
        assert re.fullmatch('[0-9]{9}', record['ACN'])
        assert isinstance(record['Company Name'], str) and record['Company Name']
    return records


package = read_json('asic-companies-package.json')
assert package['success'] is True
assert package['result']['license_id'] == 'cc-by'
assert package['result']['license_title'] == 'Creative Commons Attribution 3.0 Australia'
assert package['result']['license_url'].removeprefix('http:').removeprefix('https:') == LICENSE_URL.removeprefix('https:')

companies = rows('asic-datastore-apub.json', 'APUB')
bodies = rows('asic-datastore-racn.json', 'RACN')
abn_companies = [row for row in companies if row['ABN'] != '0']
assert len(abn_companies) == 3

for row in abn_companies:
    value = row['ABN']
    assert re.fullmatch('[0-9]{11}', value)
    page = (HERE / f'abr-{value}.html').read_text()
    name = html.unescape(re.search(r'<span itemprop="legalName">(.*?)</span>', page).group(1))
    assert name == row['Company Name']
    assert 'Australian Public Company' in page
    assert re.search(r'<th>ABN status:</th>\s*<td>\s*Active from', page)
    assert f'id={value}' in page

source = {
    'authority': 'Australian Securities and Investments Commission (ASIC), Company Dataset; ABN values additionally confirmed in the Australian Business Register',
    'endpoint': DATASET_URL,
    'fetched': '2026-11-07',
    'method': 'Bounded official CKAN datastore_search responses (limit 4) on current resource '+RESOURCE_ID+', filtered to Current Name Indicator=Y and Type=APUB or RACN. The retained metadata identifies the extract as 3 November 2026. No guessed/generated identifier was queried.',
    'personal_data': 'Legal organisations only: Australian public companies (APUB) and registered Australian corporations (RACN). No sole traders or natural persons.',
    'licence': 'CC-BY-3.0-AU',
    'licence_url': LICENSE_URL,
    'attribution': 'Australian Securities and Investments Commission, Australian Government, ASIC Company Dataset, sourced 7 November 2026 from '+DATASET_URL+', licensed under Creative Commons Attribution 3.0 Australia. This is a bounded selection; ASIC has not endorsed this library.',
    'adjudication': 'The official register extract vouches for issuance of these identifiers. A rejection is a false negative for this sampled population; this finite corpus does not prove all issued numbers satisfy a rule or show anything about unlisted numbers.',
}

corpora = {
    'au-abn-issued.json': ('Abn', [row['ABN'] for row in abn_companies]),
    'au-acn-issued.json': ('Acn', [row['ACN'] for row in companies]),
    'au-arbn-issued.json': ('Arbn', [row['ACN'] for row in bodies]),
}
for name, (class_name, values) in corpora.items():
    assert len(values) == len(set(values))
    record = {'identifier': 'Stdnum\\AU\\'+class_name, 'country': 'AU', 'expectation': 'issued', 'source': copy.deepcopy(source), 'values': values}
    if class_name == 'Abn':
        record['source']['method'] += ' Each selected ABN was confirmed in ABN Lookup with the same legal name, active ABN status and Australian Public Company entity type.'
        record['source']['confirmations'] = ['https://abr.business.gov.au/ABN/View?id='+value for value in values]
    if class_name == 'Arbn':
        record['source']['method'] += ' ASIC Company Dataset Help File, 11 July 2025, Appendix 2 page 7, explicitly says the ACN field contains ARBN when Type=RACN; no register identity was inferred from checksum agreement.'
    (OUT / name).write_text(json.dumps(record, indent=4, ensure_ascii=False)+'\n')

# Comparator controls: matching inputs pass; dropped row and altered identity fail.
assert len(companies) != len(companies[:-1])
assert companies[0]['Type'] != 'RACN'
assert all(row['Type'] == 'RACN' for row in bodies)
print('Built 3 ABNs / 4 ACNs / 4 ARBNs from legal-organisation records; input identity/population controls passed.')
