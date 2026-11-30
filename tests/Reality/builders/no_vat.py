#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build the bounded Norwegian corporate VAT corpus from reviewed Brreg captures.

Offline reproducible build (ordinary tests never access the network):
  python3 no_vat.py --capture captures/no-vat-brreg.json --output /tmp/no-vat.json
Explicit bounded acquisition (only the three prequalified corporate queries):
  python3 no_vat.py --acquire --capture /new/capture.json --output /new/no-vat.json
The target capture must not exist during acquisition. Only projected corporate
fields are retained. Any changed approved population/status fails qualification;
no fabricated historical/current status replaces the dated committed observation.
"""

import argparse
from datetime import datetime, timezone
import hashlib
import json
from pathlib import Path
import re
import urllib.request

ENDPOINT = 'https://data.brreg.no/enhetsregisteret/api/enheter'
MEDIA = 'application/vnd.brreg.enhetsregisteret.enhet.v2+json;charset=UTF-8'
LICENCE = 'https://data.norge.no/nlod/no/2.0'
SELECTION = [('AS', True, ['810034882', '810094532']),
             ('ASA', True, ['811413682', '812206222']),
             ('AS', False, ['810059672'])]


def query(form, status, size):
    return (f'{ENDPOINT}?organisasjonsform={form}&registrertIMvaregisteret='
            f'{str(status).lower()}&size={size}&page=0&sort=organisasjonsnummer,ASC')


def require(condition, message):
    if not condition:
        raise ValueError(message)


def utc(value):
    require(isinstance(value, str) and re.fullmatch(
        r'[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(\.[0-9]{1,6})?Z', value), 'UTC observation required')
    datetime.fromisoformat(value.replace('Z', '+00:00'))
    return value


def metadata():
    return {
        'authority': 'Brønnøysundregistrene', 'endpoint': ENDPOINT,
        'api_media_type': MEDIA, 'licence': 'NLOD-2.0', 'licence_url': LICENCE,
        'attribution': 'Contains data from Brønnøysundregistrene under NLOD 2.0; no endorsement implied.',
        'modifications': 'Bounded AS/ASA selection and minimal field projection; MVA canonical notation is derived locally.',
    }


def project_response(data, form, status, size):
    """Project an actual page only after corporate/status/pagination qualification."""
    require(isinstance(data, dict), 'Object response required')
    page = data.get('page')
    require(isinstance(page, dict), 'Pagination missing')
    require(type(page.get('number')) is int and page['number'] == 0, 'Wrong page')
    require(type(page.get('size')) is int and page['size'] == size, 'Wrong page size')
    require(type(page.get('totalElements')) is int and page['totalElements'] >= size, 'Truncated acquisition')
    require(type(page.get('totalPages')) is int and page['totalPages'] > 0, 'Truncated pagination')
    rows = data.get('_embedded', {}).get('enheter')
    require(isinstance(rows, list) and len(rows) == size, 'Empty or truncated acquisition')
    result = []
    for row in rows:
        require(isinstance(row, dict), 'Record object required')
        number = row.get('organisasjonsnummer')
        require(isinstance(number, str) and re.fullmatch('[0-9]{9}', number), 'Exact nine-digit string required')
        legal_form = row.get('organisasjonsform', {}).get('kode')
        require(legal_form == form and legal_form in ['AS', 'ASA'], 'Corporate AS/ASA required')
        require(row.get('registrertIMvaregisteret') is status, 'Strict observed VAT status required')
        source_url = row.get('_links', {}).get('self', {}).get('href')
        require(source_url == ENDPOINT + '/' + number, 'Official source correspondence required')
        result.append({'organisasjonsnummer': number, 'organisasjonsform': legal_form,
                       'registrertIMvaregisteret': row['registrertIMvaregisteret'], 'source_url': source_url})
    require(len({r['organisasjonsnummer'] for r in result}) == size, 'Duplicate organisation')
    return dict(page), result


def acquire():
    capture = metadata()
    capture['pages'] = []
    for form, status, approved in SELECTION:
        request_url = query(form, status, len(approved))
        request = urllib.request.Request(request_url, headers={'Accept': MEDIA})
        with urllib.request.urlopen(request, timeout=30) as response:
            require(response.status == 200, 'HTTP 200 required')
            raw = response.read()
            http_date = response.headers.get('Date')
            content_type = response.headers.get('Content-Type')
        retrieved = datetime.now(timezone.utc).isoformat().replace('+00:00', 'Z')
        page, rows = project_response(json.loads(raw), form, status, len(approved))
        capture['pages'].append({'request_url': request_url, 'retrieved': retrieved,
            'http_status': 200, 'http_date': http_date, 'content_type': content_type,
            'response_sha256': hashlib.sha256(raw).hexdigest(), 'page': page, 'rows': rows})
    return capture


def build(capture):
    require(isinstance(capture, dict), 'Capture object required')
    expected_meta = metadata()
    for key in ['authority', 'endpoint', 'api_media_type', 'licence', 'licence_url']:
        require(capture.get(key) == expected_meta[key], f'Unsafe source {key}')
    for key in ['attribution', 'modifications']:
        require(isinstance(capture.get(key), str) and capture[key].strip(), f'Missing source {key}')
    pages = capture.get('pages')
    require(isinstance(pages, list) and len(pages) == 3, 'Three bounded query pages required')
    values, evidence, seen = [], {}, set()
    for page, (form, status, approved) in zip(pages, SELECTION):
        require(page.get('request_url') == query(form, status, len(approved)), 'Unapproved query')
        require(page.get('http_status') == 200, 'HTTP 200 required')
        require(isinstance(page.get('response_sha256'), str) and re.fullmatch('[0-9a-f]{64}', page['response_sha256']), 'Response digest required')
        observed = utc(page.get('retrieved'))
        rows = page.get('rows')
        require(isinstance(rows, list), 'Rows required')
        require(all(isinstance(row, dict) and set(row) == {
            'organisasjonsnummer', 'organisasjonsform', 'registrertIMvaregisteret', 'source_url'} for row in rows),
            'Only minimal captured corporate fields are permitted')
        # Reuse the public-page validator over minimal actually captured fields.
        reconstructed = {'page': page.get('page'), '_embedded': {'enheter': [
            {'organisasjonsnummer': row.get('organisasjonsnummer'),
             'organisasjonsform': {'kode': row.get('organisasjonsform')},
             **({'registrertIMvaregisteret': row['registrertIMvaregisteret']} if 'registrertIMvaregisteret' in row else {}),
             '_links': {'self': {'href': row.get('source_url')}}} for row in rows]}}
        _, checked = project_response(reconstructed, form, status, len(approved))
        require([row['organisasjonsnummer'] for row in checked] == approved,
                'Approved corporate population changed; preserve previous dated evidence and review the new observation')
        for row in checked:
            number = row['organisasjonsnummer']
            require(number not in seen, 'Duplicate organisation across queries')
            seen.add(number)
            # Independent equation, not a call to the PHP implementation.
            require(sum(int(d) * w for d, w in zip(number, [3, 2, 7, 6, 5, 4, 3, 2, 1])) % 11 == 0,
                    'Independent Norwegian control equation failed')
            if not status:
                continue  # Retained status-negative corporate control, never issued-positive VAT evidence.
            value = number + 'MVA'
            values.append(value)
            evidence[value] = {'authority': 'brreg', 'source_url': row['source_url'], 'retrieved': observed,
                'brreg': {'organisasjonsnummer': number, 'organisasjonsform': form,
                          'registrertIMvaregisteret': True, 'observed_at': observed}}
    require(len(values) == 4 and len(evidence) == 4, 'Four qualified issued corporate observations required')
    source = {key: capture[key] for key in expected_meta}
    source['retrieved'] = pages[1]['retrieved']
    source['fetched'] = pages[1]['retrieved']
    source['personal_data'] = 'Four corporate AS/ASA entities only; no sole traders, role/person endpoints, addresses or personal identifiers.'
    source['method'] = 'Two approved filtered queries with two AS and two ASA VAT-positive records; exact response fields independently qualified. Canonical MVA text is derived locally.'
    source['adjudication'] = 'Timestamped register observations, not perpetual registration proof. Parsing and Faker provide structural formation only; no current-status or holder-form inference.'
    return {'identifier': 'Stdnum\\NO\\Vat', 'country': 'NO', 'expectation': 'issued',
            'source': source, 'values': values, 'evidence': evidence}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--capture', type=Path, required=True)
    parser.add_argument('--output', type=Path, required=True)
    parser.add_argument('--acquire', action='store_true')
    args = parser.parse_args()
    if args.acquire:
        require(not args.capture.exists(), 'Refusing to overwrite a dated capture')
        capture = acquire()
        args.capture.parent.mkdir(parents=True, exist_ok=True)
        args.capture.write_text(json.dumps(capture, ensure_ascii=False, indent=4) + '\n')
    else:
        capture = json.loads(args.capture.read_text())
    corpus = build(capture)
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(corpus, ensure_ascii=False, indent=4) + '\n')
    print('Built four qualified Brreg corporate VAT observations; one false-status corporate control excluded. No live validation or generated-number lookup.')


if __name__ == '__main__':
    main()
