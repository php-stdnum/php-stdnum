#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build independent DfE, 3GPP2 and ISO/ISIL agency boundary vectors."""
import argparse
import json
from pathlib import Path

FORMAT = 'invalid_format'
LENGTH = 'invalid_length'
CONTROL = 'invalid_checksum'
COMPONENT = 'invalid_component'


def upn():
    # DfE UPN Guide Annex A and §6.1, then KS2 2026 checks 1006 and 1010.
    for value in ('H801200001001', 'X00180001701A'):
        yield value, None
    letters = 'ABCDEFGHJKLMNPQRTUVWXYZ'
    for trailing in '0123456789' + letters:
        payload = '00100000000' + trailing
        tail_value = int(trailing) if trailing.isdecimal() else letters.index(trailing)
        control = letters[(4 + 13 * tail_value) % 23]
        yield control + payload, None
        yield letters[(letters.index(control) + 1) % 23] + payload, CONTROL
    # Move a single unit through each DfE position.
    for position in range(12):
        body = ['0'] * 12
        body[position] = '1'
        yield letters[position + 2] + ''.join(body), None
    for size in [1, 12, 14, 128]:
        yield 'A' + '0' * (size-1), LENGTH
    for text in ('UN1','UN2','UN3','UN4','UN5','UN9'):
        yield text, LENGTH
    for char in 'IOSa%':
        yield char + '0' * 12, FORMAT
        yield 'A' + '0' * 11 + char, FORMAT
    for text in ['a001000000000','H80120000100\n','H8O1200001001','A１' + '0' * 11]:
        yield text, FORMAT


def meid():
    # 3GPP2 X.S0008-A Annex A and Annex B worked example, RFC 8464 §4.1.
    for text in ['AF0123450ABCDE', 'af0123450abcde', 'AF0123450ABCDEC',
                 'AF 01 23 45 0A BC DE', '293608736500703710',
                 '29360 87365 0070 3710', '2936087365007037100',
                 'urn:3gpp2:meid:A04B0D56-02A7E3', 'URN:3GPP2:MEID:af012345-0abcde']:
        yield text, None
    for body in ['A0000000000000', 'A1000000000000', 'B0000000000000',
                 'C0000000000000', 'D0000000000000', 'E0000000000000',
                 'F0000000000000', 'FFFFFFFFFFFFFF', '99000000000001',
                 '97000000000001', '98000000000001']:
        yield body, None
        # Express the Annex B product digit sum using quotient and remainder,
        # and try every printed digit, including every wrong residue.
        radix = 10 if body.isdecimal() else 16
        products = [int(v, radix) * (1 if p % 2 == 0 else 2) for p,v in enumerate(body)]
        total = sum(sum(divmod(x, radix)) for x in products)
        for d in range(radix):
            yield body + format(d, 'X'), None if (d + total) % radix == 0 else CONTROL
    for value in ('429496729516777215', '268435456000000000'):
        yield value, None
    for value in ('429496729616777215', '429496729516777216',
                  '35000000000000', '350000000000002', '96000000000000',
                  '9900000000000A', '9A000000000000', '000000000000000000'):
        yield value, COMPONENT
    for value in ('2936087365007037101', 'AF0123450ABCDEF', '99000000000001A'):
        yield value, CONTROL
    for size in (1, 13, 16, 17, 20, 128):
        yield '1' * size, LENGTH
    for value in ('', 'AF0123450ABCDG',' AF0123450ABCDE','A0000000000000\n',
                  'AF012345-0ABCDE','29360 87365 070 03710',
                  'urn:3gpp2:meid:A04B0D5602A7E3','urn:3gpp2:meid:A04B0D56-02A7E3C',
                  'urn:3gpp:imei:A04B0D56-02A7E3','A0000000F000000000'):
        yield value, FORMAT


def isil():
    # ISO 15511:2019 §4.1 examples and national issuing agency long-form specimen.
    for value in ('FI-Ht','FI-HT','ISIL FI-Ht','ISIL fi-HT','AT-UBW-002',
                  'KR-00011000000001','ISIL kr-00011000000001',
                  'OCLC-Ab0','z9A-a/:0-Z','1-X','9x7q-00000000000',
                  'eUr-/','ab-a','FI-Qx07','DE-a:b/c-d','1-A','4A5-Ab',
                  'CODe-a/BcD:0-1Ef'):
        yield value, None
    for value in ('DE-000000000000', 'ABCDE-unit', 'KR-0001100000000',
                  'KR-0001100000000A', 'KR-000110000000010', 'DE-00011000000001',
                  '1234-000000000000','1-' + 'A' * 124):
        yield value, LENGTH
    for value in ('','ISIL ','-a','A-','A1-code','12-Ab','ß-0','ÅÅ-X',
                  'AB-ö','AB-A\n','DE––X','A:B-c','A/B-c','GB- A',
                  'ISIL  GB-x','isil GB-X','ISIL ISIL DE-x','fi_Qx07','fi-Qx07 ',
                  'de-0.1','1-A\x00'):
        yield value, FORMAT


def freeze(name, source_reference, samples, check):
    path = Path(__file__).with_name('fixtures') / (name + '.json')
    existing = json.loads(path.read_text()) if path.exists() else []
    observations = {r['input']: r['oracles'] for r in existing if 'oracles' in r}
    cases = {}
    for value, reason in samples:
        row = dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
        if value in observations:
            row['oracles'] = observations[value]
        if value in cases and cases[value] != row:
            raise ValueError(f'Conflicting {name} vector')
        cases[value] = row
    data = json.dumps(list(cases.values()), indent=4, ensure_ascii=False) + '\n'
    if check:
        if path.read_text() != data:
            raise SystemExit('Fixture drift in ' + name)
    else:
        path.write_text(data)
    print(name, len(cases))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, source_reference, rows in [('gb-upn', 'docs/reference/gb.md#gb-upn-provenance', upn()), ('global-meid', 'docs/reference/international.md#global-meid-provenance', meid()),
                            ('global-isil', 'docs/reference/publications-and-products.md#global-isil-provenance', isil())]:
        freeze(name, source_reference, rows, args.check)
