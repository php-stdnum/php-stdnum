#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Adjudicate frozen pre-code ISBN examples and synthetic controls; no external oracle call."""
import argparse,json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[2]

def build():
    source=json.loads((ROOT/'tests/Global/Isbn/native.generated.json').read_text())
    if source['schema_version']!=1 or len(source['controls10'])!=11 or len(source['controls13'])!=10:raise ValueError('Incomplete ISBN control fixture')
    outputs={}
    for width in [10,13]:
        rows=[]
        def add(value,valid,note,reason=None):
            row={'input':value,'valid':valid,'note':note}
            if reason is not None:row['reason']=reason
            rows.append(row)
        for row in source['official_examples']:
            if row['width']==width:add(row['value'],True,row['source']+'; '+row['context'])
        for row in source['controls'+str(width)]:
            add(row['value'],True,'Independent pre-code arithmetic construction; no allocation or title claim.')
            control='0' if row['value'][-1]=='X' else str((int(row['value'][-1])+1)%10)
            add(row['value'][:-1]+control,False,'One independently altered final control.','invalid_checksum')
        for value in source['positional'+str(width)]:add(value,True,'Independent positional construction; no allocated-publisher claim.')
        zero=source['zero'+str(width)]
        for value in [' '.join(zero),'-'.join(zero),zero[0]+'-'+zero[1:4]+' '+zero[4:]]:add(value,True,'Single ASCII separators ignored lexically; boundaries not verified.')
        for value in ['',zero+'0',zero[:-1]]:add(value,False,'Malformed ASCII text or wrong selected native width.','invalid_format' if not value else 'invalid_length')
        for value in ['ISBN '+zero,zero[:2]+'--'+zero[2:],zero[:2]+'  '+zero[2:],zero[:-1]+'０',zero[:-1]+'Χ',zero[:2]+'.'+zero[2:]]:add(value,False,'Outside explicitly supported ASCII alphabet/separator grammar.','invalid_format')
        if width==10:
            for index in range(9):add(zero[:index]+'X'+zero[index+1:],False,'X only represents terminal historical control10.','invalid_format')
            x=source['controls10'][10]['value'];add(x.lower(),True,'Only ASCII terminal lowercase x normalizes to X.')
        else:
            for row in source['979_groups']:add(row['value'],row['isbn'],'9790 is ISMN; other groups are structurally accepted without allocation qualification.',None if row['isbn'] else 'invalid_component')
            for row in source['prefixes']:
                if not row['isbn']:add(row['value'],False,'A correct GTIN13 control does not establish the ISBN namespace.','invalid_component')
            add(source['ismn']['value'],False,'US ISMN Agency worked example; correct control and separately identified ISMN namespace.','invalid_component')
        outputs[width]=(json.dumps(rows,ensure_ascii=False,indent=4)+'\n').encode()
    return outputs

if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('--check',action='store_true');a=p.parse_args();sizes={}
    for width,content in build().items():
        path=ROOT/f'tests/Oracle/fixtures/global-isbn{width}.json';sizes[width]=len(json.loads(content))
        if a.check:
            if not path.is_file() or path.read_bytes()!=content:raise SystemExit(f'ISBN{width} fixture drift')
        else:path.write_bytes(content)
    print(f'ISBN source-adjudicated fixture rows{sizes}; no external oracle executed')
