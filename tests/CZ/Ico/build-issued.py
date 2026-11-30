#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Collect ČSÚ's own institutional IČO from a fixed official ROS publication.

No identifier query or registry API. Only its labelled institutional identifier
is retained. Pass --pdf to reuse an already downloaded copy of the same source;
the file identity is recorded, not promoted to a current registration claim.
"""

import argparse
import datetime
import hashlib
import json
from pathlib import Path
import re
import resource
import subprocess
import tempfile
from urllib.request import urlopen

URL = 'https://www.szrcr.cz/images/dokumenty/ROS/Pr%CC%8Cipojeni%CC%81_Ais_editoru%CC%8A_ROS_k_syste%CC%81mu_za%CC%81kladni%CC%81ch_registru%CC%8A.pdf'
LIMIT = 4 * 1024 * 1024


def get():
    with urlopen(URL, timeout=30) as response:
        if response.status != 200 or not response.geturl().startswith('https://www.szrcr.cz/'):
            raise ValueError('Unexpected official ROS source response')
        raw = response.read(LIMIT + 1)
    return raw


def collect(raw):
    if not raw.startswith(b'%PDF') or len(raw) > LIMIT:
        raise ValueError('Expected bounded official ROS PDF')
    with tempfile.NamedTemporaryFile(suffix='.pdf') as handle:
        handle.write(raw)
        handle.flush()
        # A one-page extraction cannot exhaust output storage even for bad input.
        with tempfile.TemporaryFile() as output:
            result = subprocess.run(['pdftotext', '-layout', '-f', '1', '-l', '1', handle.name, '-'],
                                    stdout=output, stderr=output, timeout=30,
                                    preexec_fn=lambda: resource.setrlimit(resource.RLIMIT_FSIZE, (262144, 262144)))
            if result.returncode or output.tell() > 262144:
                raise ValueError('Unqualified ROS cover extraction')
            output.seek(0)
            text = re.sub(r'\s+', ' ', output.read().decode('utf-8'))
    match = re.search(r'Česká republika\s*-\s*Český statistický úřad.{0,150}?IČ:\s*(00025593)\b', text)
    if match is None:
        raise ValueError('Missing explicit ČSÚ institutional identity and IČ label')
    return match[1]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', required=True, type=Path)
    parser.add_argument('--pdf', type=Path)
    args = parser.parse_args()
    if args.out.exists():
        raise SystemExit('Refusing to overwrite an existing observation')
    raw = args.pdf.read_bytes() if args.pdf else get()
    value = collect(raw)
    retrieved = datetime.datetime.now(datetime.timezone.utc).isoformat().replace('+00:00', 'Z')
    version = 'Připojení AIS editorů ROS k systému základních registrů, cover p1; PDF metadata26July2019, text undated.'
    payload = {
        'identifier': 'Stdnum\\CZ\\Ico', 'country': 'CZ', 'expectation': 'issued',
        'source': {'authority': 'Český statistický úřad (Czech Statistical Office)',
                   'endpoint': URL, 'retrieved': retrieved, 'source_version': version,
                   'licence': 'Minimal public institutional identifier fact with attribution; no source prose or register relicensed.',
                   'attribution': 'ČSÚ, official ROS connection specification, own institutional identifier on cover.',
                   'modifications': 'Only public institution name, labelled IČO and source identity retained; no address or contact data.',
                   'personal_data': 'Government institution only; no natural person or sole trader.',
                   'adjudication': 'Historical institutional self-identification, not current registration, historical exception coverage or universal issuance proof.'},
        'values': [value],
        'observations': [{'name': 'Český statistický úřad', 'value': value,
                          'source_url': URL, 'observed_at': retrieved,
                          'source_version': version,
                          'response_sha256': hashlib.sha256(raw).hexdigest()}],
    }
    args.out.write_text(json.dumps(payload, ensure_ascii=False, indent=2) + '\n')
    print('IČO: one labelled public institutional observation; no registry request.')


if __name__ == '__main__':
    main()
