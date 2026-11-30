#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent arbitrary-precision arithmetic and own-loader UTR observations."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import argparse,subprocess,json,hashlib,time
p=argparse.ArgumentParser(description=__doc__);p.add_argument('--source',type=Path,required=True);p.add_argument('--out',type=Path,required=True);p.add_argument('--php',choices=['8.3','8.4','8.5']);a=p.parse_args();root=a.source.resolve();out=a.out.resolve();out.mkdir(parents=True,exist_ok=False);script=Path(__file__).resolve().with_suffix('.php')
lookup=(2,1,9,8,7,6,5,4,3,2,1);weights=(6,7,8,9,10,5,4,3,2);mask=(1<<32)-1
# Integer multiplication uses Python's arbitrary-precision ints, independently of
# PHP's split multiplication. This directly evaluates the mulberry32 equation.
def expected(seed):
 t=(seed+0x6d2b79f5)&mask
 t=((t^(t>>15))*(t|1))&mask
 t=(t^(t+(((t^(t>>7))*(t|61))&mask)))&mask
 draw=(t^(t>>14))&mask
 body=f'{(draw*1000000000)//4294967296:09}'
 return str(lookup[sum(int(d)*w for d,w in zip(body,weights))%11])+body

def lane(version):
 start=time.monotonic();cmd=['php'+version,str(script),str(root)];c=subprocess.run(cmd,capture_output=True);(out/('php'+version+'.stdout')).write_bytes(c.stdout);(out/('php'+version+'.stderr')).write_bytes(c.stderr)
 assert c.returncode==0 and not c.stderr,'Independent own-loader PHP child failed before observations'
 data=json.loads(c.stdout);checks=0
 def check(value,label):
  nonlocal checks
  checks+=1
  assert value,label
 check(len(data['rows'])==2007,'complete seed population')
 for seed,value,pos,clock,omitted,reason,canonical,separated,masked,after,before in data['rows']:
  check(value==expected(seed),'independent mulberry32/checksum '+str(seed));check(value==pos==clock==omitted,'seed/argument/clock '+str(seed));check(len(value)==10 and value.isascii()and value.isdigit(),'canonical digits');check(reason is None and canonical==value,'parse closure');check(separated==value[:5]+' '+value[5:],'native separated');check(masked==value[0]+'*'*8+value[-1],'native mask');check(after==before,'seeded exact global RNG state');check(int(value[0])==lookup[sum(int(d)*w for d,w in zip(value[1:],weights))%11],'independent weighted sum')
 seed,value,after,before=data['unseeded'];check(value==expected(seed),'unseeded exactly shared seed draw');check(after==before,'unseeded exact postdraw RNG')
 for original,canonical,reason in data['grammar']:
  check(reason is None and canonical==original.strip(' \t\r\n\v\f').replace(' ','').replace('K','').replace('k',''),'bounded known grammar')
 for value,reason,canonical in data['reasons']:
  check(reason is not None and canonical is None,'unsupported grammar/checksum '+repr(value))
 check([row[2]for row in data['exceptions']]==['InvalidChecksum','TooLarge'],'reason precedence')
 for original,value,reason,message in data['exceptions']:
  check((original==value)if len(original)<=128 else(len(value)<=128 and value!=original),'exact bounded original exception input');check('12345'not in message and '22345'not in message,'safe fixed exception message')
 check(data['metadata']['id']=='gb.utr' and data['metadata']['iso']=='GB' and data['metadata']['kind']=='tax' and data['metadata'].get('kinds',['tax'])==['tax'],'Tax only no holder inference')
 check(all(Path(row['path']).is_relative_to(root/'src')for row in data['paths'].values()),'actual source paths')
 elapsed=time.monotonic()-start;check(elapsed<60,'bounded execution')
 result=dict(binary='php'+version,version=data['version'],source=str(root),seeds=2007,checks=checks,elapsed_seconds=elapsed,actual_source_paths=data['paths'],observations_sha256=hashlib.sha256(c.stdout).hexdigest(),command=cmd)
 (out/('php'+version+'.json')).write_text(json.dumps(result,indent=2)+'\n');print(version,checks,'independent checks GREEN',flush=True);return result
versions=[a.php]if a.php else['8.3','8.4','8.5']
with ThreadPoolExecutor(len(versions))as pool:results=list(pool.map(lane,versions))
(out/'result.json').write_text(json.dumps(results,indent=2)+'\n')
