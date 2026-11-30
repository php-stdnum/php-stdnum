#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent ISMN specimens: Agency Users' Manual2016 §§2.1.4/2.2/10.
Historical M contributes3*3=9; modern9790 contributes39. No runtime imports.
"""
import argparse,json
from pathlib import Path
HERE=Path(__file__).resolve().parent
MASK=2**32-1

def complete(body):
 assert len(body)==8 and body.isascii() and body.isdecimal()
 check=(-39-sum(map(int,body[::2]))-3*sum(map(int,body[1::2])))%10
 return '9790'+body+str(check)

def separated(raw):
 body=raw[4:12];width=[3,4,4,4,5,5,5,6,6,7][int(body[0])]
 return '979-0-'+body[:width]+'-'+body[width:]+'-'+raw[-1]

def sample(seed):
 state=seed&MASK;body='3';draws=[]
 for _ in range(7):
  state=(state+0x6D2B79F5)&MASK
  t=((state^(state>>15))*(state|1))&MASK
  t=(t^((t+(((t^(t>>7))*(t|61))&MASK))&MASK))&MASK
  n=(t^(t>>14))&MASK;draws.append(n);body+=str(n*10//2**32)
 return complete(body),draws

def build():
 officials=[
  {'value':'9790230671187','printed':'M-2306-7118-7','source':'https://ismn-international.org/ismn/the-ismn/','context':'Agency historical example'},
  {'value':'9790345246805','printed':'979-0-3452-4680-5','source':'https://ismn-international.org/web_ismn_users_manual_2016/','context':'2016§2.1.4 worked MOD10 example; sum95/control5'},
  {'value':'9790260000438','printed':'979-0-2600-0043-8','source':'https://loc.gov/ismn/structure.html','context':'US Agency worked example; sum72/control8'},
  {'value':'9790692006282','printed':'M69200-628-2','source':'https://loc.gov/marc/bibliographic/bd024.html','context':'MARC024 input/display illustration; corresponding modern979-0-69200-628-2'},
  {'value':'9790299102349','printed':'979-0-2991-0234-9','source':'https://ismn-international.org/web_ismn_users_manual_2016/','context':'2016§2.2 registrant extraction illustration'}]
 for row in officials:assert complete(row['value'][4:12])==row['value']
 controls={}
 for n in range(100):
  value=complete(str(n).zfill(8));controls.setdefault(value[-1],value)
 boundaries=[]
 for lead in range(10):
  for suffix in ['0000000','9999999']:
   value=complete(str(lead)+suffix);boundaries.append({'value':value,'separated':separated(value),'legacy':'M'+value[4:]})
 positional=[]
 for i in range(8):
  for d in [1,3,7,9]:
   body=list('00000000');body[i]=str(d);positional.append(complete(''.join(body)))
 seeds=list(range(2000))+[-1,-42,2147483648,4294967295,4294967296,4294967338,-9223372036854775808,9223372036854775807]
 native={'schema_version':1,'official_examples':officials,'controls':[{'control':str(i),'value':controls[str(i)]} for i in range(10)],'boundaries':boundaries,'positional':positional,'zero_boundaries':[complete('0'*n+'1'*(8-n)) for n in range(9)],'misgrouped':['M-345-24680-5','979-0-345-24680-5']}
 faker={'schema_version':1,'algorithm':'mulberry32','local_draws':7,'domain':'97903 plus seven decimal draws and exact MOD10; structural sampling policy, not allocation','rows':[{'seed':s,'ismn':sample(s)[0],'draws_u32':sample(s)[1]} for s in seeds]}
 return {'native.generated.json':native,'faker.generated.json':faker}
if __name__=='__main__':
 parser=argparse.ArgumentParser();parser.add_argument('--check',action='store_true');args=parser.parse_args()
 for name,obj in build().items():
  path=HERE/name;data=json.dumps(obj,indent=2,ensure_ascii=False)+'\n'
  if args.check:
   if not path.is_file() or path.read_text()!=data:raise SystemExit('ISMN fixture drift: '+name)
  else:path.write_text(data)
 print('ISMN independently constructed:5official,10controls,20range-boundaries,32positional,2008seeds; '+('exact' if args.check else 'written'))
