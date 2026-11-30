#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-adjudicated ISSN examples and independently frozen controls; no oracle executes."""
from pathlib import Path
import argparse,json
ROOT=Path(__file__).resolve().parents[2]

def control(body):
 if len(body)!=7 or not body.isascii() or not body.isdecimal():raise ValueError('Malformed ISSN fixture body')
 c=(-sum((8-i)*int(d) for i,d in enumerate(body)))%11
 return 'X' if c==10 else str(c)

def build():
 source=json.loads((ROOT/'tests/Global/Issn/native.generated.json').read_text())
 if source['schema_version']!=1 or len(source['controls'])!=11 or len(source['positional'])!=28 or len(source['official_examples'])!=5:raise ValueError('Incomplete ISSN source fixture')
 values=[x['value'] for x in source['official_examples']]+[x['value'] for x in source['controls']]+source['positional']+source['zero_boundaries']+source['leading9']
 for value in values:
  if len(value)!=8 or control(value[:7])!=value[-1]:raise ValueError('Incorrect ISSN source fixture control')
 if {x['control'] for x in source['controls']}!=set('0123456789X'):raise ValueError('Incomplete ISSN source controls')
 rows=[]
 def add(value,valid,note,reason=None):
  row={'input':value,'valid':valid,'note':note}
  if reason is not None:row['reason']=reason
  rows.append(row)
 for row in source['official_examples']:
  add(row['value'],True,row['source']+'; '+row['context'])
  add('ISSN '+row['printed'],True,'Same official illustration with exact marker and four-four hyphen.')
 for row in source['controls']:
  add(row['value'],True,'Independent pre-code MOD11 construction; no assignment inference.')
  bad='0' if row['control']=='X' else str((int(row['control'])+1)%10)
  add(row['value'][:7]+bad,False,'Independently altered final control.','invalid_checksum')
 for value in source['positional']+source['zero_boundaries']+source['leading9']:add(value,True,'Independent arithmetic body; allocation/cluster status not inferred.')
 for value in ['1050124x','1050-124x','ISSN 1050-124x']:add(value,True,'Terminal lowercase ASCIIx tolerance is library normalization policy.')
 for i in range(7):add('00000000'[:i]+'X'+'00000000'[i+1:],False,'X is restricted to final control position.','invalid_format')
 for value in ['','ISSN  0317-8471','issn 0317-8471','ISSN-L 0317-8471','ISSN-H 0317-8471','031 78471','0317.8471','0317--8471','031-78471','0317-847','０3178471','1050124Χ']:add(value,False,'Outside exact ASCII grammar and qualified separators.','invalid_format')
 for value in ['0317847','003178471','9770174736005']:add(value,False,'Wrong ISSN native width; GTIN13 is distinct.','invalid_length')
 bad=source['gs1_discrepancy']
 if bad['source_issn']!='0174736X' or control('0174736')!='3' or bad['constructed_correction']!='01747363':raise ValueError('Incorrect GS1 discrepancy source fixture')
 add(bad['source_issn'],False,'Exact GS1 article illustration (modified2024-08-28) has ISSN sum118/remainder8; requiredcontrol3.','invalid_checksum')
 add(bad['constructed_correction'],True,'Independent arithmetic correction, explicitly not an official assignment observation.')
 return (json.dumps(rows,ensure_ascii=False,indent=4)+'\n').encode()

if __name__=='__main__':
 parser=argparse.ArgumentParser();parser.add_argument('--check',action='store_true');args=parser.parse_args();data=build();path=ROOT/'tests/Oracle/fixtures/global-issn.json'
 if args.check:
  if not path.is_file() or path.read_bytes()!=data:raise SystemExit('ISSN source fixture drift')
 else:path.write_bytes(data)
 print(f'ISSN source-adjudicated fixture: {len(json.loads(data))} rows; no external oracle executed')
