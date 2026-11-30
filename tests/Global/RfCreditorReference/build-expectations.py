#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent ISO11649 source-first expectations, no PHP/library/oracle imports.

Clause6.2: decimal letter expansion, whole arbitrary integer modulo97==1.
Generation: AnnexB computes98-remainder of reference+RF00. Case is retained.
Synthetic values carry no issuance, allocation, nonassignment or uniqueness claim.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz'
ISO = 'https://cdn.standards.iteh.ai/samples/50649/a769e57fc5a34724bac3a5d18a2b8407/ISO-11649-2009.pdf'
EPC = 'https://www.europeanpaymentscouncil.eu/sites/default/files/kb/file/2024-03/EPC069-12%20v3.1%20Quick%20Response%20Code%20-%20Guidelines%20to%20Enable%20the%20Data%20Capture%20for%20the%20Initiation%20of%20an%20SCT.pdf'
FINLAND = 'https://www.finanssiala.fi/wp-content/uploads/2024/04/structure-of-the-rf-creditor-reference-iso-11649.pdf'
NORDEA = 'https://support.nordeaopenbanking.com/hc/en-us/articles/360007574079-How-is-the-Creditor-Reference-formed-for-SEPA-payments-in-Finland'


def decimal(text):
    assert text and all(char in ALPHABET for char in text)
    return int(''.join(char if char.isdigit() else str(ord(char.upper()) - 55) for char in text))


def remainder(raw):
    return decimal(raw[4:] + raw[:4]) % 97


def reference(body):
    return 'RF' + str(98 - decimal(body + 'RF00') % 97).zfill(2) + body


def grouped(raw):
    return ' '.join(raw[index:index + 4] for index in range(0, len(raw), 4))


def words(seed, count=22):
    state = seed % (1 << 32)
    output = []
    for _ in range(count):
        state = (state + 0x6D2B79F5) % (1 << 32)
        value = ((state ^ (state >> 15)) * (state | 1)) % (1 << 32)
        value ^= (value + ((value ^ (value >> 7)) * (value | 61)) % (1 << 32)) % (1 << 32)
        output.append((value ^ (value >> 14)) % (1 << 32))
    return output


