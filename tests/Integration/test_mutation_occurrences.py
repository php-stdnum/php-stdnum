#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Exercise source-bound occurrence selection without executing or crediting any mutant."""
import json
import os
from pathlib import Path
import subprocess
import tempfile
import unittest

SELECTOR = Path(__file__).with_name('mutation_generation_selector.php')
CONTROL = r'''<?php
use Stdnum\Tests\Integration\MutationGenerationSelector as Selector;
require $argv[1];
[$script, $helper, $root, $case] = $argv;
mkdir($root.'/src'); mkdir($root.'/renders');
$path=$root.'/src/Case.php';
$original="<?php return [1, 1];\n";
$body="<?php return [1];\n";
$changed="<?php return [];\n";
file_put_contents($path,$original);
$operator='Pest\Mutate\Mutators\Removal\RemoveArrayItem';
function testObject($path,$operator,$body,$root) {
    $m=(object)['id'=>hash('xxh3',$path.$operator.$body), 'mutator'=>$operator,'startLine'=>1,'endLine'=>1,
                'file'=>new SplFileInfo($path),'diff'=>'native diff '.$body,'modifiedSourcePath'=>$root.'/renders/'.hash('xxh3',$body)];
    file_put_contents($m->modifiedSourcePath,$body);
    return new class($m) {
        public function __construct(public object $mutation) {}
        public function getId(): string { return $this->mutation->id; }
        public function observedNativeTimeout(): int { return 6; }
        public function observedNativeFilters(array $coverage): array { return $coverage; }
    };
}
$first=testObject($path,$operator,$body,$root);
$second=testObject($path,$operator,$body,$root);
$only=testObject($path,$operator,$changed,$root);
$tests=[$first,$second,$only];
$sourceHash=hash('sha256',$original);
$fixed=['lane'=>'2','source_sha256'=>str_repeat('a',64),'physical_source'=>$root];
$nativeRows=array_map(fn($test)=>[$test->getId(),$operator,1,1,hash_file('sha256',$test->mutation->modifiedSourcePath),
                                 hash('sha256',$test->mutation->diff)],$tests);
$tuple=['path'=>'src/Case.php','mutator'=>$operator,'original_sha256'=>$sourceHash,'render_sha256'=>hash('sha256',$body),
        'diff_sha256'=>hash('sha256',$first->mutation->diff),'start'=>1,'end'=>1,'token'=>'1',
        'positions'=>[[1,strpos($original,'1')],[2,strrpos($original,'1')]]];
if($case==='offset')$tuple['positions'][0][1]--;
if($case==='repeat')$tests[1]=$first;
if($case==='drop')array_pop($tests);
if($case==='digest')$tuple['render_sha256']=str_repeat('0',64);
if($case==='reorder')[$tests[0],$tests[2]]=[$tests[2],$tests[0]];
$authority=['schema'=>'stdnum-pest-occurrences-v1','lane'=>'2','source_sha256'=>$fixed['source_sha256'],'population'=>3,
    'basis_sha256'=>hash('sha256',$original),'order_sha256'=>hash('sha256',json_encode($nativeRows,JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
    'aliases'=>[$first->getId()=>$tuple]];
$config=['mode'=>'record','binding'=>$fixed,'receipt'=>$root.'/selected.json','render_root'=>$root.'/renders','plan'=>null,'plan_sha256'=>null];
if($case!=='unenrolled'){
    $config['occurrence_authority']=$authority;
    $config['occurrence_authority_sha256']=hash('sha256',json_encode($authority,JSON_THROW_ON_ERROR));
}
file_put_contents($root.'/config',json_encode($config,JSON_THROW_ON_ERROR));
Selector::configure($root.'/config',hash_file('sha256',$root.'/config'));
try {
    $out=Selector::select($tests,['exact first','exact second'],1.0);
} catch (RuntimeException $e) {
    if(is_file($config['receipt']))throw new LogicException('Published a partial census');
    echo json_encode(['error'=>$e->getMessage()]);
    exit;
}
echo json_encode(['selected'=>array_map(fn($t)=>Selector::observationKey($t),$out),'native'=>array_map(fn($t)=>$t->getId(),$out),
                  'authority_text'=>json_encode($authority,JSON_THROW_ON_ERROR),
                  'receipt'=>json_decode(file_get_contents($config['receipt']),true,flags:JSON_THROW_ON_ERROR)]);
'''

class OccurrenceSelectorTest(unittest.TestCase):
    def exercise(self, case):
        with tempfile.TemporaryDirectory() as d:
            script = Path(d)/'control.php'
            script.write_text(CONTROL)
            return json.loads(subprocess.check_output(
                [os.environ.get('PHP_BINARY','php'),str(script),str(SELECTOR),d,case], text=True))

    def test_each_equal_body_has_its_own_native_test_and_observer_key(self):
        result=self.exercise('complete')
        keys=result['selected']; native=result['native']; receipt=result['receipt']
        self.assertEqual(len(set(keys)),3)
        self.assertEqual(native[0],native[1])
        self.assertEqual(native[2],keys[2])
        self.assertEqual(set(receipt['occurrences']),set(keys[:2]))
        self.assertEqual([receipt['occurrences'][k][:2] for k in keys[:2]],[[native[0],1],[native[1],2]])
        self.assertEqual([len(receipt['population']),len(receipt['filters']),receipt['worker_timeout_seconds']],[3,3,6])
        self.assertEqual(receipt['filters'][keys[0]],receipt['filters'][keys[1]])
        self.assertEqual(receipt['filters'][keys[0]][0],2)

    def test_unbound_duplicates_and_changed_evidence_fail_before_any_dispatch(self):
        errors={'unenrolled':'Invalid or duplicate native generation coordinate.',
                'repeat':'Missing or changed native source occurrence.',
                'offset':'Missing or changed native source occurrence.',
                'drop':'Unbound native occurrence authority.',
                'reorder':'Missing or changed native source occurrence.',
                'digest':'Missing or changed native source occurrence.'}
        for case,message in errors.items():
            with self.subTest(case=case):
                self.assertEqual(self.exercise(case),{'error':message})

if __name__=='__main__':
    unittest.main()
