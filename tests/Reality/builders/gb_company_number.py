#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Replay twelve fixed Companies House legal-entity registration observations.

Offline: gb_company_number.py --check
Explicit bounded acquisition (new paths only): gb_company_number.py --acquire
    --capture /new/capture.json --output /new/corpus.json
Only name, CH number, company type, official URL, UTC and response digest survive.
Never request officers, personal records, documents, generated values or bulk data.
"""
import argparse
from datetime import datetime, timezone
import hashlib
import html
import json
from pathlib import Path
import re
import urllib.request

AUTHORITY = 'Companies House, Find and update company information'
ENDPOINT = 'https://find-and-update.company-information.service.gov.uk/company/'
REUSE = 'https://www.gov.uk/government/publications/companies-house-accreditation-to-information-fair-traders-scheme/public-task-copyright-and-crown-copyright'
APPROVED = [
    ('00445790', 'TESCO PLC', 'Public limited Company'),
    ('12674479', 'AWESOME BULLYZ LTD', 'Private limited Company'),
    ('SC002180', 'SCOTTISH NAVIGATION COMPANY LIMITED', 'Private limited Company'),
    ('NI001062', 'SHORT BROTHERS PLC', 'Public limited Company'),
    ('OC307847', 'DLA PIPER UK LLP', 'Limited liability partnership'),
    ('SO300380', 'BURNESS PAULL LLP', 'Limited liability partnership'),
    ('NC000001', 'HUTCHESON IRVINE PARTNERSHIP LLP', 'Limited liability partnership'),
    ('LP007418', 'SEVEN (UK)', 'Limited partnership'),
    ('FC020152', 'PIONEER INTERNATIONAL OVERSEAS CORPORATION', 'Overseas company'),
    ('R0000001', 'A&D THORNTON LIMITED', 'Private limited Company'),
    ('SL00911A', 'GARDEN HOUSE NURSERY (THE)', 'Limited partnership'),
    ('IP00525R', 'CO-OPERATIVE GROUP LIMITED', 'Registered society'),
]
ROW_KEYS = {'company_number', 'name', 'company_type', 'source_url', 'observed_at', 'response_sha256'}


def require(condition, message):
    if not condition:
        raise ValueError(message)


def source_url(number):
    require(number in [row[0] for row in APPROVED], 'Unapproved Companies House lookup forbidden')
    return ENDPOINT + number


def clean(value):
    return ' '.join(html.unescape(re.sub('<[^>]+>', ' ', value)).split())


def one_match(pattern, page, label):
    matches = re.findall(pattern, page, flags=re.S)
    require(len(matches) == 1, 'Exactly one labelled ' + label + ' required')
    return clean(matches[0])


def project_html(page, approved):
    require(isinstance(page, str), 'HTML text required')
    number, name, company_type = approved
    actual_number = one_match(r'<p\b[^>]*id="company-number"[^>]*>\s*Company number\s*<strong>([^<>]+)</strong>', page, 'company number')
    actual_name = one_match(r'<h1\b[^>]*>(.*?)</h1>', page, 'company name')
    actual_type = one_match(r'<span\b[^>]*id="company-type-value"[^>]*>(.*?)</span>', page, 'company type')
    require(actual_number == number, 'Returned CH number identity mismatch')
    require(actual_name == name, 'Fixed corporate name changed')
    require(actual_type == company_type, 'Fixed corporate registration category changed')
    return {'company_number': actual_number, 'name': actual_name, 'company_type': actual_type}


def timestamp(value):
    require(isinstance(value, str) and re.fullmatch(r'[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(\.[0-9]{1,6})?Z', value), 'UTC observation timestamp required')
    datetime.fromisoformat(value.replace('Z', '+00:00'))
    return value


def acquire():
    records = []
    for approved in APPROVED:
        url = source_url(approved[0])
        with urllib.request.urlopen(urllib.request.Request(url, headers={'Accept': 'text/html'}), timeout=30) as response:
            require(response.status == 200 and response.url == url, 'Exact official overview response required')
            raw = response.read()
        row = project_html(raw.decode('utf-8'), approved)
        row.update(source_url=url, observed_at=datetime.now(timezone.utc).isoformat().replace('+00:00', 'Z'),
                   response_sha256=hashlib.sha256(raw).hexdigest())
        records.append(row)
    return {'authority': AUTHORITY, 'records': records}


def build(capture):
    require(isinstance(capture, dict) and set(capture) == {'authority', 'records'}, 'Only minimal CH capture fields permitted')
    require(capture['authority'] == AUTHORITY, 'Companies House source identity required')
    records = capture['records']
    require(isinstance(records, list) and len(records) == len(APPROVED), 'All twelve fixed corporate records required')
    for row, (number, name, company_type) in zip(records, APPROVED):
        require(isinstance(row, dict) and set(row) == ROW_KEYS, 'Only minimal corporate observation fields permitted')
        require((row['company_number'], row['name'], row['company_type']) == (number, name, company_type), 'Fixed corporate record correspondence required')
        require(row['source_url'] == source_url(number), 'Exact official corporate overview URL required')
        timestamp(row['observed_at'])
        require(isinstance(row['response_sha256'], str) and re.fullmatch('[0-9a-f]{64}', row['response_sha256']), 'Actual response digest required')
    return {
        'identifier': 'Stdnum\\GB\\CompanyNumber',
        'country': 'GB',
        'expectation': 'issued',
        'source': {
            'authority': AUTHORITY,
            'endpoint': ENDPOINT,
            'fetched': max(row['observed_at'] for row in records),
            'method': 'Twelve fixed public legal-entity overview records, with labelled company number, exact name and company type read independently. No search-result population, bulk download or generated-number lookup.',
            'personal_data': 'Legal-entity registration records only. No officers, PSCs, natural-person identifiers, role records, home addresses, dates of birth, contacts or documents retained.',
            'attribution': 'Companies House, Find and update company information; bounded factual selection and field projection. No Companies House endorsement implied.',
            'reuse_basis': 'Minimal factual registration observations. Companies House public-task/copyright guidance distinguishes Crown-authored material from statutory public-register disclosure; no blanket OGL licence for the register or third-party documents is asserted. Selection, metadata and builder are MIT.',
            'reuse_source': REUSE,
            'modifications': 'Selected twelve records and retained only company number, corporate name, registration category, official URL, observation UTC and response digest. No raw page or third-party filing is redistributed.',
            'adjudication': 'Point-in-time CH registration representation only, including a CH-indexed registered-society stub directing readers to FCA. Does not establish current active status, legal form from digits, incorporation eligibility, tax registration or complete historical coverage. FC is the CH number, never the foreign home-register number.',
        },
        'values': [row['company_number'] for row in records],
        'observations': records,
    }


def encoded(value):
    return (json.dumps(value, ensure_ascii=False, indent=4) + '\n').encode()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    directory = Path(__file__).resolve().parent
    parser.add_argument('--capture', type=Path, default=directory / 'captures/gb-company-number-ch.json')
    parser.add_argument('--output', type=Path, default=directory.parent / 'corpora/gb-company-number-issued.json')
    parser.add_argument('--acquire', action='store_true')
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    require(not (args.acquire and args.check), 'Acquisition and offline check are distinct operations')
    if args.acquire:
        require(not args.capture.exists() and not args.output.exists(), 'Acquisition must preserve existing dated observations; choose new capture and output paths')
        capture = acquire()
        corpus = build(capture)
        args.capture.write_bytes(encoded(capture))
        args.output.write_bytes(encoded(corpus))
    else:
        corpus = build(json.loads(args.capture.read_bytes()))
        if args.check:
            require(args.output.read_bytes() == encoded(corpus), 'Committed CH corpus differs from its complete minimal capture')
        else:
            args.output.write_bytes(encoded(corpus))
    print('Companies House corporate corpus: 12 complete observations; offline check passed' if args.check else 'Companies House corporate corpus: 12 complete observations written')


if __name__ == '__main__':
    main()
