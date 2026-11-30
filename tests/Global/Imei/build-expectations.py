#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent ETSI 23.003 Annex B vectors and mulberry32 expectations.
No PHP or competitor imports; synthetic bodies imply no assignment or nonassignment.
IMEISV source specimen reconstructs the bare fields in RFC7254 section4.1.
"""
from pathlib import Path
import argparse,copy,json,subprocess,tempfile
HERE=Path(__file__).resolve().parent
MASK=2**32-1

def checked(body):
 assert len(body)==14 and body.isascii() and body.isdecimal()
 products=[int(d)*(2 if i%2 else 1) for i,d in enumerate(body)]
 total=sum(x//10+x%10 for x in products)
 return body+str((-total)%10)

def draws(seed,count):
 state=seed&MASK;out=[]
 for _ in range(count):
  state=(state+0x6D2B79F5)&MASK
  t=((state^(state>>15))*(state|1))&MASK
  t=(t^((t+(((t^(t>>7))*(t|61))&MASK))&MASK))&MASK
  out.append((t^(t>>14))&MASK)
 return out

def build():
 controls={}
 for n in range(100):
  v=checked(str(n).zfill(14));controls.setdefault(v[-1],v)
 assert set(controls)==set('0123456789')
 positional=[]
 for position in range(14):
  for digit in range(1,10):
   body=list('0'*14);body[position]=str(digit);positional.append({'position':position,'digit':str(digit),'imei':checked(''.join(body))})
 boundaries=[]
 for body in ['0'*14,'9'*14,'00000000000001','00000000999999','99999999000000','01234567000000','00000000012345','98000100000000','99999999999999','26053179311383','90420156025763']:
  v=checked(body)
  if v not in boundaries:boundaries.append(v)
 # Annex B.3 table + printed sum53 and CD7 are the source anchor.
 assert checked('26053179311383')=='260531793113837'
 official=[{'imei':'260531793113837','body':'26053179311383','sum':53,'source':'ETSI TS123003 V19.8.0 AnnexB.3 pp154–155'}]
 imei_native={'schema_version':1,'official_examples':official,'controls':[{'control':str(n),'imei':controls[str(n)]} for n in range(10)],'positional':positional,'boundaries':boundaries,'rfc':{'urn':'urn:gsma:imei:90420156-025763-0;vers=0','network':'904201560257630','checked':checked('90420156025763')}}
 imeisv_native={'schema_version':1,'official_examples':[{'imeisv':'9042015602576342','source_urn':'urn:gsma:imei:90420156-025763-0;svn=42','source':'RFC7254 section4.1 p9; bare field reconstruction, not printed bare specimen'}],'boundaries':[{'imeisv':body+str(svn).zfill(2),'imei':checked(body),'tac':body[:8],'snr':body[8:],'svn':str(svn).zfill(2),'reserved':svn==99} for body in ['0'*14,'9'*14,'26053179311383','90420156025763','00000000012345','01234567000000'] for svn in range(100)],'positional':[]}
 for position in range(16):
  for digit in range(1,10):
   value=list('0'*16);value[position]=str(digit);imeisv_native['positional'].append(''.join(value))
 seeds=list(range(2000))+[-1,-42,2147483648,4294967295,4294967296,4294967338,-9223372036854775808,9223372036854775807]
 rows_i=[];rows_sv=[]
 for seed in seeds:
  d=draws(seed,15);body=''.join(str(n*10//2**32) for n in d[:14]);svn=str(d[14]*99//2**32).zfill(2)
  rows_i.append({'seed':seed,'imei':checked(body),'draws_u32':d[:14]})
  rows_sv.append({'seed':seed,'imeisv':body+svn,'draws_u32':d})
 common={'schema_version':1,'algorithm':'mulberry32'}
 return {HERE/'native.generated.json':imei_native,HERE/'faker.generated.json':{**common,'local_draws':14,'rows':rows_i},HERE.parent/'Imeisv'/'native.generated.json':imeisv_native,HERE.parent/'Imeisv'/'faker.generated.json':{**common,'local_draws':15,'rows':rows_sv}}

def self_test():
 data=build()
 with tempfile.TemporaryDirectory(prefix='stdnum-imei-fixtures-') as directory:
  root=Path(directory)
  def emit(rows):
   for path,obj in rows.items():
    target=root/path.parent.name/path.name;target.parent.mkdir(parents=True,exist_ok=True);target.write_text(json.dumps(obj,indent=2)+'\n')
  def verify():return subprocess.run(['node',str(HERE/'verify-independent.mjs'),'--fixture-root',str(root)],capture_output=True).returncode
  emit(data);assert verify()==0,'Restored independent fixtures must pass.'
  cases=[('Imei','native.generated.json','control'),('Imeisv','native.generated.json','reserved'),('Imei','faker.generated.json','draw'),('Imeisv','faker.generated.json','svn'),('Imeisv','faker.generated.json','seed')]
  for kind,name,fault in cases:
   changed=copy.deepcopy(data);entry=next(v for p,v in changed.items() if p.parent.name==kind and p.name==name)
   if fault=='control':entry['controls'][0]['imei']=entry['controls'][0]['imei'][:-1]+'1'
   elif fault=='reserved':entry['boundaries'][99]['reserved']=False
   elif fault=='draw':entry['rows'][42]['draws_u32'][0]^=1
   elif fault=='svn':entry['rows'][42]['imeisv']=entry['rows'][42]['imeisv'][:14]+'99'
   else:entry['rows'][42]['seed']=43
   emit(changed);assert verify()!=0,'Independent reader failed to reject '+fault
   emit(data);assert verify()==0,'Independent reader failed to restore '+fault
 print('Fixture reader discrimination:5 applied corruptions RED and restored GREEN; no production source mutation.')

if __name__=='__main__':
 parser=argparse.ArgumentParser();parser.add_argument('--check',action='store_true');parser.add_argument('--self-test',action='store_true');args=parser.parse_args()
 if args.self_test:self_test()
 for path,data in build().items():
  rendered=json.dumps(data,indent=2)+'\n'
  if args.check:
   if not path.is_file() or path.read_text()!=rendered:raise SystemExit('IMEI/IMEISV fixture drift: '+str(path))
  else:path.write_text(rendered)
 print('Independent expectations:1 AnnexB vector,10 controls,126 IMEI positions,600 SVN boundaries,144 IMEISV positions,2008 seeds per type; '+('exact' if args.check else 'written'))
