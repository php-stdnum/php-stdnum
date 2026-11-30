#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Read IIT Delhi's published government GST certificate, never query a register.

Only the institution's code and printed certificate date are retained. Read page1
of each fixed official PDF; discard addresses, names of people and annexes.
Requires Poppler pdftotext and GNU timeout. Raw PDFs/text stay disposable.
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
import urllib.parse
import urllib.request

CERTIFICATE = 'https://ird.iitd.ac.in/static/media/GST-Registration-Certificate.8f25c17611ef7a33848b.pdf'
INSTITUTION = 'https://ird.iitd.ac.in/static/media/Information%20for%20Vendor%20Registration.ca7680401aac31d44cd3.pdf'
STATUTORY = 'IIT Delhi is established under the Institute of Technology Act 1961 by Parliament of India'


def acquire(url):
    with urllib.request.urlopen(url, timeout=20) as response:
        if urllib.parse.urlsplit(response.url).hostname != 'ird.iitd.ac.in' or response.headers.get_content_type() != 'application/pdf':
            raise ValueError('Expected the institution official HTTPS PDF')
        raw = response.read(1_048_577)
    if len(raw) > 1_048_576 or not raw.startswith(b'%PDF'):
        raise ValueError('Invalid PDF or source exceeds the1MiB bound')
    return raw


def page_one(raw):
    with tempfile.TemporaryDirectory(prefix='stdnum-gstin-issued-', dir=os.environ['TMPDIR']) as directory:
        path = Path(directory) / 'source.pdf'
        path.write_bytes(raw)
        child = subprocess.Popen(['timeout', '--signal=TERM', '--kill-after=1s', '15s', 'pdftotext', '-f', '1', '-l', '1', '-layout', str(path), '-'], stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
        try:
            text = child.stdout.read(65_537)
            if len(text) > 65_536:
                raise ValueError('First-page extraction exceeds the64KiB bound')
            if child.wait() != 0:
                raise ValueError('Could not read the official first page')
        finally:
            if child.poll() is None:
                child.kill()
                child.wait()
    return re.sub(r'\s+', ' ', text.decode('utf-8'))


def extract(certificate, institution):
    for marker in ['Government of India', 'Government of Delhi', 'Form GST REG-06', 'Registration Certificate', 'Legal Name INDIAN INSTITUTE OF TECHNOLOGY']:
        if marker not in certificate:
            raise ValueError('Certificate issuer, form or institutional identity differs')
    if STATUTORY not in institution:
        raise ValueError('The companion source does not qualify the statutory institution')
    numbers = re.findall(r'Registration Number\s*:\s*([0-9]{2}[A-Z0-9]{13})\b', certificate)
    dates = re.findall(r'Date of issue of Certificate\s+([0-9]{2}/[0-9]{2}/[0-9]{4})\b', certificate)
    if len(numbers) != 1 or len(dates) != 1 or numbers[0] not in institution:
        raise ValueError('Exactly one issued institutional code and printed issue date must agree')
    return numbers[0], dates[0]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--fetch', action='store_true', required=True)
    parser.add_argument('--self-test', action='store_true')
    parser.add_argument('--out', type=Path, required=True)
    args = parser.parse_args()
    # The caller supplies the managed data-filesystem temporary directory.
    if not os.environ.get('TMPDIR') or not Path(os.environ['TMPDIR']).is_absolute():
        raise ValueError('Set TMPDIR to a managed data-filesystem directory')
    certificate_raw, institution_raw = acquire(CERTIFICATE), acquire(INSTITUTION)
    certificate, institution = page_one(certificate_raw), page_one(institution_raw)
    value, issued = extract(certificate, institution)
    controls = 0
    if args.self_test:
        probes = [(certificate.replace(before, 'REMOVED'), institution) for before in ['Government of India', 'Form GST REG-06', 'INDIAN INSTITUTE OF TECHNOLOGY', value, 'Date of issue of Certificate']]
        probes.append((certificate, institution.replace(STATUTORY, 'REMOVED')))
        for changed_certificate, changed_institution in probes:
            if (changed_certificate, changed_institution) == (certificate, institution):
                raise AssertionError('Extraction fault was not applied')
            try:
                extract(changed_certificate, changed_institution)
            except ValueError:
                controls += 1
            else:
                raise AssertionError('Extraction did not discriminate altered identity, form, code, date or institution')
        assert extract(certificate, institution) == (value, issued)
    record = {
        'identifier': 'Stdnum\\IN\\Gstin', 'country': 'IN', 'expectation': 'issued',
        'source': {
            'authority': 'Government of India and Government of Delhi, Form GST REG-06; published by IIT Delhi IRD',
            'endpoint': CERTIFICATE, 'institution_source': INSTITUTION,
            'retrieved': datetime.datetime.now(datetime.timezone.utc).isoformat().replace('+00:00', 'Z'),
            'source_version': 'Printed government registration certificate, issue date '+issued,
            'response_sha256': hashlib.sha256(certificate_raw).hexdigest(),
            'institution_response_sha256': hashlib.sha256(institution_raw).hexdigest(),
            'method': 'First page of the fixed government-issued certificate and the institution own vendor-registration information, read as public documents; no register query or authentication.',
            'attribution': 'Government of India and Government of Delhi, Form GST REG-06, published by Indian Institute of Technology Delhi, Industrial Research and Development Unit.',
            'reuse_basis': 'One isolated public statutory-institution identifier and printed issue-date fact with attribution; no document prose, logo, bulk database or personal record redistributed.',
            'personal_data': 'IIT Delhi institutional code only. No natural-person PAN/GSTIN, officers, addresses, signatures, photographs, contact fields or annexes retained.',
            'limitations': 'Historical issuance on the printed certificate date only; current status and signature validity were not queried or independently verified. One witness does not prove complete issuance coverage or qualify checksum/category/allocation rules.',
        },
        'values': [value],
    }
    with args.out.open('x') as output:
        output.write(json.dumps(record, indent=4, ensure_ascii=False)+'\n')
    print(json.dumps({'passed': True, 'issued_specimens': len(record['values']), 'extraction_fault_controls': controls, 'certificate_bytes': len(certificate_raw), 'institution_bytes': len(institution_raw)}))


if __name__ == '__main__':
    main()
