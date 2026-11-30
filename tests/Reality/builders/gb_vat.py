#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build three fixed corporate GB VAT observations from public HMRC HTML results.

Offline: gb_vat.py --capture captures/gb-vat-hmrc.json --output /tmp/gb-vat.json
Optional bounded refresh: add --acquire and use new capture/output paths.
No API credentials, authenticated API, requester VAT, synthetic number or personal
record is used. Only the normal public HTML form is submitted, once per fixed
corporate observation. Raw pages/cookies/CSRF/addresses are never retained.
"""
import argparse
from datetime import datetime, timezone
import hashlib
import html
from http.cookiejar import CookieJar
import json
from pathlib import Path
import re
import urllib.parse
import urllib.request

ENDPOINT = 'https://www.tax.service.gov.uk/check-vat-number/enter-vat-details'
RESULT = 'https://www.tax.service.gov.uk/check-vat-number/known'
AUTHORITY = 'HM Revenue & Customs (HMRC), public Check a UK VAT number service'
METHOD = 'public HTML form; unverified search; no requester VAT or authentication'
ATTRIBUTION = 'Contains minimal factual observations from HM Revenue & Customs and Companies House, with retrieval times recorded per observation. Crown copyright acknowledged. Corporate publisher URLs are discovery attribution only.'
REUSE = 'Three isolated public corporate VAT/holder facts and matching Companies House identity/form facts; minimal factual extraction, no substantial register extract, page prose, logos or personal records. HMRC service footer offers OGL v3.0 except where otherwise stated; no blanket licence for corporate publisher content or the VAT register is asserted.'
MODIFICATIONS = 'Retained only VAT number, registered corporate name, result heading, retrieval/display times, public URLs, Companies House number/name/type and response digests. Addresses, session state and all other response fields discarded.'
PRIVACY = 'Three public/private limited companies only; no sole traders, officers, addresses, roles, requester VAT or personal records.'
# Independently published corporate discoveries. HMRC and Companies House names
# remain separate observed fields; LTD versus LIMITED is never silently rewritten.
APPROVED = [
    ('220430231', 'TESCO PLC', '00445790', 'TESCO PLC', 'Public limited Company', 'https://www.tesco.com/shop/zone/general-terms-and-conditions'),
    ('232457280', 'JOHN LEWIS PLC', '00233462', 'JOHN LEWIS PLC', 'Public limited Company', 'https://www.johnlewispartnership.co.uk/site-services/contact-us'),
    ('243170002', 'ROYAL MAIL GROUP LTD', '04138203', 'ROYAL MAIL GROUP LIMITED', 'Private limited Company', 'https://www.parcelforce.com/conditions-of-carriage'),
]
SOURCE_KEYS = {'authority', 'endpoint', 'method', 'attribution', 'reuse_basis', 'modifications', 'personal_data'}
ROW_KEYS = {'vat_number', 'registered_name', 'result_heading', 'result_url', 'http_status', 'checked_at_display', 'retrieved', 'response_sha256', 'company_number', 'company_name', 'company_type', 'company_url', 'company_retrieved', 'company_response_sha256', 'publisher_url'}


def require(condition, message):
    if not condition:
        raise ValueError(message)


def clean(value):
    return re.sub(r'\s+', ' ', html.unescape(re.sub('<[^>]+>', ' ', value))).strip()


def one(pattern, body):
    matches = re.findall(pattern, body, flags=re.S)
    require(len(matches) == 1, 'Exactly one identified source field required')
    return clean(matches[0])


def timestamp(value):
    require(isinstance(value, str) and re.fullmatch(r'[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(\.[0-9]{1,6})?Z', value), 'UTC observation required')
    return datetime.fromisoformat(value.replace('Z', '+00:00'))


def display_timestamp(value):
    require(isinstance(value, str), 'Displayed search time required')
    match = re.fullmatch(r'Search completed on ([0-9]{1,2} [A-Z][a-z]+ [0-9]{4} at [0-9]{1,2}:[0-9]{2}[ap]m) \(GMT\)\.', value)
    require(match is not None, 'Exact HMRC displayed search time required')
    return datetime.strptime(match[1], '%d %B %Y at %I:%M%p').replace(tzinfo=timezone.utc)


def source():
    return dict(authority=AUTHORITY, endpoint=ENDPOINT, method=METHOD, attribution=ATTRIBUTION,
                reuse_basis=REUSE, modifications=MODIFICATIONS, personal_data=PRIVACY)


def company_url(company):
    return 'https://find-and-update.company-information.service.gov.uk/company/' + company


def project_hmrc_html(page, approved):
    number, name = approved[:2]
    row = dict(result_heading=one(r'<h1[^>]*>(.*?)</h1>', page),
               vat_number=one(r'<b class="bold">(.*?)</b>', page),
               registered_name=one(r'Registered business name</h3>\s*<p[^>]*>(.*?)</p>', page),
               checked_at_display=one(r'(Search completed on [^<]+)', page))
    require(row['result_heading'] == 'Valid UK VAT number', 'Strict public positive result required')
    require(row['vat_number'] == number and row['registered_name'] == name, 'Exact returned VAT/holder correspondence required')
    display_timestamp(row['checked_at_display'])
    return row


def acquire():
    rows = []
    for approved in APPROVED:
        number, _, company, company_name, form, publisher = approved
        with urllib.request.urlopen(company_url(company), timeout=30) as response:
            require(response.status == 200 and response.url == company_url(company), 'Exact official corporate record required')
            raw = response.read()
        text = raw.decode('utf-8')
        name = one(r'<h1[^>]*>(.*?)</h1>', text)
        kind = one(r'Company type\s*</dt>\s*<dd[^>]*>(.*?)</dd>', text)
        require(name == company_name and kind == form, 'Fixed corporate identity/form changed')
        observed_company = datetime.now(timezone.utc).isoformat().replace('+00:00', 'Z')
        company_digest = hashlib.sha256(raw).hexdigest()
        opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(CookieJar()))
        with opener.open(ENDPOINT, timeout=30) as response:
            require(response.status == 200 and response.url == ENDPOINT, 'Public form front door required')
            text = response.read().decode('utf-8')
        action = one(r'<form method="POST" novalidate action="([^"]+)">', text)
        require(action == '/check-vat-number/enter-vat-details', 'Public form action changed')
        token = one(r'<input type="hidden" name="csrfToken" value="([^"]+)"', text)
        data = urllib.parse.urlencode({'csrfToken': token, 'target': number}).encode('ascii')
        with opener.open(urllib.request.Request(ENDPOINT, data=data, method='POST'), timeout=30) as response:
            require(response.status == 200 and response.url == RESULT, 'Exact public HTML result required')
            raw = response.read()
        row = project_hmrc_html(raw.decode('utf-8'), approved)
        row.update(result_url=RESULT, http_status=200, retrieved=datetime.now(timezone.utc).isoformat().replace('+00:00', 'Z'),
                   response_sha256=hashlib.sha256(raw).hexdigest(), company_number=company, company_name=name,
                   company_type=kind, company_url=company_url(company), company_retrieved=observed_company,
                   company_response_sha256=company_digest, publisher_url=publisher)
        rows.append(row)
    return dict(**source(), observations=rows)


def build(capture):
    require(isinstance(capture, dict) and set(capture) == SOURCE_KEYS | {'observations'}, 'Minimal attributed public HMRC capture required')
    require(all(capture.get(key) == value for key, value in source().items()), 'Qualified source identity, reuse and attribution required')
    rows = capture['observations']
    require(isinstance(rows, list) and len(rows) == len(APPROVED), 'All three fixed corporate observations required')
    values, evidence = [], {}
    for row, approved in zip(rows, APPROVED):
        number, name, company, company_name, form, publisher = approved
        require(isinstance(row, dict) and set(row) == ROW_KEYS, 'Minimal complete corporate projection required')
        require(row['vat_number'] == number and row['registered_name'] == name, 'Fixed HMRC VAT/holder identity required')
        require(row['company_number'] == company and row['company_name'] == company_name and row['company_type'] == form, 'Fixed Companies House identity/form required')
        require(row['publisher_url'] == publisher and row['company_url'] == company_url(company), 'Corporate source correspondence required')
        require(row['result_url'] == RESULT and row['result_heading'] == 'Valid UK VAT number' and type(row['http_status']) is int and row['http_status'] == 200, 'Strict public HMRC positive observation required')
        retrieved = timestamp(row['retrieved'])
        timestamp(row['company_retrieved'])
        checked = display_timestamp(row['checked_at_display'])
        require(checked.date() == retrieved.date() and checked <= retrieved, 'Displayed check and retrieval remain distinct same-day observations')
        for key in ['response_sha256', 'company_response_sha256']:
            require(isinstance(row[key], str) and re.fullmatch('[0-9a-f]{64}', row[key]), 'Actual response digest required')
        # Independent full equation over issuer-confirmed numeric observations;
        # no production validator/Faker is invoked to build this evidence.
        weighted = sum(int(d) * w for d, w in zip(number[:7], [8, 7, 6, 5, 4, 3, 2]))
        pair = int(number[7:])
        require((weighted + pair) % 97 == 0 or (weighted + pair + 55) % 97 == 0, 'Independent full numeric checksum disagrees')
        value = 'GB' + number
        values.append(value)
        record = {key: row[key] for key in ['vat_number', 'registered_name', 'checked_at_display', 'company_number', 'company_name', 'company_type', 'company_url', 'company_retrieved']}
        record.update(valid=True, observed_at=row['retrieved'])
        evidence[value] = dict(authority='hmrc-public-vat', source_url=RESULT, retrieved=row['retrieved'], hmrc=record)
    provenance = source()
    provenance['retrieved'] = max(row['retrieved'] for row in rows)
    return dict(identifier='Stdnum\\GB\\Vat', country='GB', expectation='issued', source=provenance, values=values, evidence=evidence)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--capture', type=Path, required=True)
    parser.add_argument('--output', type=Path, required=True)
    parser.add_argument('--acquire', action='store_true')
    args = parser.parse_args()
    if args.acquire:
        require(not args.capture.exists() and not args.output.exists(), 'Preserve existing dated observations; acquire to new paths')
        capture = acquire()
    else:
        capture = json.loads(args.capture.read_text())
    corpus = build(capture)
    if args.acquire:
        args.capture.parent.mkdir(parents=True, exist_ok=True)
        args.capture.write_text(json.dumps(capture, ensure_ascii=False, indent=4) + '\n')
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(corpus, ensure_ascii=False, indent=4) + '\n')
    print('3 fixed public HMRC corporate VAT observations qualified; offline evidence only')


if __name__ == '__main__':
    main()
