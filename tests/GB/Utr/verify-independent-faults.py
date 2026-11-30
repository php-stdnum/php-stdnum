#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Physically prove the independent own-loader arithmetic/PRNG probe discriminates."""
from pathlib import Path
from concurrent.futures import ThreadPoolExecutor
import argparse,subprocess,json,shutil,hashlib
p=argparse.ArgumentParser(description=__doc__);p.add_argument('--source',type=Path,required=True);p.add_argument('--out',type=Path,required=True);a=p.parse_args();source=a.source.resolve();out=a.out.resolve();out.mkdir(parents=True,exist_ok=False);repo=Path(__file__).resolve().parents[3];probe=repo/'tests/GB/Utr/verify-independent.py'
sha=lambda b:hashlib.sha256(b).hexdigest()
specs=[
 ('lookup','src/GB/Internal/UtrChecksum.php',b'[2, 1, 9, 8, 7, 6, 5, 4, 3, 2, 1]',b'[1, 1, 9, 8, 7, 6, 5, 4, 3, 2, 1]',b'AssertionError: independent mulberry32/checksum'),
 ('seed','src/GB/Utr.php',b'$rng = Fake::rng($seed);',b'$rng = Fake::rng($seed === null ? null : ($seed ^ 1));',b'AssertionError: independent mulberry32/checksum'),
 ('rng','src/GB/Utr.php',b'$rng = Fake::rng($seed);',b'$rng = Fake::rng($seed); mt_rand();',b'AssertionError: seeded exact global RNG state'),
 ('clock','src/GB/Utr.php',b'$rng = Fake::rng($seed);',b"$rng = Fake::rng($seed === null ? null : ($seed ^ ($now?->format('Y') === '1850' ? 1 : 0)));",b'AssertionError: seed/argument/clock'),
]
def lane(version):
 directory=out/('php'+version);directory.mkdir();tree=directory/'physical';tree.mkdir();hashes={}
 for d in ['src','resources']:
  shutil.copytree(source/d,tree/d)
  for path in(tree/d).rglob('*'):
   if path.is_file():
    name=str(path.relative_to(tree));assert not path.is_symlink() and path.read_bytes()==(source/name).read_bytes();hashes[name]=sha(path.read_bytes())
 def run(label):
  target=directory/label;c=subprocess.run(['python3',str(probe),'--source='+str(tree),'--out='+str(target),'--php='+version],capture_output=True);(directory/(label+'.stdout')).write_bytes(c.stdout);(directory/(label+'.stderr')).write_bytes(c.stderr);return c,target
 c,work=run('control');assert c.returncode==0 and not c.stderr;control=json.loads((work/'result.json').read_text())[0];assert control['seeds']==2007 and control['checks']>16000
 results=[]
 for name,relative,old,new,error in specs:
  path=tree/relative;original=path.read_bytes();assert original.count(old)==1;changed=original.replace(old,new,1)
  try:
   path.write_bytes(changed);assert path.read_bytes()==changed and changed!=original
   assert subprocess.run(['php'+version,'-l',str(path)],capture_output=True).returncode==0
   c,target=run(name+'-applied');assert c.returncode!=0 and error in c.stderr
   child=json.loads((target/('php'+version+'.stdout')).read_bytes());assert len(child['rows'])==2007 and len(child['grammar'])>20 and not(target/('php'+version+'.stderr')).read_bytes()
   result=dict(control=name,version=version,assertion_failure=error.decode(),complete_seed_rows=2007,applied_readback=True,before_sha256=sha(original),applied_sha256=sha(changed))
  finally:
   path.write_bytes(original);assert path.read_bytes()==original
  c,target=run(name+'-restored');assert c.returncode==0 and not c.stderr
  result.update(restored_exactly=True,restored_checks=json.loads((target/'result.json').read_text())[0]['checks']);results.append(result)
 assert all(sha((tree/n).read_bytes())==h for n,h in hashes.items());(directory/'result.json').write_text(json.dumps(dict(controls=results,source_sha256=hashes),indent=2)+'\n');print(version,len(results),'independent physical controlsGREEN',flush=True);return results
with ThreadPoolExecutor(3)as pool:results=list(pool.map(lane,['8.3','8.4','8.5']))
(out/'result.json').write_text(json.dumps(results,indent=2)+'\n')
