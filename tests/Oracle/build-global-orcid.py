#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-adjudicated ORCID replay, not a third-party or registry verdict stream."""
import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
WEIGHTS = [pow(2, index, 11) for index in range(15, 0, -1)]


def correct(raw):
    if len(raw) != 16 or not raw[:15].isascii() or not raw[:15].isdecimal() or raw[-1] not in '0123456789X':
        raise ValueError('Malformed ORCID source vector')
    control = 10 if raw[-1] == 'X' else int(raw[-1])
    if (sum(int(digit) * weight for digit, weight in zip(raw[:15], WEIGHTS)) + control) % 11 != 1:
        raise ValueError('Incorrect ORCID source vector control')


def build():
    source = json.loads((ROOT/'tests/Global/Orcid/native.generated.json').read_text())
    expected = {'schema_version': 1, 'identity': 'Open Researcher and Contributor ID', 'registry_id': 'global.orcid',
                'control_standard': 'ISO/IEC 7064:2003 MOD 11-2', 'comparison_standard': 'ISO 27729:2024 Annex A',
                'body_width': 15, 'canonical_width': 16, 'weights': WEIGHTS, 'check_weight': 1, 'target_remainder': 1}
    if any(source.get(key) != value for key, value in expected.items()):
        raise ValueError('Incorrect ORCID source identity, arithmetic or width')
    if [len(source[key]) for key in ['official_examples', 'controls', 'residuals', 'positional', 'boundaries']] != [3,11,11,150,17]:
        raise ValueError('Incomplete ORCID source population')
    if [row['value'] for row in source['official_examples']] != ['0000000218250097','0000000151093700','000000021694233X']:
        raise ValueError('Wrong ORCID official illustration identity')
    if [row['control'] for row in source['controls']] != list('0123456789X') or [row['body_remainder'] for row in source['residuals']] != list(range(11)):
        raise ValueError('Incomplete ORCID control/residual domain')
    values = [row['value'] for row in source['official_examples']] + [row['value'] for row in source['controls']] + source['positional'] + source['boundaries']
    for raw in values: correct(raw)
    rows=[]

    def add(value, valid, note, reason=None):
        row={'input':value,'valid':valid,'note':note}
        if reason is not None: row['reason']=reason
        rows.append(row)

    for example in source['official_examples']:
        for key in ['value','grouped','uri']:
            add(example[key],True,'Official ORCID structural illustration; no profile or authenticated-holder observation.')
    for row in source['controls']:
        for control in '0123456789X':
            add(row['body']+control,control==row['control'],'Independent weighted completion; all eleven controls. Constructed locally, never assigned.',None if control==row['control'] else 'invalid_checksum')
    for value in source['positional']+source['boundaries']:
        add(value,True,'Independent position and typical-range body neighbours; descriptive current ranges are not an all-period whitelist.')
    raw='000000000000001X'; grouped='0000-0000-0000-001X'; uri='https://orcid.org/'+grouped
    for value in [raw.lower(),grouped.lower(),' \t\r\n\v\f'+uri+'\f\v\n\r\t ','0000-0001-2345-6789',' '*112+raw,' '*(128-len(uri))+uri]:
        add(value,True,'Explicit local compact/grouped/HTTPS and ASCII tolerance; no assignment/status claim.')
    for position in range(15):
        for letter in 'Xx':
            add(raw[:position]+letter+raw[position+1:],False,'X represents ten only in the final check position.','invalid_format')
    for prefix in ['http://orcid.org/','HTTPS://orcid.org/','https://ORCID.ORG/','https://orcid.org:443/','https://u@orcid.org/','https://orcid.org@evil.example/','https://evil.example/','https://sandbox.orcid.org/','https://www.orcid.org/','https://orcid.org./','https://doi.org/','https://isni.org/isni/']:
        add(prefix+grouped,False,'Outside the exact production HTTPS ORCID URI envelope; no network request.','invalid_format')
    for value in ['', ' ', '0000 0000 0000 001X', '0000--0000-0000-001X','000-00000-0000-001X','0000-0000-0000-001','00000000-0000001X',
                  'ORCID '+grouped,'ISNI 0000 0000 0000 001X',uri.lower(),'https://orcid.org/'+raw,uri+'/',uri+'?',uri+'#',uri+'%00',
                  'https://orcid.org//'+grouped,'https://orcid.org/%30'+grouped,'https://orcid.org/0000%2D0000-0000-001X',
                  '\0'+raw,'\u00a0'+raw,'\uff1000000000000001X','\u066000000000000001X','0000−0000-0000-001X', '000000000000001\uff38']:
        add(value,False,'Malformed separator, URI, marker, ASCII or complete input grammar.','invalid_format')
    for value in ['0','1X',raw[:-1],'0'+raw]:
        add(value,False,'Recognized compact token has the wrong exact16-character width.','invalid_length')
    for value in [' '*113+raw,' '*(129-len(uri))+uri,'-'*129]:
        add(value,False,'Original129 bytes are refused before normalization.','input_too_large')
    return (json.dumps(rows,ensure_ascii=False,indent=4)+'\n').encode()


if __name__=='__main__':
    parser=argparse.ArgumentParser();parser.add_argument('--check',action='store_true');args=parser.parse_args()
    encoded=build();path=ROOT/'tests/Oracle/fixtures/global-orcid.json'
    if args.check:
        if not path.is_file() or path.read_bytes()!=encoded:raise SystemExit('ORCID source-adjudicated fixture drift')
    else:path.write_bytes(encoded)
    print('ORCID source-adjudicated replay: '+str(len(json.loads(encoded)))+' rows; no registry/authentication verdict')
