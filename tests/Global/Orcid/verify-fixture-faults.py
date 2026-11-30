#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Apply/read back/restore malformed and stale numeric fixtures, never prose."""
import argparse
import hashlib
import json
import shutil
import subprocess
from pathlib import Path

HERE = Path(__file__).resolve().parent
parser = argparse.ArgumentParser()
parser.add_argument('--out', required=True)
args = parser.parse_args()
out = Path(args.out).resolve()
if out.exists(): raise SystemExit('Preserve earlier fixture evidence: select a fresh --out')
out.mkdir(parents=True)
source = out/'fixtures'; source.mkdir()
names = ['native.generated.json','faker.generated.json']
for name in names: shutil.copy2(HERE/name, source/name)
original = {name:(source/name).read_bytes() for name in names}
modes = {name:(source/name).stat().st_mode for name in names}


def run(label, expect_green):
    command = ['node',str(HERE/'verify-independent.mjs'),'--fixtures='+str(source)]
    child = subprocess.run(command,capture_output=True,text=True)
    (out/(label+'.out')).write_text(child.stdout+child.stderr)
    if expect_green:
        data = json.loads(child.stdout)
        assert child.returncode == 0 and data['status']=='PASS' and data['seeds']==2008 and data['checks']==18561
    else:
        assert child.returncode != 0 and any(marker in child.stderr for marker in ['AssertionError','SyntaxError']),child.stdout+child.stderr
        data = None
    return {'exit':child.returncode,'data':data,'command':command}


run('control',True)
cases = [
    ('foreign-identifier','native.generated.json',lambda data:data.update(identity='International Standard Name Identifier')),
    ('stale-comparison-standard','native.generated.json',lambda data:data.update(comparison_standard='ISO 27729:2012 Annex A')),
    ('wrong-mod11-weight','native.generated.json',lambda data:data['weights'].__setitem__(0,9)),
    ('wrong-target-remainder','native.generated.json',lambda data:data.update(target_remainder=0)),
    ('missing-official-specimen','native.generated.json',lambda data:data['official_examples'].pop()),
    ('damaged-official-control','native.generated.json',lambda data:data['official_examples'][0].update(value='0000000218250098')),
    ('missing-control-outcome','native.generated.json',lambda data:data['controls'].pop()),
    ('damaged-boundary-control','native.generated.json',lambda data:data['boundaries'].__setitem__(0,'0000000149999993')),
    ('wrong-faker-domain','faker.generated.json',lambda data:data.update(prefix='00000003')),
    ('missing-seed','faker.generated.json',lambda data:data['rows'].pop()),
    ('duplicated-seed','faker.generated.json',lambda data:data['rows'].__setitem__(42,data['rows'][41])),
    ('wrong-independent-word','faker.generated.json',lambda data:data['rows'][42]['draws_u32'].__setitem__(0,1)),
    ('wrong-generated-control','faker.generated.json',lambda data:data['rows'][42].update(orcid='0000000264861527')),
    ('malformed-json','native.generated.json',None),
]
records=[]
for label,name,mutate in cases:
    path=source/name
    if mutate is None: applied=b'{"schema_version":'
    else:
        data=json.loads(original[name]);mutate(data)
        applied=(json.dumps(data,indent=2)+'\n').encode()
    assert applied != original[name]
    path.write_bytes(applied)
    assert path.read_bytes()==applied and path.stat().st_mode==modes[name]
    try:
        red=run(label+'-red',False)
    finally:
        path.write_bytes(original[name])
    assert all((source/member).read_bytes()==original[member] and (source/member).stat().st_mode==modes[member] for member in names)
    green=run(label+'-restored',True)
    records.append({'name':label,'fixture':name,'applied_sha256':hashlib.sha256(applied).hexdigest(),
                    'restored_sha256':hashlib.sha256(original[name]).hexdigest(),'strict_data_rejection':True,'red':red,'green':green})
record={'status':'PASS','controls':len(records),'fixture_sha256':{name:hashlib.sha256(value).hexdigest() for name,value in original.items()},
        'reader':str(HERE/'verify-independent.mjs'),'reader_sha256':hashlib.sha256((HERE/'verify-independent.mjs').read_bytes()).hexdigest(),'cases':records}
(out/'result.json').write_text(json.dumps(record,indent=2)+'\n')
print(json.dumps({'status':'PASS','controls':len(records),'out':str(out)}))
