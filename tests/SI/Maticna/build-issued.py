#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build four minimal corporate specimens from the issuer's published manual.

This fetches a fixed documentation PDF, never a registry request or identifier
query. Requires pdftotext. --pdf permits replay from the independently fetched
publication; --self-test proves the identity/value guards before acquisition.
"""
import argparse
import datetime
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import urllib.request

URL = 'https://www.ajpes.si/Doc/AJPES/Za_razvijalce/restPrsInfo_Documentation_for_DevOps.pdf'
VALUES = ['5048664000', '5048664004', '5048664026', '5048664028']
LIMIT = 5 * 1024 * 1024


def qualify(text):
    if not all(marker in text for marker in ['Manual for REST API restPrsInfo', 'Last update: January 2026', 'registration number (i.e. matična številka in Slovene)']):
        raise ValueError('Unexpected issuer document identity/version')
    for value in VALUES:
        if not re.search(r'FRUCTAL.{0,180}?"maticna"\s*:\s*"' + value + '"', text, re.S):
            raise ValueError('Missing labelled corporate specimen: ' + value)
    return VALUES.copy()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', type=Path)
    parser.add_argument('--pdf', type=Path)
    parser.add_argument('--self-test', action='store_true')
    args = parser.parse_args()
    if args.pdf:
        data = args.pdf.read_bytes()
    else:
        with urllib.request.urlopen(URL, timeout=30) as response:
            if response.status != 200 or response.geturl() != URL:
                raise ValueError('Unexpected issuer response status/origin')
            data = response.read(LIMIT + 1)
    if len(data) > LIMIT or not data.startswith(b'%PDF-'):
        raise ValueError('Publication exceeds the size budget or is not PDF')
    observed = datetime.datetime.now(datetime.timezone.utc).isoformat().replace('+00:00', 'Z')
    with tempfile.TemporaryDirectory(prefix='maticna-publication-', dir=os.environ.get('TMPDIR')) as directory:
        pdf, textfile = Path(directory) / 'manual.pdf', Path(directory) / 'manual.txt'
        pdf.write_bytes(data)
        subprocess.run(['pdftotext', '-layout', str(pdf), str(textfile)], check=True, timeout=30)
        if textfile.stat().st_size > 1024 * 1024:
            raise ValueError('Extract exceeds its output budget')
        text = textfile.read_text()
    values = qualify(text)
    if args.self_test:
        for marker in ['Manual for REST API restPrsInfo', 'Last update: January 2026', 'registration number (i.e. matična številka in Slovene)', *VALUES]:
            changed = text.replace(marker, 'REMOVED-GUARD-CONTROL')
            assert changed != text
            try:
                qualify(changed)
            except ValueError:
                continue
            raise AssertionError('Source qualification failed to discriminate: ' + marker)
        print('Seven applied publication identity/specimen omissions rejected; unchanged publication accepted.')
    if args.out:
        if args.out.exists():
            raise ValueError('Refusing to overwrite an existing observation')
        corpus = {
            'identifier': 'Stdnum\\SI\\Maticna', 'country': 'SI', 'expectation': 'issued',
            'source': {
                'authority': 'AJPES, Slovenian Business Register', 'endpoint': URL,
                'source_version': 'restPrsInfo developer manual, last update January2026, pp14-15',
                'fetched': observed, 'response_sha256': hashlib.sha256(data).hexdigest(),
                'method': 'Four published FRUCTAL d.o.o. entity/unit specimens in issuer documentation, read without a registry request.',
                'personal_data': 'Corporate entity and units only; no natural persons, officers, addresses, contacts or credentials retained.',
                'attribution': 'AJPES (www.ajpes.si), minimal corporate identifier facts from published technical documentation.',
                'reuse_basis': 'Minimal factual selection; no raw publication, database or source prose redistributed and no blanket source licence asserted. Builder/selection MIT.',
                'adjudication': 'Published issuer specimens are bounded ordinary-formation reality evidence; no current-status lookup, historical census or issued letter-unit witness.'
            },
            'values': values,
            'observations': [{'value': value, 'name': 'FRUCTAL d.o.o.' if value.endswith('000') else 'FRUCTAL d.o.o. unit ' + value[-3:],
                              'source_url': URL, 'observed_at': observed, 'response_sha256': hashlib.sha256(data).hexdigest()} for value in values]
        }
        args.out.write_text(json.dumps(corpus, indent=4, ensure_ascii=False) + '\n')
        print('Four corporate entity/unit specimens written; no registry service called.')
    elif not args.self_test:
        parser.error('Specify --out or --self-test')


if __name__ == '__main__':
    main()
