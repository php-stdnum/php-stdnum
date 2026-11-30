#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Re-read two fixed public institutional REGON observations without ID queries.

Outputs a new minimal factual corpus to --out. Requires pdftotext for the NFZ
page; raw responses and extracted personal/contact data are never retained.
Run with TMPDIR on the qualified data filesystem, as for all verification work.
"""

import argparse
import datetime
import hashlib
import html
import json
import re
import subprocess
import tempfile
from pathlib import Path
from urllib.request import urlopen

GUS = "https://stat.gov.pl/kontakt/"
NFZ = "https://www.nfz.gov.pl/download/gfx/nfz/pl/defaultstronaopisowa/823/4/1/05-01_bip.pdf"


def get(url):
    with urlopen(url, timeout=30) as response:
        data = response.read(4 * 1024 * 1024 + 1)
        if response.status != 200 or len(data) > 4 * 1024 * 1024:
            raise ValueError("Authority response failed status/size qualification")
        if not response.geturl().startswith(url.split('/', 3)[0] + '//' + url.split('/')[2] + '/'):
            raise ValueError("Authority response left the expected origin")
        return data


def collect(gus, nfz):
    text = re.sub(r'\s+', ' ', html.unescape(re.sub('<[^>]+>', ' ', gus.decode('utf-8'))))
    match = re.search(r'REGON\s*:\s*(000331501)\b', text)
    if match is None:
        raise ValueError("Missing explicit GUS institutional REGON label/value")
    value9 = match[1]
    if not nfz.startswith(b'%PDF'):
        raise ValueError("NFZ response is not the published PDF")
    with tempfile.NamedTemporaryFile(suffix='.pdf') as pdf:
        pdf.write(nfz)
        pdf.flush()
        result = subprocess.run(['pdftotext', '-layout', '-f', '98', '-l', '98', pdf.name, '-'], capture_output=True, check=True, text=True)
    if len(result.stdout.encode()) + len(result.stderr.encode()) > 262_144:
        raise ValueError("NFZ single-page extraction exceeds its output budget")
    text = re.sub(r'\s+', ' ', result.stdout)
    # The actual record is read before the minimal numeric field is projected.
    match = re.search(r'Podmiot wykonujący działalność leczniczą\s+395\b.*?Przedsiębiorstwo Lecznicze Sp\. z o\.o\..*?identyfikator REGON\s+(520688229)-(00014)\b', text)
    if match is None:
        raise ValueError("Missing explicit NFZ corporate local-unit record")
    return value9, match[1] + match[2]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', required=True, type=Path)
    args = parser.parse_args()
    if args.out.exists():
        raise SystemExit("Refusing to overwrite an existing observation")
    gus, nfz = get(GUS), get(NFZ)
    values = collect(gus, nfz)
    template = Path(__file__).resolve().parents[2] / 'Reality/corpora/pl-regon-issued.json'
    corpus = json.loads(template.read_text())
    corpus['values'] = list(values)
    corpus['source']['fetched'] = datetime.datetime.now(datetime.timezone.utc).isoformat().replace('+00:00', 'Z')
    for row, value, raw in zip(corpus['observations'], values, [gus, nfz]):
        row['value'] = value
        row['response_sha256'] = hashlib.sha256(raw).hexdigest()
    args.out.write_text(json.dumps(corpus, ensure_ascii=False, indent=2) + '\n')
    print('REGON: two labelled institutional/corporate observations; no identifier query or personal fields retained.')


if __name__ == '__main__':
    main()
