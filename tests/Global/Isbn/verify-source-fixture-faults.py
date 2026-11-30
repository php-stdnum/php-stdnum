#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove bounded ISBN source/fixture collectors reject physical defects.
Uses genuine PDFs acquired separately and a disposable no-Git package. No prose
linting or protected-source archive is installed in the public library.
"""
import argparse,hashlib,json,stat,subprocess
from pathlib import Path
import xml.etree.ElementTree as ET

def digest(raw):return hashlib.sha256(raw).hexdigest()

def reject_range_copy(package):
    # Inspect one explicitly forbidden data FORMAT, never documentation wording.
    for path in (package/'resources').rglob('*.xml'):
        try:root=ET.fromstring(path.read_bytes())
        except ET.ParseError:continue
        if root.tag=='ISBNRangeMessage':raise ValueError('Restricted ISBN range-message data was bundled')

def main():
    p=argparse.ArgumentParser();p.add_argument('--package',type=Path,required=True);p.add_argument('--canada',type=Path,required=True);p.add_argument('--openstax',type=Path,required=True);p.add_argument('--retrieved-at',required=True);p.add_argument('--ranges',type=Path,required=True);p.add_argument('--output',type=Path,required=True);a=p.parse_args()
    package=a.package.resolve();out=a.output.resolve();out.mkdir(parents=True,exist_ok=True);assert not(package/'.git').exists()
    cp=out/'canada.pdf';op=out/'openstax.pdf';cp.write_bytes(a.canada.read_bytes());op.write_bytes(a.openstax.read_bytes())
    base=['python3','tests/Global/Isbn/build-observed-books.py','--canada',str(cp),'--openstax',str(op),'--retrieved-at',a.retrieved_at,'--check']
    commands={'observations':base,'native':['python3','tests/Global/Isbn/build-expectations.py','--check'],'oracle':['python3','tests/Oracle/build-global-isbn.py','--check']}
    def run(kind,label):
        if kind=='range':
            try:reject_range_copy(package);return 0
            except ValueError as error:(out/(label+'.log')).write_text(str(error)+'\n');return 2
        result=subprocess.run(commands[kind],cwd=package,capture_output=True,text=True,timeout=40)
        (out/(label+'.log')).write_text(result.stdout+result.stderr)
        return result.returncode
    for kind in [*commands,'range']:assert run(kind,'baseline-'+kind)==0
    observations=package/'tests/Global/Isbn/observed-books.json';native=package/'tests/Global/Isbn/native.generated.json';oracle=package/'tests/Oracle/fixtures/global-isbn13.json'
    def json_change(raw,kind):
        data=json.loads(raw)
        if kind=='publisher':data['observations'][0]['publisher']='Invented official publisher'
        elif kind=='missing':data['observations'].pop()
        elif kind=='native':data['controls10'][0]['value']='0000000001'
        else:data[0]['valid']=not data[0]['valid']
        return (json.dumps(data,indent=2)+'\n').encode()
    rows=[('malformed-HTML-instead-of-PDF',cp,lambda raw:b'<!doctype html><title>not a PDF</title>','observations'),
          ('stale-wrong-Canadian-publication',cp,lambda raw:op.read_bytes(),'observations'),
          ('stale-wrong-OpenStax-publication',op,lambda raw:cp.read_bytes(),'observations'),
          ('false-official-publisher-observation',observations,lambda raw:json_change(raw,'publisher'),'observations'),
          ('missing-publication-observation',observations,lambda raw:json_change(raw,'missing'),'observations'),
          ('stale-source-first-control',native,lambda raw:json_change(raw,'native'),'native'),
          ('corrupt-Oracle-adjudication',oracle,lambda raw:json_change(raw,'oracle'),'oracle')]
    receipts=[]
    for name,path,change,kind in rows:
        before=path.read_bytes();mode=stat.S_IMODE(path.stat().st_mode);after=change(before);assert before!=after
        try:
            path.write_bytes(after);assert path.read_bytes()==after
            assert run(kind,name+'-red')!=0,(name,'Collector accepted malformed/stale capture')
        finally:
            path.write_bytes(before);path.chmod(mode);assert path.read_bytes()==before and stat.S_IMODE(path.stat().st_mode)==mode
        assert run(kind,name+'-green')==0
        receipts.append({'name':name,'before_sha256':digest(before),'applied_sha256':digest(after),'restored_sha256':digest(path.read_bytes()),'strict_rejection':True})
    restricted=package/'resources/registry/isbn-ranges-unlicensed.xml';assert not restricted.exists()
    raw=a.ranges.read_bytes();assert ET.fromstring(raw).tag=='ISBNRangeMessage'
    try:
        restricted.write_bytes(raw);assert restricted.read_bytes()==raw
        assert run('range','unlicensed-range-data-red')!=0
    finally:restricted.unlink();assert not restricted.exists()
    assert run('range','unlicensed-range-data-restored')==0
    receipts.append({'name':'unlicensed-complete-range-message-bundled','applied_sha256':digest(raw),'strict_rejection':True,'exact_restored':True})
    # Probe the producer directly: --check alone could reject a changed timestamp
    # merely because it differs from a stored fixture, concealing the UTC defect.
    import importlib.util
    spec=importlib.util.spec_from_file_location('isbn_observer',package/'tests/Global/Isbn/build-observed-books.py')
    module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
    for label,stamp in [('malformed-unzoned-retrieval-context','2026-11-09T22:52:33'),('non-UTC-offset-retrieval-context','2026-11-10T01:52:33.493355+03:00')]:
        rejected=False
        try:module.build(cp,op,stamp)
        except ValueError as error:
            assert 'UTC' in str(error);rejected=True
        assert rejected,'Producer accepted a non-UTC retrieval context'
        receipts.append({'name':label,'strict_rejection':True,'exact_restored':True})
    assert run('observations','retrieval-context-green')==0
    (out/'results.json').write_text(json.dumps({'faults':receipts,'baseline_and_exact_restored':True,'range_data_in_final_package':False},indent=2)+'\n')
    print(json.dumps({'source_fixture_faults':len(receipts),'strict_rejection':True,'exact_restored':True}))

if __name__=='__main__':main()
