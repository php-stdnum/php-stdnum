#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove ISMN independent fixture/source readers discriminate actual byte faults."""
import argparse,hashlib,json,shutil,subprocess,tempfile
from pathlib import Path
ROOT=Path(__file__).resolve().parents[3]
p=argparse.ArgumentParser();p.add_argument('--sources',required=True);p.add_argument('--out',required=True);a=p.parse_args();out=Path(a.out);out.mkdir(parents=True,exist_ok=True)
records=[]
with tempfile.TemporaryDirectory(prefix='ismn-source-controls-') as tmp:
 root=Path(tmp);native=root/'tests/Global/Ismn';native.parent.mkdir(parents=True)
 shutil.copytree(ROOT/'tests/Global/Ismn',native)
 oracle=root/'tests/Oracle';(oracle/'fixtures').mkdir(parents=True)
 shutil.copyfile(ROOT/'tests/Oracle/build-global-ismn.py',oracle/'build-global-ismn.py')
 shutil.copyfile(ROOT/'tests/Oracle/fixtures/global-ismn.json',oracle/'fixtures/global-ismn.json')
 source=root/'sources';shutil.copytree(a.sources,source,ignore=shutil.ignore_patterns('*.pdf','*.pdf.txt'))
 js=['node',str(native/'verify-independent.mjs'),str(root)]
 ob=['python3',str(native/'build-observed-publications.py'),'--sources',str(source),'--check']
 ora=['python3',str(oracle/'build-global-ismn.py'),'--check']
 def run(command):return subprocess.run(command,capture_output=True,text=True)
 for cmd in [js,ob,ora]:
  r=run(cmd);assert r.returncode==0,r.stderr
 def fault(name,path,change,command):
  original=path.read_bytes();changed=change(original);assert changed!=original
  try:
   path.write_bytes(changed);assert path.read_bytes()==changed
   r=run(command);(out/(name+'.log')).write_text(r.stdout+r.stderr)
   assert r.returncode!=0,'Reader failed to discriminate '+name
   records.append({'fault':name,'before_sha256':hashlib.sha256(original).hexdigest(),'applied_sha256':hashlib.sha256(changed).hexdigest(),'returncode':r.returncode})
  finally:path.write_bytes(original)
  assert path.read_bytes()==original
  restored=run(command);assert restored.returncode==0,restored.stderr
 def mutate(fn):
  def transform(data):
   obj=json.loads(data);fn(obj);return (json.dumps(obj,indent=2)+'\n').encode()
  return transform
 fault('wrong-official-control',native/'native.generated.json',mutate(lambda x:x['official_examples'][0].update(value='9790230671188')),js)
 fault('missing-boundary',native/'native.generated.json',mutate(lambda x:x['boundaries'].pop()),js)
 fault('wrong-group-boundary',native/'native.generated.json',mutate(lambda x:x['boundaries'][0].update(separated='979-0-0000-0000-1')),js)
 fault('wrong-faker-output',native/'faker.generated.json',mutate(lambda x:x['rows'][42].update(ismn='9790300000002')),js)
 fault('wrong-faker-draw',native/'faker.generated.json',mutate(lambda x:x['rows'][42]['draws_u32'].__setitem__(0,0)),js)
 fault('omitted-faker-seed',native/'faker.generated.json',mutate(lambda x:x['rows'].pop()),js)
 fault('oracle-wrong-control',native/'native.generated.json',mutate(lambda x:x['controls'][0].update(value='9790000000000')),ora)
 fault('oracle-omitted-official',native/'native.generated.json',mutate(lambda x:x['official_examples'].pop()),ora)
 fault('publisher-missing-ismn',source/'henle-hn9800.html',lambda b:b.replace(b'979-0-2018-9800-1',b'979-0-2018-9800-2'),ob)
 fault('publisher-wrong-product',source/'henle-hn971.html',lambda b:b.replace(b'HN 971',b'HN 972'),ob)
 fault('publisher-nonutc-time',source/'receipts.json',mutate(lambda x:next(r for r in x if r['file']=='henle-hn971.html').update(retrieved_utc='2026-11-10T03:34:54+03:00')),ob)
(out/'summary.json').write_text(json.dumps({'passed':True,'controls':len(records),'records':records},indent=2)+'\n')
print(json.dumps({'passed':True,'controls':len(records),'restored_green':True}))
