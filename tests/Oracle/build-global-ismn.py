#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-adjudicated ISMN illustrations and frozen arithmetic; no external oracle executes."""
from pathlib import Path
import argparse,json
ROOT=Path(__file__).resolve().parents[2]
def build():
 source=json.loads((ROOT/'tests/Global/Ismn/native.generated.json').read_text())
 if source['schema_version']!=1 or len(source['official_examples'])!=5 or len(source['controls'])!=10 or len(source['boundaries'])!=20 or len(source['positional'])!=32:raise ValueError('Incomplete native ISMN fixture')
 values=[x['value'] for x in source['official_examples']+source['controls']+source['boundaries']]+source['positional']+source['zero_boundaries']
 for value in values:
  if len(value)!=13 or not value.startswith('9790') or not value.isascii() or not value.isdecimal() or sum(int(d)*(1 if i%2==0 else 3) for i,d in enumerate(value))%10:raise ValueError('Incorrect independent ISMN control')
 if {x['control'] for x in source['controls']}!=set('0123456789'):raise ValueError('Missing ISMN control endpoint')
 rows=[]
 def add(value,valid,note,reason=None):
  row={'input':value,'valid':valid,'note':note}
  if reason is not None:row['reason']=reason
  rows.append(row)
 for row in source['official_examples']:
  add(row['value'],True,row['source']+'; '+row['context'])
  add('ISMN '+row['printed'],True,'Same official illustration; exact qualified presentation.')
  add('M'+row['value'][4:],True,'Same digits as official illustration, historically encoded without checksum change.')
 for row in source['controls']:
  add(row['value'],True,'Independent pre-code MOD10 construction; no assignment assertion.')
  add(row['value'][:-1]+str((int(row['control'])+1)%10),False,'Altered control; no issuer lookup.','invalid_checksum')
 for row in source['boundaries']:
  add(row['value'],True,'Independent range-boundary construction; no membership gate.')
  add(row['separated'],True,'Official lead-digit component partition.')
  add(row['legacy'],True,'Same mathematical control in historical representation.')
 for value in source['positional']+source['zero_boundaries']:add(value,True,'Independent arithmetic, not issued evidence.')
 for value in source['misgrouped']:add(value,False,'Source illustration groups lead3 as3+5 contrary to its own range table; digits valid, grouping malformed.','invalid_format')
 for value in ['','m230671187','M23067118X','979023067118X','ISMN  M230671187','ismn M230671187','M-2306 7118-7','M--2306-7118-7','979-0-230-67118-7','9790.2306.7118.7','Ｍ230671187','M２30671187']:add(value,False,'Outside qualified ASCII grammar.','invalid_format')
 for value in ['M','0','230671187','979023067118','09790230671187']:add(value,False,'Wrong native width.','invalid_length')
 for value in ['9780230671188','9791230671186','0000000000000']:add(value,False,'Correct width but outside ISMN9790.','invalid_component')
 return (json.dumps(rows,indent=4,ensure_ascii=False)+'\n').encode()
if __name__=='__main__':
 p=argparse.ArgumentParser();p.add_argument('--check',action='store_true');a=p.parse_args();data=build();target=ROOT/'tests/Oracle/fixtures/global-ismn.json'
 if a.check:
  if not target.is_file() or target.read_bytes()!=data:raise SystemExit('ISMN fixture drift')
 else:target.write_bytes(data)
 print(f'ISMN source-adjudicated fixture:{len(json.loads(data))}rows; no external oracle execution')
