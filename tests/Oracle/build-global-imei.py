#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""ETSI/RFC source-adjudicated IMEI and IMEISV observations, not external-oracle verdicts."""
from pathlib import Path
import argparse,copy,json
ROOT=Path(__file__).resolve().parents[2]

def check(value):
 if len(value)!=15 or not value.isascii() or not value.isdecimal():return False
 doubled='0246813579'
 return sum(int(doubled[int(d)]) if i%2 else int(d) for i,d in enumerate(value))%10==0

def load(path):return json.loads((ROOT/path).read_text())

def build(imei=None,sv=None):
 imei=load('tests/Global/Imei/native.generated.json') if imei is None else imei
 sv=load('tests/Global/Imeisv/native.generated.json') if sv is None else sv
 if len(imei['official_examples'])!=1 or len(imei['controls'])!=10 or len(imei['positional'])!=126 or len(imei['boundaries'])!=10:raise ValueError('Incomplete IMEI native fixture')
 if imei['official_examples'][0]['imei']!='260531793113837' or imei['official_examples'][0]['sum']!=53:raise ValueError('Incorrect AnnexB source anchor')
 if ''.join(row['control'] for row in imei['controls'])!='0123456789':raise ValueError('Incomplete check-digit population')
 if len(sv['official_examples'])!=1 or len(sv['boundaries'])!=600 or len(sv['positional'])!=144:raise ValueError('Incomplete IMEISV native fixture')
 if sv['official_examples'][0]['imeisv']!='9042015602576342':raise ValueError('Incorrect RFC specimen field reconstruction')
 rows_i=[];rows_s=[]
 def add(rows,value,valid,note,reason=None):
  row={'input':value,'valid':valid,'note':note}
  if reason is not None:row['reason']=reason
  rows.append(row)
 values=[row['imei'] for row in imei['official_examples']+imei['controls']+imei['positional']]+imei['boundaries']
 for value in values:
  if not check(value):raise ValueError('Incorrect IMEI source control')
  add(rows_i,value,True,'ETSI AnnexB illustration or independent pre-code structural construction; no device/allocation assertion.')
 for row in imei['controls']:
  for position in range(15):
   value=row['imei'];mutant=value[:position]+str((int(value[position])+1)%10)+value[position+1:]
   if check(mutant):raise ValueError('Nondiscriminating IMEI single-position fault')
   add(rows_i,mutant,False,'Independent single-position decimal change at position'+str(position)+'.','invalid_checksum')
 for row in sv['boundaries']:
  raw=row['imeisv']
  if len(raw)!=16 or not raw.isascii() or not raw.isdecimal() or raw!=row['tac']+row['snr']+row['svn'] or row['reserved']!=(row['svn']=='99') or not check(row['imei']):raise ValueError('Incorrect IMEISV structure/reservation fixture')
  add(rows_s,raw,True,'Independent8+6+2decimal construction; SVN99 structurally accepted as reserved, not current ordinary allocation.')
 for raw in [sv['official_examples'][0]['imeisv']]+sv['positional']:
  if len(raw)!=16 or not raw.isascii() or not raw.isdecimal():raise ValueError('Incorrect IMEISV decimal fixture')
  add(rows_s,raw,True,'RFC7254 field reconstruction or independent positional construction; no SVN checksum.')
 for rows,raw,width in [(rows_i,'260531793113837',15),(rows_s,'9042015602576342',16)]:
  for pad in [' ','\t','\r','\n','\v','\f',' \t\r\n\v\f']:add(rows,pad+raw+pad,True,'Library policy: six outer ASCII whitespace bytes only.')
  for size in [1,width-2,width-1,width+1,width+2]:add(rows,'0'*size,False,'Wrong native checked/display or software-version width.','invalid_length')
  for value in ['',raw[:8]+'-'+raw[8:],raw[:8]+' '+raw[8:],'IMEI:'+raw,'urn:gsma:imei:90420156-025763-0;svn=42','urn:gsma:imei:90420156-025763-0;vers=0',raw[:-1]+'X','+'+raw,raw+'\0','\u00a0'+raw,raw+'\u200b',''.join(chr(0xff10+int(d)) for d in raw),''.join(chr(0x660+int(d)) for d in raw)]:add(rows,value,False,'Outside bare ASCII decimal API; no wrapper or Unicode digit inference.','invalid_format')
 add(rows_i,'260531793113830',False,'AnnexB body with transmitted zero spare is not the checked display.','invalid_checksum')
 return {'global-imei.json':rows_i,'global-imeisv.json':rows_s}

def self_test():
 i=load('tests/Global/Imei/native.generated.json');s=load('tests/Global/Imeisv/native.generated.json')
 for tag in ['anchor','control','reservation','structure']:
  a=copy.deepcopy(i);b=copy.deepcopy(s)
  if tag=='anchor':a['official_examples'][0]['imei']='260531793113830'
  elif tag=='control':a['controls'][0]['imei']='000000000000001'
  elif tag=='reservation':b['boundaries'][99]['reserved']=False
  else:b['boundaries'][0]['imeisv']='00000000000000X0'
  try:build(a,b)
  except ValueError:pass
  else:raise AssertionError('Source bridge did not reject '+tag)
  assert build(i,s)==build()
 print('Oracle source bridge:4 applied source-fixture corruptions RED and restored GREEN.')

if __name__=='__main__':
 parser=argparse.ArgumentParser();parser.add_argument('--check',action='store_true');parser.add_argument('--self-test',action='store_true');args=parser.parse_args()
 if args.self_test:self_test()
 for name,rows in build().items():
  path=ROOT/'tests/Oracle/fixtures'/name;data=json.dumps(rows,ensure_ascii=False,indent=4)+'\n'
  if args.check:
   if not path.is_file() or path.read_text()!=data:raise SystemExit('Source-adjudicated oracle fixture drift: '+name)
  else:path.write_text(data)
  print(name+': '+str(len(rows))+' source-adjudicated observations; no external oracle executed')
