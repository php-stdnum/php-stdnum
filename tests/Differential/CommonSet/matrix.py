#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Run the shared 111-validator and 107-generator comparison on three physical PHP lanes.

python3 tests/Differential/CommonSet/matrix.py --base=/path/to/baseline \
    --head=/path/to/candidate --out=/data/verification/session/common-matrix
Each native mode and Faker lane has its own physical baseline source copy.
The head is a physical snapshot, never a vendor symlink. No network is used.
"""

import argparse
from concurrent.futures import ThreadPoolExecutor, as_completed
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'Integration'))
from verification_storage import Workspace, add_storage_arguments, checked_run, require_data_filesystem, workspace_from_args


def main():
    jobs = [(version, mode) for version in ['8.3', '8.4', '8.5']
            for mode in ['verdict', 'format', 'exception', 'detection', 'faker']]
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--base', required=True)
    parser.add_argument('--head', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--only', choices=['-'.join(row) for row in jobs], action='append',
                        help='Run a named lane in fresh storage; a subset cannot qualify the complete matrix.')
    parser.add_argument('--workers', type=int, default=3)
    parser.add_argument('--physical-root', type=Path, help='Fresh mode-capable source storage; observations remain under --out.')
    parser.add_argument('--additional-inputs', type=Path, help='Explicit qualified corpus artifact; the default 14705 input contract stays exact.')
    add_storage_arguments(parser)
    args = parser.parse_args()
    if args.only and len(set(args.only)) != len(args.only):
        parser.error('A comparison lane was selected more than once.')
    selected = [job for job in jobs if not args.only or '-'.join(job) in args.only]
    script = Path(__file__).resolve().parent
    head, output = args.head.resolve(), args.out.resolve()
    baseline = Path(args.base).resolve(strict=True)
    if head == baseline or output.exists() or any(tree == output or tree in output.parents for tree in (head, baseline)) or args.workers < 1:
        raise RuntimeError('Use a fresh external output and positive worker count.')
    if args.reuse_lock_sha256:
        parser.error('Preservation observations are never reused; only dependency hosts support pinned-lock reuse')
    storage = workspace_from_args(args, Path(__file__).resolve().parents[3], output)
    environment = storage.environment()
    os.environ.update(environment)
    physical = args.physical_root.resolve() if args.physical_root is not None else output / 'physical'
    physical_storage = None
    if physical != output:
        if physical.exists() or physical == head or head in physical.parents:
            raise RuntimeError('Use a fresh external physical-source directory.')
        require_data_filesystem(physical, args.storage_root)
        if physical.is_relative_to(output):
            physical.mkdir(parents=True)
        else:
            physical_storage = Workspace(Path(__file__).resolve().parents[3], physical, args.storage_root,
                                         reserve_bytes=args.reserve_mib*1024*1024,
                                         max_work_bytes=args.max_work_mib*1024*1024,
                                         max_output_bytes=args.max_output_mib*1024*1024)
    additional = None
    if args.additional_inputs is not None:
        additional = output / 'additional-inputs.json'
        original = args.additional_inputs.resolve()
        shutil.copy2(original, additional)
        if additional.read_bytes() != original.read_bytes():
            raise RuntimeError('The explicit additional corpus did not copy exactly.')
    runtimes = {name: shutil.which('php' + name) for name in ['8.3', '8.4', '8.5']}
    if any(binary is None for binary in (runtimes[v] for v, _ in selected)):
        raise RuntimeError('Every selected PHP binary must exist.')

    def run(command, label, cwd=None):
        return checked_run(command, cwd or head, environment, output / (label + '.stdout'),
                           stderr_log=output / (label + '.stderr'), reject_stderr=True).encode()

    # Prepare one history copy first, then use its local minimal autoloader.
    first = physical / 'base-8.3-verdict'
    run(['python3', str(script / 'prepare.py'), str(baseline), str(first)], 'prepare-first')
    snapshot = physical / 'head'
    snapshot.mkdir()
    hashes = {}
    for directory in ['src', 'resources', 'tests']:
        if any(path.is_symlink() for path in (head / directory).rglob('*')):
            raise RuntimeError('Head source must be physical.')
        shutil.copytree(head / directory, snapshot / directory,
                        ignore=shutil.ignore_patterns('__pycache__', '*.pyc', '.phpunit.result.cache'))
        for path in (snapshot / directory).rglob('*'):
            if path.is_file():
                relative = str(path.relative_to(snapshot))
                actual = (head / relative).read_bytes()
                if path.read_bytes() != actual or path.stat().st_mode & 0o777 != (head / relative).stat().st_mode & 0o777:
                    raise RuntimeError('The head source snapshot differs.')
                hashes[relative] = hashlib.sha256(actual).hexdigest()
    (snapshot / 'vendor').mkdir()
    shutil.copy2(first / 'vendor/autoload.php', snapshot / 'vendor/autoload.php')
    (output / 'head-source.json').write_text(json.dumps(hashes, indent=2) + '\n')

    def lane(pair):
        version, mode = pair
        php = runtimes[version]
        base = physical / ('base-' + version + '-' + mode)
        label = version + '-' + mode
        if base != first:
            run(['python3', str(script / 'prepare.py'), str(baseline), str(base)], 'prepare-' + label)
        source_receipt = base.parent / (base.name + '-source.json')
        retained_receipt = output / (base.name + '-source.json')
        if source_receipt != retained_receipt:
            shutil.copy2(source_receipt, retained_receipt)
        directory = output / label
        if mode == 'faker':
            run(['python3', str(script / 'faker.py'), str(base), str(snapshot), str(directory), '--php=' + php], label)
            result = json.loads((directory / 'faker-result.json').read_text())
            if len(result['classes']) != 107 or result['observations'] != 245637 or result['unintended_changed'] != 0:
                raise RuntimeError('The complete Faker population did not pass.')
        else:
            command = [php, str(script / 'run.php'), str(base), str(snapshot), str(directory), mode]
            if additional is not None:
                command.append('--additional-inputs=' + str(additional))
            run(command, label)
            result = json.loads((directory / 'result.json').read_text())
            if len(result['common_classes']) != 111 or result['changed'] != 0 or result['observations'] <= 0:
                raise RuntimeError('The complete native population did not pass.')
        result['php_binary'] = php
        result['php_version'] = subprocess.check_output([php, '-r', 'echo PHP_VERSION;'], text=True)
        print(label, result['observations'], 'observations GREEN', flush=True)
        return {'mode': mode, **result}

    completed, failed = {}, {}
    with ThreadPoolExecutor(args.workers) as pool:
        futures = {pool.submit(lane, pair): pair for pair in selected}
        for future in as_completed(futures):
            pair = futures[future]
            try:
                completed[pair] = future.result()
            except Exception as error:
                failed['-'.join(pair)] = str(error)
    if failed:
        raise RuntimeError('Incomplete comparison lanes: ' + json.dumps(failed, sort_keys=True))
    results = [completed[pair] for pair in selected]
    if len(results) != len(selected) or any(hashlib.sha256((snapshot / path).read_bytes()).hexdigest() != digest
                                 for path, digest in hashes.items()):
        raise RuntimeError('The measured head changed or a required runtime/mode is absent.')
    (output / 'result.json').write_text(json.dumps({'baseline': str(baseline),
        'head_input': str(head), 'physical_root': str(physical), 'head_snapshot': str(snapshot), 'head_sha256': hashes,
        'results': results, 'physical_snapshots': True, 'head_unchanged': True}, indent=2) + '\n')
    summary = {'passed': True, 'scope': 'preservation matrix', 'baseline': str(baseline),
               'complete_matrix': selected == jobs, 'selected_lanes': ['-'.join(pair) for pair in selected],
               'actual_runtime_lanes': len(results), 'paired_observations': sum(row['observations'] for row in results),
               'source_selector': ['src', 'resources', 'tests'], 'source_identity': hashes,
               'physical_root': str(physical), 'result_reuse': False}
    summary['source_identity'] = hashlib.sha256(json.dumps(hashes, sort_keys=True).encode()).hexdigest()
    storage.complete_external(summary)
    storage.close()
    if physical_storage is not None:
        physical_storage.complete_external(summary)
        physical_storage.close()


if __name__ == '__main__':
    main()
