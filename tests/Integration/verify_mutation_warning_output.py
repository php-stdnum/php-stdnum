#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Replay an actual warning-loop mutant with bounded diagnostic presentation.

Original, finite warning, actual looping mutation and restored use the captured
subject-unit selectors and native timeout. These focused instrument controls
earn no native score credit. No repository source, vendor or coverage is changed.
Warnings and timeouts receive zero credit, even if a selected test completes.
"""
import argparse
import hashlib
import json
from pathlib import Path
import sys


def main():
    from verification_storage import Workspace, checked_run, digest
    from mutation_observation import prepare_observed_command, classify, ANSI
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source',type=Path,required=True)
    parser.add_argument('--observed-session',type=Path,required=True)
    parser.add_argument('--id',required=True)
    parser.add_argument('--out',type=Path,required=True)
    args=parser.parse_args()
    source=args.source.resolve()
    observed=args.observed_session.resolve()/'mutation-resources/observations'
    row=json.loads((observed/args.id/'record.json').read_text())
    original=(observed/'sources'/(row['original_sha256']+'.php')).read_bytes()
    modified=(observed/'sources'/(row['modified_sha256']+'.php')).read_bytes()
    assert original!=modified and digest(row['file'])==hashlib.sha256(original).hexdigest()==row['original_sha256']
    assert hashlib.sha256(modified).hexdigest()==row['modified_sha256'] and row['applied_readback']
    needle=b'namespace Stdnum\\Algorithm;'
    assert original.count(needle)==1
    warning=original.replace(needle,needle+b"\ntrigger_error('Mutation diagnostic control', E_USER_WARNING);",1)
    workspace=Workspace(source,args.out,max_output_bytes=1048576)
    try:
        _,env=prepare_observed_command([row['argv'][0],str(source/'vendor/bin/pest'),'--mutate','--parallel','--processes=8','--everything','--covered-only','--path='+row['file'],'--min=78'],workspace.env,source,workspace.work)
        index=row['argv'].index(str(source/'vendor/bin/pest'))
        retained=row['argv'][index:]
        prefix=Path(row['file']).stem+'Test::'
        selected=[f for f in row['selected_filters'] if f.startswith(prefix)]
        assert selected and len([a for a in retained if a.startswith('--filter=')])==1
        retained=[a if not a.startswith('--filter=') else '--filter="'+'|'.join(selected)+'"' for a in retained]
        code='require $argv[1]; echo json_encode(Stdnum\\Tests\\Integration\\MutationChildInvocation::arguments(PHP_BINARY,json_decode($argv[2],true,512,JSON_THROW_ON_ERROR)),JSON_THROW_ON_ERROR);'
        argv=json.loads(checked_run([row['argv'][0],'-r',code,str(source/'tests/Integration/mutation_child_invocation.php'),json.dumps(retained)],source,env,workspace.work/'argv.log'))
        argv.insert(argv.index(str(source/'vendor/bin/pest'))+1,'--compact')
        records=[]
        for phase,body in [('original',original),('finite-warning',warning),('actual-loop-mutant',modified),('restored',original)]:
            override=workspace.work/(phase+'.php');override.write_bytes(body)
            assert override.read_bytes()==body
            proofs=workspace.work/(phase+'-proofs');proofs.mkdir(mode=0o700)
            child={**env,**{k:str(v) for k,v in row['mutation_environment'].items()},
                   'STDNUM_MUTATION_CHILD_PROOFS':str(proofs),'PEST_MUTATION_FILE':str(override)}
            log=workspace.work/(phase+'.log');error=workspace.work/(phase+'.stderr.log')
            try:checked_run(['timeout','--signal=TERM','--kill-after=1s',str(row['timeout']),*argv],source,child,log,stderr_log=error)
            except RuntimeError:pass
            status=json.loads(log.with_suffix('.log.status.json').read_text())
            proof=json.loads((proofs/(args.id+'.json')).read_text())
            assert status['resource_failure'] is None and not status['truncated']
            assert proof['override_sha256_at_entry']==digest(override)
            assert proof['diagnostic_presentation']=={'display_errors':'0','log_errors':'0'}
            probe={**row,'argv':argv,'state':'finished','exit_code':status['exit'],'signaled':False,
                   'result':'timeout' if status['exit']==124 else ('untested' if status['exit']==0 else 'tested'),
                   'child_diagnostics_seen':bool(proof['diagnostics']['count'])}
            category=classify(probe, log.read_text(), error.read_text(), proof.get('test_result'))
            expected={'original':'survived','finite-warning':'uncertain','actual-loop-mutant':'timeout','restored':'survived'}[phase]
            assert category==expected,(phase,category,status,ANSI.sub('',log.read_text())[-1500:])
            if phase in ['original','restored']:
                assert proof['finished'] and proof['effective_source_sha256_at_exit']==digest(override)
            else:
                assert proof['diagnostics']['count']>0 and len(proof['diagnostics']['first'])<=16
            assert error.stat().st_size==0
            records.append({'phase':phase,'expected':expected,'category':category,'status':status,'proof':proof,'native_timeout':row['timeout'],'native_credit':0})
        assert digest(row['file'])==row['original_sha256']
        result={'status':'PASS','actual_mutant_readback':True,'captured_native_filters':row['selected_filters'],
                'focused_instrument_filters':selected,'native_score_credit':0,
                'warning_timeout_credit':0,'hard_output_limit':1048576,'records':records}
        (workspace.work/'qualification.json').write_text(json.dumps(result,indent=2)+'\n')
        workspace.complete_external({k:v for k,v in result.items() if k!='records'},source/'composer.lock')
        print(json.dumps({'status':'PASS','controls':4,'warning_timeout_credit':0}))
    finally:workspace.close()


if __name__=='__main__':
    sys.dont_write_bytecode=True
    main()
