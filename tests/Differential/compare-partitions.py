#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Compare disjoint stripes of one complete corpus against independent physical source trees."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import re
import shutil
import subprocess
import sys
import time
from collections import deque
from threading import Lock

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'Integration'))
from verification_storage import add_storage_arguments, checked_run, digest, runtime_identity, workspace_from_args


def verify_stripes(corpus, parts, rows, work):
    if [row['partition'] for row in rows] != list(range(1, parts + 1)) or sum(row['inputs'] for row in rows) != len(corpus):
        raise RuntimeError('The complete disjoint population did not execute')
    for row in rows:
        position = row['partition'] - 1
        path = work / f'inputs-{position}.json'
        recorded = json.loads(path.read_bytes())
        if (digest(path) != row['input_sha256'] or len(recorded) != row['inputs']
                or any(value != corpus[position + offset * parts] for offset, value in enumerate(recorded))):
            raise RuntimeError('A measured input stripe omitted, duplicated or replaced its source positions')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--base', required=True, type=Path, help='Independent baseline source tree')
    parser.add_argument('--head', required=True, type=Path, help='Candidate source tree')
    parser.add_argument('--php', required=True)
    parser.add_argument('--mode', choices=['verdict', 'format', 'detection'], required=True)
    parser.add_argument('--corpus', type=Path, required=True)
    parser.add_argument('--parts', type=int, required=True)
    parser.add_argument('--jobs', type=int, default=1, help='Maximum independent physical workers')
    parser.add_argument('--initial-jobs', type=int, help='Initial concurrent measurements. Adjust active-jobs in the work directory between stripes.')
    parser.add_argument('--work-dir', type=Path, required=True)
    add_storage_arguments(parser)
    args = parser.parse_args()
    root = Path(__file__).resolve().parents[2]
    corpus = json.loads(args.corpus.read_bytes())
    if (not isinstance(corpus, list) or not all(isinstance(row, str) for row in corpus)
            or len(set(corpus)) != len(corpus) or not 1 <= args.jobs <= args.parts <= len(corpus)):
        parser.error('Require distinct string inputs and positive, nonempty execution stripes')
    initial_jobs = args.initial_jobs if args.initial_jobs is not None else args.jobs
    if not 1 <= initial_jobs <= args.jobs:
        parser.error('Initial measurement limit must be within the worker budget')
    if args.reuse_lock_sha256:
        parser.error('A new comparison requires an independent workspace')
    php = shutil.which(args.php)
    if php is None:
        parser.error('Requested PHP binary is unavailable')
    host = workspace_from_args(args, root, args.work_dir)
    env = host.environment()
    work = host.work
    snapshot = root / 'tests/Differential/CommonSet/prepare.py'
    driver = root / 'bin/differential'
    identities = {str(p.relative_to(root)): digest(p) for p in [driver, snapshot, Path(__file__).resolve(),
        root / 'tests/Differential/Arm.php', root / 'tests/Differential/Runner.php', root / 'tests/Differential/Probe.php']}
    runtime = runtime_identity(php, env)
    sources = [args.base.resolve(strict=True), args.head.resolve(strict=True)]
    if sources[0] == sources[1]:
        parser.error('Use independent physical source trees')
    target = work / 'candidate'
    checked_run([sys.executable, str(snapshot), str(sources[1]), str(target)], root, env, work / 'candidate.log')
    verified_input = work / 'complete.json'
    shutil.copyfile(args.corpus, verified_input)
    corpus_digest = digest(verified_input)
    if json.loads(verified_input.read_bytes()) != corpus:
        raise RuntimeError('Input corpus changed during preparation')
    result = {'sources': [str(path) for path in sources], 'instrument': identities, 'runtime': runtime, 'mode': args.mode,
              'corpus_sha256': corpus_digest, 'inputs': len(corpus), 'parts': args.parts, 'jobs': args.jobs}
    (work / 'configuration.json').write_text(json.dumps(result, sort_keys=True) + '\n')
    config_digest = digest(work / 'configuration.json')
    def verify_source(tree, original):
        original = Path(original)
        receipt = json.loads(Path(str(tree) + '-source.json').read_text())
        paths = {str(path.relative_to(original)) for directory in ['src', 'resources', 'tests']
                 for path in (original / directory).rglob('*') if path.is_file() and '__pycache__' not in path.parts}
        if receipt['physical_root'] != str(tree) or set(receipt['files']) != paths:
            raise RuntimeError('Physical source membership changed')
        for name, sha in receipt['files'].items():
            file = tree / name
            origin = original / name
            if (file.is_symlink() or origin.is_symlink() or digest(file) != sha or digest(origin) != sha
                    or file.stat().st_mode & 0o777 != origin.stat().st_mode & 0o777):
                raise RuntimeError('Comparison input changed: ' + name)

    pending = deque(range(args.parts))
    gate = Lock()
    active = work / 'active-jobs'
    active.write_text(str(initial_jobs) + '\n')

    def execute(slot):
        baseline = work / f'base-{slot}'
        checked_run([sys.executable, str(snapshot), str(sources[0]), str(baseline)], root, env, work / f'base-{slot}.log')
        command = [php, str(driver), '--base-tree=' + str(baseline), '--head-tree=' + str(target), '--mode=' + args.mode]
        witness = work / f'guard-{slot}.json'
        query = r"""require $argv[1].'/vendor/autoload.php';$r=Stdnum\Registry\Registry::all();
$f=Stdnum\Tests\Integration\Fixtures\IdentifierSamples::all();
if(array_column($r,'class')!==array_keys($f))throw new RuntimeException('Incomplete fixture controls');
$v=[];foreach($f as $row)foreach(['valid','invalid','normalized'] as $field)$v[]=$row[$field];
echo json_encode([count($r),count(Stdnum\Kind::cases()),array_values(array_unique($v,SORT_STRING))],JSON_THROW_ON_ERROR);"""
        info = checked_run([php, '-r', query, str(baseline)], root, env, work / f'population-{slot}.json',
                           stderr_log=work / f'population-{slot}.err', reject_stderr=True)
        types, kinds, witnesses = json.loads(info)
        witness.write_text(json.dumps(witnesses, separators=(',', ':')))
        # Qualify the configured default guard on the full corpus before reporting any partition.
        # Each worker also applies and exactly restores the source fault for each measured slice.
        with gate:
            if not (work / 'guard-qualified.json').exists():
                control = checked_run([*command, '--corpus=' + str(verified_input), '--guard-only'], root, env,
                                      work / 'full-guard.log', stderr_log=work / 'full-guard.err', reject_stderr=True)
                if (f'guards complete; input SHA-256 {corpus_digest}; no measurement requested' not in control
                        or not re.search(r'produced [1-9]\d* changed observation\(s\)', control)):
                    raise RuntimeError('Full population guard did not demonstrate the source fault')
                (work / 'guard-qualified.json').write_text(json.dumps({'configuration': config_digest,
                    'source': str(baseline), 'receipt': digest(work / 'full-guard.log')}) + '\n')
        receipts = []
        while True:
            with gate:
                if not pending:
                    break
                limit = int(active.read_text().strip())
                if not 1 <= limit <= args.jobs:
                    raise RuntimeError('Invalid concurrency limit in the managed workspace')
                index = pending.popleft() if slot < limit else None
            if index is None:
                time.sleep(2)
                continue
            selected = corpus[index::args.parts]
            path = work / f'inputs-{index}.json'
            path.write_text(json.dumps(selected, separators=(',', ':')))
            if json.loads(path.read_bytes()) != selected:
                raise RuntimeError('Input stripe differs after writing')
            expected = (kinds + 2) * (len(selected) + 1) if args.mode == 'detection' else types * len(selected)
            log = work / f'part-{index}.log'
            output = checked_run(['timeout', '--kill-after=20s', '60m', *command, '--corpus=' + str(path),
                                  '--guard-corpus=' + str(witness)], root, env, log,
                                 stderr_log=work / f'part-{index}.err', reject_stderr=True)
            if (output.splitlines()[-1] != f'changed observations: 0 of {expected}'
                    or not re.search(r'produced [1-9]\d* changed observation\(s\)', output)):
                raise RuntimeError('Partition population or discrimination disagrees with its independent expectation')
            row = {'partition': index + 1, 'inputs': len(selected), 'input_sha256': digest(path),
                   'observations': expected, 'configuration': config_digest, 'log_sha256': digest(log)}
            (work / f'part-{index}.json').write_text(json.dumps(row) + '\n')
            print(args.php, args.mode, row['partition'], '/', args.parts, 'PASS', flush=True)
            receipts.append(row)
        verify_source(baseline, str(sources[0]))
        return receipts

    with ThreadPoolExecutor(args.jobs) as pool:
        groups = list(pool.map(execute, range(args.jobs)))
    rows = sorted((row for group in groups for row in group), key=lambda row: row['partition'])
    verify_stripes(corpus, args.parts, rows, work)
    if (digest(verified_input) != corpus_digest or any(digest(root / name) != sha for name, sha in identities.items())
            or runtime_identity(php, env) != runtime):
        raise RuntimeError('Source instrument, input or runtime identity changed during the comparison')
    verify_source(target, str(sources[1]))
    result.update(passed=True, receipts=rows, observations=sum(row['observations'] for row in rows))
    host.complete_external(result)
    host.close()


if __name__ == '__main__':
    main()
