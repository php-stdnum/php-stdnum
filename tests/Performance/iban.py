#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Pair physical IBAN implementations with the specialist workload on one CPU."""
import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

sys.dont_write_bytecode = True
from run import HERE, SOURCE, Workspace, digest, prepare, probe, signature, tree_identity
from fpm import bounded_response
from verification_storage import check_budget


def install_candidate(work, candidate):
    baseline = work / 'core'
    target = work / 'candidate/core'
    target.parent.mkdir()
    shutil.copytree(baseline, target)
    package = target / 'vendor/php-stdnum/php-stdnum'
    before = tree_identity(package)
    candidate_files = {f'{directory}/{name}': row for directory in ('src', 'resources')
                       for name, row in tree_identity(candidate / directory).items()}
    candidate_files['composer.json'] = {'sha256': digest(candidate / 'composer.json'),
                                        'mode': (candidate / 'composer.json').stat().st_mode}
    if before.keys() != candidate_files.keys():
        raise ValueError('Production population differs between benchmark arms')
    changed = []
    for name, baseline_file in before.items():
        current = candidate_files[name]
        if baseline_file['mode'] & 0o111 != current['mode'] & 0o111:
            raise ValueError(f'Executable mode differs: {name}')
        if baseline_file['sha256'] != current['sha256']:
            changed.append(name)
            shutil.copyfile(candidate / name, package / name)
    if changed != ['src/Global/Internal/IbanProfiles.php']:
        raise ValueError(f'Expected only the IBAN loader to change: {changed}')
    installed = tree_identity(package)
    if any(row['sha256'] != candidate_files[name]['sha256'] or row['mode'] != before[name]['mode']
           for name, row in installed.items()):
        raise ValueError('Candidate payload readback failed')
    if tree_identity(baseline / 'vendor/php-stdnum/php-stdnum') != before:
        raise ValueError('Preparing the physical candidate modified the baseline')
    return {'package': signature(installed), 'loader': installed[changed[0]]['sha256']}



def first_validations(ws):
    rows = []
    arms = [('baseline', 'iban', ws.work), ('candidate', 'iban', ws.work / 'candidate'),
            ('specialist', 'iban-alt', ws.work)]
    for php in ('php8.3', 'php8.4', 'php8.5'):
        for enabled in (False, True):
            for repeat in range(3):
                for arm, mode, host in arms[repeat:] + arms[:repeat]:
                    check_budget(ws.env, include_workspace=False)
                    env = dict(ws.environment(), STDNUM_BENCH_HOST=str(host), STDNUM_BENCH_MODE=mode)
                    args = [php, '-d', 'pcov.enabled=0', '-d', 'memory_limit=256M',
                            '-d', f'opcache.enable_cli={int(enabled)}', '-d', 'opcache.jit=disable',
                            '-d', 'opcache.file_update_protection=0', HERE / 'request.php']
                    response, elapsed = bounded_response(args, env)
                    row = json.loads(response)
                    if (row['ok'] is not True or row['opcache'] != enabled or row['sapi'] != 'cli'
                            or not row['version'].startswith(php[3:] + '.')):
                        raise ValueError('Unexpected direct validation result or PHP runtime')
                    rows.append(dict(row, arm=arm, repeat=repeat, process_ns=elapsed))
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('workspace', type=Path)
    parser.add_argument('--composer', type=Path, required=True)
    parser.add_argument('--baseline', required=True)
    parser.add_argument('--candidate-tree', type=Path, default=SOURCE)
    args = parser.parse_args()
    available = int(next(row for row in Path('/proc/meminfo').read_text().splitlines()
                         if row.startswith('MemAvailable:')).split()[1])
    if len(os.sched_getaffinity(0)) != 1 or available < 1024**2:
        parser.error('Pin to one CPU with at least 1 GiB of available memory')
    ws = Workspace(SOURCE, args.workspace, max_work_bytes=512 * 1024**2, max_output_bytes=2 * 1024**2)
    try:
        ref = subprocess.check_output(['git', 'rev-parse', args.baseline + '^{commit}'], cwd=SOURCE, text=True).strip()
        result = prepare(ws, 'php8.4', args.composer.resolve(), ref, ('core', 'comparison'))
        result.update(candidate=install_candidate(ws.work, args.candidate_tree.resolve()),
                      affinity=sorted(os.sched_getaffinity(0)), measurements=[])
        cases = ['iban', 'iban-invalid', 'vat', 'ambiguous', 'invalid', 'none', 'country', 'kind']
        for php in ('php8.4', 'php8.3', 'php8.5'):
            for repeat in range(3):
                for enabled in (False, True):
                    modes = [('iban-batches', None), ('iban-first', None), ('iban-first-fake', None)]
                    if php == 'php8.4':
                        modes.extend(('detection', case) for case in cases)
                    for mode, case in modes:
                        reports = {}
                        arms = ['baseline', 'candidate'] if repeat % 2 == 0 else ['candidate', 'baseline']
                        for arm in arms:
                            host = ws.work if arm == 'baseline' else ws.work / arm
                            record = probe(ws, php, f'{arm}-{repeat}', enabled, mode, case, host)
                            reports[arm] = record
                            result['measurements'].append(dict(record, arm=arm, repeat=repeat))
                        for key in ('php', 'binary', 'ini', 'extensions', 'opcache', 'pcov', 'jit', 'memory_limit'):
                            if reports['baseline']['runtime'][key] != reports['candidate']['runtime'][key]:
                                raise ValueError(f'Mismatched runtime setting: {key}')
                        if mode == 'detection' and reports['baseline']['result']['ordered_ids'] != reports['candidate']['result']['ordered_ids']:
                            raise ValueError(f'Detection candidates/order differ: {case}')
        result['first_validations'] = first_validations(ws)
        output = ws.work / 'iban-measurements.json'
        output.write_text(json.dumps(result, separators=(',', ':')) + '\n')
        ws.complete_external({'baseline': ref, 'candidate': result['candidate'], 'measurements_sha256': digest(output)})
    finally:
        ws.close()


if __name__ == '__main__':
    main()
