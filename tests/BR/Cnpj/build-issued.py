#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Capture RFB's expressly published first alphanumeric CNPJ, never query a register.

The single public company identifier fact is reproduced with attribution. Raw
HTML stays ephemeral; the receipt retains source identity and acquisition time.
--self-test discriminates actual downloaded input before granting extraction credit.
"""
import argparse
import datetime
import hashlib
import html
import json
from pathlib import Path
import re
import urllib.request

URL = ('https://www.gov.br/receitafederal/pt-br/assuntos/noticias/2026/julho/'
       'receita-federal-gera-o-primeiro-cnpj-em-formato-alfanumerico')


def extract(raw):
    text = html.unescape(re.sub(r'<[^>]+>', ' ', raw.decode('utf-8')))
    text = re.sub(r'\s+', ' ', text)
    if 'Receita Federal gera o primeiro CNPJ em formato alfanumérico' not in text:
        raise ValueError('The publication does not name this identifier and event')
    matches = re.findall(r'A primeira inscrição emitida nesse formato corresponde a uma filial '
                         r'do Banco do Brasil S\.A\., registrada sob o número '
                         r'([0-9A-Z]{2}\.[0-9A-Z]{3}\.[0-9A-Z]{3}/[0-9A-Z]{4}-[0-9]{2})\s*\.', text)
    if len(matches) != 1 or '31/07/2026' not in text:
        raise ValueError('Exactly one named issued specimen and its publication date are required')
    return matches[0]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--fetch', action='store_true', required=True)
    parser.add_argument('--self-test', action='store_true')
    parser.add_argument('--out', type=Path, required=True)
    args = parser.parse_args()
    with urllib.request.urlopen(URL, timeout=30) as response:
        if response.headers.get_content_type() != 'text/html':
            raise ValueError('Expected an RFB HTML publication')
        raw = response.read(1_048_577)
    if len(raw) > 1_048_576:
        raise ValueError('Source exceeds the1MiB bound')
    value = extract(raw)
    controls = 0
    if args.self_test:
        for old, new in [('CNPJ', 'CPF'), (value, 'REMOVED'), ('31/07/2026', 'REMOVED')]:
            changed = raw.replace(old.encode(), new.encode())
            assert changed != raw
            try:
                extract(changed)
            except ValueError:
                controls += 1
            else:
                raise AssertionError('Extraction failed to discriminate changed source identity/specimen/date')
        assert extract(raw) == value
    retrieved = datetime.datetime.now(datetime.timezone.utc).isoformat().replace('+00:00', 'Z')
    result = {
        'identifier': 'Stdnum\\BR\\Cnpj', 'country': 'BR', 'expectation': 'issued',
        'source': {
            'authority': 'Receita Federal do Brasil (RFB)', 'endpoint': URL,
            'retrieved': retrieved, 'source_version': 'RFB announcement31July2026,12:15',
            'response_sha256': hashlib.sha256(raw).hexdigest(),
            'method': 'Single expressly published first alphanumeric CNPJ, read without a registration request.',
            'attribution': 'Receita Federal do Brasil, announcement of the first alphanumeric CNPJ.',
            'reuse_basis': 'Minimal public company identifier fact with attribution; no source prose or bulk database redistributed.',
            'personal_data': 'Published Banco do Brasil corporate establishment only; no natural persons, officers, addresses or contact data.',
            'limitations': 'One published issued positive; no complete issued corpus, assignment/status lookup or universal false-negative claim.',
        },
        'values': [value],
    }
    with args.out.open('x') as output:
        output.write(json.dumps(result, ensure_ascii=False, indent=4) + '\n')
    print(json.dumps({'source_bytes': len(raw), 'issued_specimens': 1,
                      'extraction_fault_controls': controls, 'passed': True}))


if __name__ == '__main__':
    main()
