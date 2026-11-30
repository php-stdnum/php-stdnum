#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-adjudicated checked-text replay, not registry observations."""
import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'


def complete(raw):
    body = raw[:16] + (raw[17:25] if len(raw) == 26 else '')
    assert len(raw) in [17,26] and all(digit in ALPHABET[:16] for digit in body)
    for digits, control in [(raw[:16], raw[16])] + ([(body,raw[25])] if len(raw) == 26 else []):
        state = 36
        for digit in digits + control:
            state = 2 * ((state + ALPHABET.index(digit) - 1) % 36 + 1) % 37
        assert state == 2


def build():
    source = json.loads((ROOT/'tests/Global/Isan/native.generated.json').read_text())
    assert source['identities'] == ['global.isan','global.visan']
    assert len(source['official_examples']) == 5 and len(source['source_discrepancies']) == 4
    assert [len(source['controls'][key]) for key in ['isan','visan']] == [36,36]
    assert [len(source['positional'][key]) for key in ['isan','visan']] == [256,384]
    corpus = {'isan':[],'visan':[]}

    def add(key,value,valid,reason=None):
        row={'input':value,'valid':valid}
        if reason is not None:row['reason']=reason
        corpus[key].append(row)

    for example in source['official_examples']:
        complete(example['value'])
        for field in ['value','separated','printed']:
            add(example['type'],example[field],True)
    for key in corpus:
        for row in source['controls'][key]:
            complete(row['value'])
            for control in ALPHABET:
                valid=control == row['control']
                add(key,row['value'][:-1]+control,valid,None if valid else 'invalid_checksum')
        for value in source['positional'][key]+source['body_endpoints'][key]:
            complete(value)
            add(key,value,True)
        raw='B159D8FA01240000K' if key == 'isan' else '000000003A8D0000Z000000006'
        group='B159-D8FA-0124-0000-K' if key == 'isan' else '0000-0000-3A8D-0000-Z-0000-0000-6'
        for value in [raw.lower(),'isan '+group.lower(),group.replace('-',' '),' \t\r\n\v\f'+raw+'\f\v\n\r\t ',' '*(128-len(raw))+raw]:
            add(key,value,True)
        for value in ['', ' ', 'ISAN  '+group,'V-ISAN '+group,'URN:ISAN:'+group,'ISAN:'+group,
                      group.replace('-','--',1),group.replace('-','',1),group.replace('-','\t',1),
                      group.replace('-','−',1),'\0'+raw,'\u00a0'+raw,'Ｇ'+raw[1:],raw[:-1]+'*']:
            add(key,value,False,'invalid_format')
        for value in ['0',raw[:-1],raw+'0']:
            add(key,value,False,'invalid_length')
        for value in [' '*(129-len(raw))+raw,'-'*129]:
            add(key,value,False,'input_too_large')
    for row in source['version_boundaries']:
        complete(row['value'])
        add('visan',row['value'],True)
    for row in source['source_discrepancies']:
        complete(row['computed'])
        add(row['type'],row['printed'],False,'invalid_checksum')
    return {key:(json.dumps(rows,indent=4,ensure_ascii=False)+'\n').encode() for key,rows in corpus.items()}


if __name__ == '__main__':
    parser=argparse.ArgumentParser();parser.add_argument('--check',action='store_true');args=parser.parse_args()
    for key,data in build().items():
        path=ROOT/'tests/Oracle/fixtures'/('global-'+key+'.json')
        if args.check:
            if not path.is_file() or path.read_bytes()!=data:raise SystemExit('ISAN checked-text source fixture drift:'+key)
        else:path.write_bytes(data)
        print(key+':'+str(len(json.loads(data)))+' checked-text source rows')
