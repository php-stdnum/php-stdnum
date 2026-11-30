# SPDX-License-Identifier: MIT
"""Read and classify the native child process observations."""
import hashlib
import json
from pathlib import Path


def read(path):return json.loads(Path(path).read_bytes())


def digest(path):return hashlib.sha256(Path(path).read_bytes()).hexdigest()


def compact_digest(value):return hashlib.sha256(json.dumps(value,sort_keys=True,separators=(',',':')).encode()).hexdigest()


def proof_valid(proof,record,body,parent):
    return bool(proof.get('finished') and proof.get('target_included')
        and proof.get('id')==record['id'] and proof.get('target')==str(Path(record['file']).resolve())
        and proof.get('php_binary')==parent['binary'] and proof.get('php_binary_sha256')==parent['binary_sha256']
        and proof.get('php_version')==parent['runtime'][0] and proof.get('extensions')==parent['runtime'][2]
        and proof.get('ini_files_sha256')==parent['ini_files_sha256']
        and proof.get('target_sha256_at_entry')==record['original_sha256']
        and proof.get('override_sha256_at_entry')==body and proof.get('effective_source_sha256_at_exit')==body
        and proof.get('wrapper_target')==str(Path(record['file']).resolve())
        and proof.get('wrapper_override')==proof.get('override'))


def clean(proof):return not proof.get('diagnostics',{}).get('count') and (proof.get('last_error')or{}).get('type')not in[2,8,32,128,512,1024,2048,8192,16384]


def native(source,session,identifier):
    from mutation_observation import classify,verify_filter_transport,verify_child_printer,verify_child_result_cache,verify_child_order
    folder=Path(session)/'mutation-resources/observations'/identifier
    record=read(folder/'record.json');assert record['id']==identifier and record['state']=='finished'
    parent=read(Path(session)/'mutation-resources/parent-runtime.json')
    fingerprints={};streams={}
    for kind in['original','modified']:
        path=folder.parent/'sources'/(record[kind+'_sha256']+'.php');assert digest(path)==record[kind+'_sha256']
    assert digest(record['file'])==record['original_sha256']
    for stream in['stdout','stderr']:
        path=folder/(stream+'.log');raw=path.read_bytes()if path.exists()else b''
        assert len(raw)==record[stream+'_bytes']<=1048576
        assert record['capture'][stream]['bytes']==len(raw) and not record['capture']['failed']
        streams[stream]=raw.decode(errors='replace');fingerprints[stream]=hashlib.sha256(raw).hexdigest()
    path=Path(session)/'mutation-resources/child-proofs'/(identifier+'.json');proof=read(path)if path.exists()else{}
    identity_path = folder.parent.parent/'identity.json'
    identity = read(identity_path) if identity_path.is_file() else {}
    valid=(proof_valid(proof,record,record['modified_sha256'],parent) and verify_filter_transport(record,proof,session)
           and verify_child_printer(record,proof,identity) and verify_child_result_cache(record,proof,identity)
           and verify_child_order(record,proof,identity))
    record['applied_readback']=record['applied_readback']and valid
    record['child_diagnostics_seen']=not clean(proof)
    category=classify(record, streams['stdout'], streams['stderr'], proof.get('test_result'))
    receipt=compact_digest({'record':digest(folder/'record.json'),'streams':fingerprints,'proof':digest(path)if path.exists()else None,'runtime':digest(Path(session)/'mutation-resources/parent-runtime.json')})
    return {'id':identifier,'file':str(Path(record['file']).relative_to(source)),'mutator':record['mutator'],'category':category,'origin':str(session),'receipt_sha256':receipt,'modified_sha256':record['modified_sha256'],'proof_verified':valid,'record':record}