def build():
    official = [
        {'value':'RF712348231', 'source':ISO, 'location':'2009, AnnexB.1.7, p5'},
        {'value':'RF18539007547034', 'source':EPC, 'location':'EPC069-12 v3.1,2024-03,sections2.2/2.3,pp3/4'},
        {'value':'RF541234', 'source':FINLAND, 'location':'October2023, valid2024-11-18,p1'},
        {'value':'RF98REF1234', 'source':FINLAND, 'location':'October2023, valid2024-11-18,p1'},
        {'value':'RF81123453', 'source':NORDEA, 'location':'Phase2, accessed2026-11-11'},
    ]
    for row in official:
        assert remainder(row['value']) == 1
        assert reference(row['value'][4:]) == row['value']
        row['separated'] = grouped(row['value'])
    discrepancy = {'printed':'RF68539007547034', 'remainder':51,
                   'canonical':'RF18539007547034', 'source':ISO,
                   'location':'Retrieved public facsimile AnnexA,examples1/2,p4; not an assertion of uninspected ISO OBP contents'}
    assert remainder(discrepancy['printed']) == discrepancy['remainder']
    assert reference(discrepancy['printed'][4:]) == discrepancy['canonical']
    controls = {}
    for value in range(10000):
        raw = reference(str(value))
        controls.setdefault(raw[2:4], {'body':raw[4:], 'value':raw, 'control':raw[2:4],
                                     'valid_controls':[str(n).zfill(2) for n in range(100)
                                                       if remainder('RF'+str(n).zfill(2)+raw[4:]) == 1]})
        if len(controls) == 97:
            break
    assert set(controls) == {str(n).zfill(2) for n in range(2,99)}
    assert sum(len(row['valid_controls']) for row in controls.values()) == 100
    positional = [reference('0' * pos + char + '0' * (20-pos)) for pos in range(21) for char in ALPHABET]
    length_rows = [reference('0' * width) for width in range(1,22)]
    endpoints = [reference(body) for body in ['0','00','00001','00000aZ0','Z'*21,'z'*21,'9'*21,
                                            '0123456789ABCDEFGHIJK','l1IOo0','Ref1234','aZzAa00']]
    # Decimal expansion is not injective; do not promise every mixed-class substitution is caught.
    collisions = [reference('A000000Z'), reference('A0L0000Z')]
    assert collisions[0][2:4] == collisions[1][2:4]
    native = {'schema_version':1, 'identity':'global.rf_creditor_reference', 'official_examples':official,
              'source_discrepancies':[discrepancy], 'controls':[controls[str(n).zfill(2)] for n in range(2,99)],
              'positional':positional, 'lengths':length_rows, 'endpoints':endpoints,
              'mixed_class_collision':collisions}
    seeds = list(range(2000)) + [-1,-42,2147483648,4294967295,4294967296,4294967338,-9223372036854775808,9223372036854775807]
    rows=[]
    for seed in seeds:
        draws=words(seed)
        length=1 + draws[0] * 21 // (1 << 32)
        body=''.join(ALPHABET[word * 62 // (1 << 32)] for word in draws[1:length+1])
        raw=reference(body)
        rows.append({'seed':seed,'value':raw,'reference_length':length,'draws_u32':draws[:length+1]})
    assert {row['reference_length'] for row in rows} == set(range(1,22))
    assert {char for row in rows for char in row['value'][4:]} == set(ALPHABET)
    assert {row['value'][2:4] for row in rows} == set(controls)
    faker={'schema_version':1,'algorithm':'mulberry32','alphabet':ALPHABET,'length_range':[1,21],
           'draw_order':'length then one draw per reference character; no retries',
           'qualification':'Synthetic local structure and arithmetic only; no issuance, allocation, nonassignment or uniqueness guarantee.',
           'rows':rows}
    corpus=[]
    for row in official:
        for raw in [row['value'],row['separated']]:
            corpus.append({'input':raw,'valid':True,'note':'Published instructional specimen: '+row['source']})
    for raw in [row['value'] for row in native['controls']]+length_rows+endpoints+collisions:
        corpus.append({'input':raw,'valid':True})
    for row in native['controls']:
        for digits in row['valid_controls']:
            if digits!=row['control']:
                corpus.append({'input':'RF'+digits+row['body'],'valid':True})
    for raw in ['', ' ', '0', 'rf712348231', 'RF71 234 8231', 'RF71 2348  231', 'RF71-2348-231',
                'RF7A2348231', 'RF７12348231', 'RF71é2348231', 'RF71A_B']:
        corpus.append({'input':raw,'valid':False,'reason':'invalid_format'})
    for raw in ['RF18','RF1','RF18'+'0'*22]:
        corpus.append({'input':raw,'valid':False,'reason':'invalid_length'})
    for raw in [discrepancy['printed'],'RF702348231','RF18539007547035']:
        corpus.append({'input':raw,'valid':False,'reason':'invalid_checksum'})
    corpus.append({'input':' '*(129-11)+'RF712348231','valid':False,'reason':'input_too_large'})
    return {'native.generated.json':native,'faker.generated.json':faker,
            '../../Oracle/fixtures/global-rfcreditorreference.json':corpus}


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check',action='store_true')
    args=parser.parse_args()
    for name,data in build().items():
        encoded=(json.dumps(data,indent=2)+'\n').encode()
        target=HERE/name
        if args.check:
            assert target.is_file() and target.read_bytes()==encoded, 'Independent RF fixture drift: '+name
        else:
            target.write_bytes(encoded)
    print('RF:5 published positives;1 facsimile discrepancy;97 generation controls/100 verifying controls;1302 positional;21 lengths;2008 independent seeds; '+('exact' if args.check else 'written'))


if __name__=='__main__':
    main()
