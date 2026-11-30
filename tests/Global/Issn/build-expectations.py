#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-first ISSN arithmetic and exact mulberry32 fixtures; no PHP imports.
ISSN International Centre Manual Dec2024, compiled4Nov2026 §§2.2/2.2.2;
GS1 General Specifications26.0 §§1.3.1.11/2.1.3.5.
Constructed numbers are structural examples, never allocation observations.
"""
from pathlib import Path
import argparse,json
HERE=Path(__file__).resolve().parent
MASK=2**32-1

def issn(body):
 assert len(body)==7 and body.isascii() and body.isdecimal()
 result=(-sum(int(d)*(8-i) for i,d in enumerate(body)))%11
 return body+('X' if result==10 else str(result))

def gtin(body):
 assert len(body)==12 and body.isascii() and body.isdecimal()
 total=sum(int(d) for d in body[::2])+3*sum(int(d) for d in body[1::2])
 return body+str((-total)%10)

def sample(seed):
 state=seed&MASK;body=''; draws=[]
 for i in range(7):
  state=(state+0x6D2B79F5)&MASK
  t=((state^(state>>15))*(state|1))&MASK
  t=(t^((t+(((t^(t>>7))*(t|61))&MASK))&MASK))&MASK
  n=(t^(t>>14))&MASK
  draws.append(n);body+=str(n*(9 if i==0 else 10)//2**32)
 return issn(body),draws

def build():
 controls={}
 for n in range(100):
  value=issn(str(n).zfill(7));controls.setdefault(value[-1],value)
 assert len(controls)==11
 positional=[]
 for i in range(7):
  for d in [1,3,7,9]:
   b=list('0000000');b[i]=str(d);positional.append(issn(''.join(b)))
 officials=[
 {'value':'03178471','printed':'0317-8471','source':'https://www.issn.org/understanding-the-issn/what-is-an-issn/','context':'Official format illustration; also Manual/LoC workedcontrol120=>1'},
 {'value':'1050124X','printed':'1050-124X','source':'https://www.issn.org/understanding-the-issn/what-is-an-issn/','context':'Official format illustration; terminalX'},
 {'value':'1092003X','printed':'1092-003X','source':'https://xwiki.issn.org/wiki/manual/download/ManualDocumentation/PDFexport/marc/WebHome/manual-en-marc.pdf','context':'December2024 edition compiled2026-11-04 §2.2 printedexample'},
 {'value':'21623546','printed':'2162-3546','source':'https://xwiki.issn.org/wiki/manual/download/ManualDocumentation/PDFexport/marc/WebHome/manual-en-marc.pdf','context':'December2024 edition compiled2026-11-04 §2.2 numericexample'},
 {'value':'15487180','printed':'1548-7180','source':'https://xwiki.issn.org/wiki/manual/download/ManualDocumentation/PDFexport/marc/WebHome/manual-en-marc.pdf','context':'December2024 edition compiled2026-11-04 §2.2 numericexample; terminalzero'}]
 for row in officials:assert issn(row['value'][:7])==row['value']
 converted=[{'issn':value,'variant':str(v).zfill(2),'gtin13':gtin('977'+value[:7]+str(v).zfill(2))} for value in [x['value'] for x in officials]+list(controls.values()) for v in [0,1,9,10,99]]
 native={'schema_version':1,'official_examples':officials,'controls':[{'control':str(n) if n<10 else 'X','value':controls[str(n) if n<10 else 'X']} for n in range(11)],'positional':positional,'zero_boundaries':[issn('0'*n+'1'*(7-n)) for n in range(8)],'leading9':[issn('9000000'),issn('9999999')],'conversions':converted,'gs1_discrepancy':{'source_issn':'0174736X','body_sum':118,'body_remainder':8,'constructed_correction':'01747363','gtin13':'9770174736005','gs1_body_sum':sum(int(d) for d in '977017473600'[::2])+3*sum(int(d) for d in '977017473600'[1::2])}}
 seeds=list(range(2000))+[-1,-42,2147483648,4294967295,4294967296,4294967338,-9223372036854775808,9223372036854775807]
 faker={'schema_version':1,'algorithm':'mulberry32','local_draws':7,'domain':'first0..8 followed by six0..9 decimal draws; exactMOD11; library sampling policy, not allocation', 'rows':[{'seed':s,'issn':sample(s)[0],'draws_u32':sample(s)[1]} for s in seeds]}
 assert issn('0174736')=='01747363' and gtin('977017473600')=='9770174736005'
 return {'native.generated.json':native,'faker.generated.json':faker}

if __name__=='__main__':
 parser=argparse.ArgumentParser();parser.add_argument('--check',action='store_true');args=parser.parse_args()
 for name,obj in build().items():
  path=HERE/name;data=json.dumps(obj,indent=2,ensure_ascii=False)+'\n'
  if args.check:
   if not path.is_file() or path.read_text()!=data:raise SystemExit('ISSN fixture drift: '+name)
  else:path.write_text(data)
 print('ISSN independently constructed:5official,11controls,28positional,80conversions,2008seeds; '+('exact' if args.check else 'written'))
