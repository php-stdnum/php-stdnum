#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Identify real equal-body Pest mutations by their individual parser byte offsets."""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import tempfile

from mutation_occurrence_evidence import occurrence_id, verify_descriptor
from mutation_generation import occurrence_generator, patch_native

HERE = Path(__file__).resolve().parent
FIXTURE = r'''<?php
use Pest\Mutate\Cache\NullStore;
use Pest\Mutate\MutationTest;
use Pest\Mutate\Mutators\Removal\RemoveArrayItem;
use Pest\Mutate\Repositories\TelemetryRepository;
use Pest\Mutate\Support\MutationGenerator;
use Pest\Support\Container;
use Psr\SimpleCache\CacheInterface;
use Stdnum\Tests\Integration\MutationGenerationSelector as Selector;
use Symfony\Component\Finder\SplFileInfo;

[$script,$autoload,$helper,$root,$work,$config,$file,$line,$fault] = $argv;
require $autoload;
require $helper;
require $root.'/stock/src/Mutation.php';  // keep Pest's original generated bodies in this fixture
if ($fault !== 'without-origin') require $root.'/Generator.php';
require $work.'/MutationTest.php';
Container::getInstance()->add(CacheInterface::class, new NullStore);
$t = new TelemetryRepository;
$t->initialTestSuiteDuration(10.0);
Container::getInstance()->add($t::class, $t);
$mutations = (new MutationGenerator)->generate(new SplFileInfo($file, '', basename($file)), [RemoveArrayItem::class], [(int)$line]);
$tests = array_map(static fn ($m) => new MutationTest($m), $mutations);
if ($fault === 'repeat-object') $tests[0] = $tests[1];
Selector::configure($config, hash_file('sha256', $config));
$pending = Selector::select($tests, [$file => [(int)$line => ['Fixture::observes.a.removal']]], 10.0);
echo json_encode(array_map(static fn ($t) => Selector::observationKey($t), $pending), JSON_THROW_ON_ERROR);
'''


def check(source, php, root, actual=None):
    vendor = source/'vendor'
    target = root/'src/Control.php'
    target.parent.mkdir()
    if actual is None:
        target.write_text('<?php\nreturn [1, 1, 1, 1, 1, 1, 1, 1, 1, 1];\n')
        line = 2
    else:
        target.write_bytes(actual.read_bytes())
        [line] = [i for i,s in enumerate(target.read_text().splitlines(),1) if '[1, 1, 1, 1, 1, 1, 1, 1, 1, 1]' in s]
    before = target.read_bytes()
    offsets = [before.index(b'[1, 1, 1, 1, 1, 1, 1, 1, 1, 1]')+1+3*i for i in range(10)]
    h = lambda b:hashlib.sha256(b).hexdigest()
    renders = root/'stock/.temp/mutations'
    renders.mkdir(parents=True)
    stock = root/'stock/src/Mutation.php'
    stock.parent.mkdir()
    stock.write_bytes((vendor/'pestphp/pest-plugin-mutate/src/Mutation.php').read_bytes())
    gen = root/'Generator.php'
    gen.write_text(occurrence_generator(source))
    script = root/'control.php'
    script.write_text(FIXTURE)
    binding = {'physical_source':str(root),'lane':'2','source_sha256':h(before)}
    def run(label, fault=''):
        work = root/label
        work.mkdir()
        patch_native(source,work,(vendor/'pestphp/pest-plugin-mutate/src/MutationTest.php').read_text())
        capture = {'path':str(work/'descriptor.json'),'private_generator_sha256':h(gen.read_bytes())}
        config = {'mode':'record','binding':binding,'render_root':str(renders),
                  'occurrence_capture':capture,'receipt':str(work/'generation.json')}
        cfg = work/'config.json'
        cfg.write_text(json.dumps(config))
        result = subprocess.run([php,str(script),str(vendor/'autoload.php'),str(HERE/'mutation_generation_selector.php'),
                                 str(root),str(work),str(cfg),str(target),str(line),fault], capture_output=True, text=True, timeout=45)
        if fault:
            assert result.returncode and not Path(config['receipt']).exists(), result
            assert ('no originating parser' if fault=='without-origin' else 'Missing or changed native source occurrence') in result.stderr, result
            return
        assert result.returncode==0, result.stderr
        generation = json.loads(Path(config['receipt']).read_bytes())
        desc = json.loads(Path(capture['path']).read_bytes())
        assert h(Path(capture['path']).read_bytes()) == generation['occurrence_authority_sha256']
        assert desc == generation['occurrence_authority']
        rows = generation['population']
        points = verify_descriptor(desc,rows,generation['occurrences'],binding,root)
        [native] = desc['aliases']
        keys = [occurrence_id(native,h(before),i) for i in offsets]
        assert len(set(keys)) == 10 and set(keys) == set(points)
        assert [points[mid][2] for mid in keys] == offsets
        assert len({tuple(row[1:]) for row in rows if row[0] in keys}) == 1
        assert before == target.read_bytes()
        return json.loads(result.stdout),generation,keys
    all_ids, capture, keys = run('first')
    repeated, _, repeated_keys = run('second')
    assert repeated == all_ids and repeated_keys == keys
    run('missing',fault='without-origin')
    run('repeated',fault='repeat-object')
    return {'generated':len(all_ids),'equal_body_occurrences':len(keys),'offsets':offsets,'repeated':len(repeated),
            'native_workers_dispatched':0}


if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source',type=Path,required=True)
    parser.add_argument('--php',required=True)
    parser.add_argument('--scratch',type=Path,required=True)
    parser.add_argument('--registry-line',action='store_true',help='Exercise the exact stored ten-weight registry line')
    args=parser.parse_args()
    src=args.source.resolve(strict=True)
    with tempfile.TemporaryDirectory(dir=args.scratch.resolve(strict=True)) as d:
        print(json.dumps(check(src,args.php,Path(d),src/'src/Registry/UnsupportedIdentifiers.php' if args.registry_line else None)))
