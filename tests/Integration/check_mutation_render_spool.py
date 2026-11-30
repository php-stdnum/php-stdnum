#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Compare Pest's native storage with the bounded generation and reopen the full protected fixture population."""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import tempfile

from mutation_render_spool import NATIVE, REL, derived_sources, population, terminal


PHP = r'''<?php
use Pest\Mutate\Cache\NullStore;
use Pest\Mutate\Mutators\Removal\RemoveArrayItem;
use Pest\Mutate\Support\MutationGenerator;
use Pest\Support\Container;
use Psr\SimpleCache\CacheInterface;
use Stdnum\Tests\Integration\MutationRenderSpool as Spool;
use Symfony\Component\Finder\SplFileInfo;

[$script, $mode, $autoload, $class, $helper, $file, $store] = $argv;
require $autoload;
require $class;
if ($mode === 'bounded') {
    require $helper;
    Spool::configure($store, $file, hash_file('sha256', $file));
}
Container::getInstance()->add(CacheInterface::class, new NullStore);
$mutations = (new MutationGenerator)->generate(new SplFileInfo($file, '', basename($file)), [RemoveArrayItem::class], [2]);
$rows = [];
foreach ($mutations as $m) {
    if ($mode === 'bounded') Spool::acquire($m, false);
    $rows[] = [$m->id, $m->mutator, $m->startLine, $m->endLine, hash_file('sha256', $m->modifiedSourcePath), hash('sha256', $m->diff)];
    if ($mode === 'bounded') Spool::release($m, false);
}
echo json_encode($rows, JSON_THROW_ON_ERROR);
'''


def check(source, php, tmp):
    helper = Path(__file__).with_name('mutation_render_spool.php').resolve()
    subject = tmp / 'subject'
    target = subject / REL
    target.parent.mkdir(parents=True)
    target.write_text('<?php\nreturn [1, 2, 3];\n')
    original = hashlib.sha256(target.read_bytes()).hexdigest()
    (subject/'vendor').symlink_to(source/'vendor', target_is_directory=True)
    stock = tmp/'stock/src/Mutation.php'
    stock.parent.mkdir(parents=True)
    (tmp/'stock/.temp/mutations').mkdir(parents=True)
    stock.write_bytes((source/NATIVE).read_bytes())
    bounded = tmp/'private-mutation.php'
    bounded.write_text(derived_sources(subject)[0])
    store = tmp/'render-spool'
    for directory in ('rows', 'released', 'active'):
        (store/directory).mkdir(parents=True)
    (tmp/'observations/sources').mkdir(parents=True)
    driver = tmp/'control.php'
    driver.write_text(PHP)
    def invoke(mode, cls):
        args = [php,str(driver),mode,str(source/'vendor/autoload.php'),str(cls),str(helper),str(target),str(store)]
        return json.loads(subprocess.check_output(args, timeout=30))
    expected = invoke('stock',stock)
    actual = invoke('bounded',bounded)
    assert actual == expected and len(actual) == len({item[0] for item in actual}) == 3
    assert hashlib.sha256(target.read_bytes()).hexdigest() == original
    geometry = [[mid,REL,mut,original,render,start,end] for mid,mut,start,end,render,_ in actual]
    hashes = {p.name:hashlib.sha256(p.read_bytes()).hexdigest() for p in (store/'rows').iterdir()}
    receipt = {'spool_rows_sha256':hashes}
    assert population(subject,tmp,geometry,receipt) == hashes
    assert not terminal(subject,tmp,{},True)['expanded_at_close']
    def reject(action):
        try:
            action()
        except (OSError, ValueError):
            return
        raise AssertionError('Changed or incomplete render store was admitted')
    reject(lambda: population(subject,tmp,geometry[:-1],receipt))
    row = store/'rows'/geometry[0][0]
    before = row.read_bytes()
    header, edit = before.split(b'\n',1)
    parsed = json.loads(header)
    parsed[11] = 1 << 28
    row.write_bytes(json.dumps(parsed).encode()+b'\n'+edit)
    reject(lambda: population(subject,tmp,geometry,receipt))
    row.write_bytes(before)
    assert population(subject,tmp,geometry,receipt) == hashes


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--php', required=True)
    parser.add_argument('--scratch', type=Path, required=True)
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(dir=args.scratch.resolve(strict=True)) as folder:
        check(args.source.resolve(strict=True),args.php,Path(folder))
    print('Native storage preserved all three independently generated coordinates, bodies and diffs; omitted and corrupt rows rejected.')
