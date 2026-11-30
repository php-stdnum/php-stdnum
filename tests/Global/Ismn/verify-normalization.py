#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent split-based ISMN envelope/checksum review against an own-source PHP.
Builds a bounded adversarial input set without production-generated expectations.
"""
import argparse,json,subprocess
from pathlib import Path
ASCII=' \t\n\r\v\f'
def digits(s):return bool(s)and all('0'<=c<='9'for c in s)
def canonical(value):
 if len(value.encode())>128:return None
 value=value.strip(ASCII)
 if value.startswith('ISMN '):value=value[5:]
 if digits(value):raw=value
 elif value.startswith('M')and digits(value[1:]):raw='9790'+value[1:]
 else:
  # Tokenize exact components. Prefix-internal hyphen is separate from separators.
  legacy=value.startswith('M');tail=None
  if value.startswith('979-0'):tail=value[5:]
  elif value.startswith('9790'):tail=value[4:]
  elif value.startswith('979 0'):tail=value[5:]
  elif legacy:tail=value[1:]
  if tail is None:return None
  if tail.startswith('-'):sep='-';tail=tail[1:]
  elif tail.startswith(' '):sep=' ';tail=tail[1:]
  elif legacy:sep='-' if '-'in tail else ' '
  else:return None
  # Full-space prefix never combines with hyphen component separators.
  if value.startswith('979 0')and sep!=' ':return None
  parts=tail.split(sep)
  if len(parts)!=3 or not all(digits(p)for p in parts):return None
  reg,item,c=parts
  if len(c)!=1 or len(reg)+len(item)!=8:return None
  width=[3,4,4,4,5,5,5,6,6,7][int(reg[0])]
  if len(reg)!=width:return None
  raw='9790'+reg+item+c
 if len(raw)!=13 or not raw.startswith('9790')or not digits(raw):return None
 if sum(int(d)*(1 if i%2==0 else 3)for i,d in enumerate(raw))%10:return None
 return raw

def main():
 p=argparse.ArgumentParser();p.add_argument('--package',type=Path,required=True);p.add_argument('--php',required=True);p.add_argument('--out',type=Path,required=True);a=p.parse_args();root=a.package.resolve();f=json.loads((root/'tests/Global/Ismn/native.generated.json').read_text());values=set()
 for row in f['boundaries']:
  raw=row['value'];parts=row['separated'].split('-');r,i,c=parts[2:]
  for variant in [raw,'M'+raw[4:],row['separated'],f'9790-{r}-{i}-{c}',f'9790 {r} {i} {c}',f'979-0 {r} {i} {c}',f'979 0 {r} {i} {c}',f'M-{r}-{i}-{c}',f'M {r} {i} {c}',f'M{r}-{i}-{c}',f'M{r} {i} {c}']:
   for mark in ['', 'ISMN ']:
    text=mark+variant;values.update([text,ASCII+text+ASCII,' '*(128-len(text))+text,' '*(129-len(text))+text])
  for pos in range(len(raw)+1):
   for char in ['-',' ','\t','\0','X','m','Ｍ','٠']:
    values.add(raw[:pos]+char+raw[pos:])
  for text in [row['separated'],f'M-{r}-{i}-{c}']:
   for pos,char in enumerate(text):
    for replacement in ['-',' ','\t','.','−','0','9']:
     values.add(text[:pos]+replacement+text[pos+1:])
 for row in f['official_examples']:values.update([row['value'],row['printed'],'ISMN '+row['printed']])
 values=sorted(values);expected=[canonical(v)for v in values]
 code='require "vendor/autoload.php";$r=new ReflectionClass(Stdnum\\Global\\Ismn::class);$out=[];foreach(json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR)as$v){$out[]=Stdnum\\Global\\Ismn::tryParse($v)?->compact();}echo json_encode([PHP_VERSION,realpath($r->getFileName()),$out],JSON_THROW_ON_ERROR);'
 r=subprocess.run([a.php,'-r',code],cwd=root,input=json.dumps(values),capture_output=True,text=True,check=True);version,path,actual=json.loads(r.stdout)
 assert path==str(root/'src/Global/Ismn.php'),'Foreign source';assert len(actual)==len(expected)>5000
 changes=[{'input':v,'expected':e,'actual':o}for v,e,o in zip(values,expected,actual)if e!=o]
 a.out.parent.mkdir(parents=True,exist_ok=True);a.out.write_text(json.dumps({'php':version,'source':path,'inputs':len(values),'valid':sum(x is not None for x in expected),'changes':changes},indent=2)+'\n')
 assert not changes,changes[:5]
 # Prove this reader rejects an incorrect normalization output, independent of source faults.
 incorrect=actual.copy();idx=next(i for i,x in enumerate(expected)if x is not None);incorrect[idx]=None
 assert any(e!=o for e,o in zip(expected,incorrect))
 print(json.dumps({'php':version,'inputs':len(values),'valid':sum(x is not None for x in expected),'changes':len(changes),'incorrect_output_control':True}))
if __name__=='__main__':main()
