#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Check the native CI partition, launch one scheduled shard, or combine sealed counts."""
import argparse
from collections import Counter, defaultdict
import json
import os
from pathlib import Path
import re
import shlex
import shutil
import subprocess
import sys

from mutation_policy import CATEGORIES, POLICY, file_measurement, identity as review_identity, measurement, project_measurement, review_non_kills
from verification_storage import digest, runtime_identity, signature, source_identity

HERE = Path(__file__).resolve().parent
SHARDS = 'tests/Integration/mutation-shards.json'
# Portability and shared primitives permits this one Composer-preloaded procedural wrapper.
EXCLUDED = 'src/RO/Cnp/Functions.php'
SPLIT = 'src/Registry/UnsupportedIdentifiers.php'


def require(ok, message):
    if not ok:
        raise ValueError(message)


def read(path):
    return json.loads(path.read_bytes())


def definitions(source):
    rows = read(source / SHARDS)
    require([s['shard'] for s in rows] == list(range(1, 14)), 'Expected the thirteen ordered shard IDs')
    return rows


def populations(source, php, tooling):
    rows = definitions(source)
    aliases = read(source / 'composer.json')['scripts']
    prefix = ['@php', 'tests/Integration/mutation_resources.php', '--mutate', '--parallel', '--everything', '--covered-only']
    require(shlex.split(aliases['test:mutation']) == prefix + ['--ignore=' + EXCLUDED, '--min=0'],
            'Unexpected full mutation selection, exclusion or gate')
    require(shlex.split(aliases['test:mutation:core']) == prefix + ['--path=src/Algorithm,src/Support', '--min=0'],
            'Unexpected shared core selection or gate')
    requests = []
    for row in rows:
        require(set(row) <= {'shard', 'paths', 'mutators'}, 'Unexpected shard fields or exclusions')
        require(isinstance(row['paths'], list) and row['paths'], 'Empty shard paths')
        selectors = set(row['paths'])
        require(len(selectors) == len(row['paths']), f"Repeated selector in shard {row['shard']}")
        for item in row['paths']:
            path = Path(item)
            require(not any(str(ancestor) in selectors for ancestor in path.parents),
                    f"Nested selector in shard {row['shard']}: {item}")
            require(path.parts[0] == 'src' and str(path) == item and '..' not in path.parts
                    and (source / path).resolve().is_relative_to(source / 'src') and (source / path).exists(),
                    f'Stale or invalid shard path: {item}')
        requests.append({**row, 'ignore': [EXCLUDED]})
    core = shlex.split(aliases['test:mutation:core'])[-2].removeprefix('--path=').split(',')
    requests.append({'paths': core, 'ignore': []})
    native = json.loads(subprocess.check_output(
        [php, str(HERE / 'mutation_partition.php'), str(tooling)], cwd=source,
        input=json.dumps(requests).encode(), timeout=60))
    defaults = native['default']
    require(defaults and len(set(defaults)) == len(defaults), 'Invalid plugin default mutators')
    native_core = native['rows'].pop()['files']
    files = sorted(str(path.relative_to(source)) for path in (source / 'src').rglob('*.php'))
    require(EXCLUDED in files, 'Stale Portability and shared primitives exclusion')
    files.remove(EXCLUDED)
    eligible = set(files)
    memberships = defaultdict(list)
    for row, selection in zip(rows, native['rows'], strict=True):
        require(selection['files'] and selection['mutators'], f'Empty shard {row["shard"]}')
        for path in selection['files']:
            memberships[path].append(row['shard'])
    problems = []
    for path in sorted(eligible | memberships.keys()):
        ids = memberships[path]
        selected = [m for i in ids for m in native['rows'][i-1]['mutators']]
        if path not in eligible or sorted(selected) != defaults or (len(ids) != 1 and path != SPLIT):
            problems.append(f'{path}: shards {ids}, {len(selected)}/{len(defaults)} mutators')
    require(not problems, 'Incomplete or duplicate mutation partition:\n' + '\n'.join(problems))
    require(memberships[SPLIT] == [2, 3], 'Missing intentional split on UnsupportedIdentifiers')
    require(native['rows'][7]['files'] == native_core, 'Shard 8 must schedule the complete shared core')
    return {'default': defaults, 'exclusions': [EXCLUDED], 'eligible': files, 'core': native_core,
            'shards': [{**row, **selection} for row, selection in zip(rows, native['rows'], strict=True)]}


def flags(row):
    args = ['--mutate', '--parallel', '--everything', '--covered-only', '--min=0', '--compact',
            '--colors=never', '--path=' + ','.join(row['paths']), '--ignore=' + EXCLUDED]
    if 'mutators' in row:
        args.append(row['mutators'])
    return args


def observe(source, php, work, shard, plan):
    row = definitions(source)[shard-1]
    args = flags(row)
    bounded = ['--scheduled-shard', str(shard)] if shard in (1, 2) else []
    subprocess.run([sys.executable, str(HERE / 'mutation_observation.py'), *bounded, '--source', str(source),
                    '--php', php, '--work-dir', str(work), '--minimum', '0', '--', *args], cwd=source, check=True)
    marker = read(work / '.verification-host.json')
    summary = read(work / 'execution-summary.json')
    require(marker['state'] == 'passed' and marker['result_sha256'] == digest(work / 'execution-summary.json')
            and summary['command'] == [php, str(source / 'vendor/bin/pest'), *args],
            'Unsealed observation or unexpected native command')
    result = read(work / 'conservative-result.json')
    selection = plan['shards'][shard-1]
    allowed = set(selection['files'])
    allowed_mutators = set(selection['mutators'])
    counts = Counter()
    for mutant in result['mutants']:
        path = str(Path(mutant['file']).relative_to(source))
        require(path in allowed and mutant['mutator'] in allowed_mutators, 'Observed mutation outside scheduled selection')
        counts[mutant['category']] += 1
    require(counts == summary['counts'] and sum(counts.values()) == summary['total']
            and counts['killed'] == summary['killed'], 'Observer counts disagree with individual records')
    parent = read(work / 'mutation-resources/parent-runtime.json')
    return {'shard': shard, 'source': summary['source_identity'], 'lock': summary['lock_sha256'],
            'head': subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=source, text=True).strip(),
            'schedule': digest(source / SHARDS), 'partition': signature(plan),
            'runtime': signature([parent, len(os.sched_getaffinity(0))]),
            **({'occurrence_proof':result['occurrence_proof']} if 'occurrence_proof' in result else {}),
            'flags': args, 'counts': dict(counts), 'total': summary['total'], 'killed': counts['killed'],
            **project_measurement(source,result['mutants'],selection['files'])}


def aggregate(source, reports, expected_partition, expected_lock, expected_runtime, review=None, evidence_root=None):
    by_id = {}
    identity = None
    total = killed = 0
    per_file = defaultdict(Counter)
    per_shard = {}
    zero_rows = {}
    all_ids = set()
    partition_sha256 = signature(expected_partition)
    populations_by_shard = {}
    observed_by_shard = {}
    rows = definitions(source)
    head = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=source, text=True).strip()
    expected_source = signature(source_identity(source))
    for data in reports:
        shard = data['shard']
        require(type(shard) is int and 1 <= shard <= 13 and shard not in by_id, 'Invalid or duplicate shard ID')
        require(data['head'] == head and data['schedule'] == digest(source / SHARDS)
                and data['source'] == expected_source and data['flags'] == flags(rows[shard-1])
                and data['partition'] == partition_sha256 and data['lock'] == expected_lock
                and data['runtime'] == expected_runtime,
                'Foreign shard source or configuration')
        current = (data['source'], data['lock'], data['partition'], data['runtime'])
        require(all(isinstance(i, str) and len(i) == 64 and all(c in '0123456789abcdef' for c in i) for i in current)
                and (identity is None or current == identity), 'Different or invalid source, selection, lock or runtime')
        identity = current
        counts = data['counts']
        require(isinstance(counts, dict) and counts and set(counts) <= CATEGORIES
                and all(type(v) is int and v >= 0 for v in counts.values()), 'Invalid observation category/count')
        require(type(data['total']) is int and data['total'] > 0 and sum(counts.values()) == data['total']
                and type(data['killed']) is int and data['killed'] == counts.get('killed', 0), 'Invalid shard totals')
        total += data['total']
        killed += data['killed']
        require(measurement(counts)['measurement_complete'], 'Incomplete shard observations')
        files = data['per_file']
        selected = expected_partition['shards'][shard-1]
        require(selected['shard'] == shard and set(files) == set(selected['files']),
                'File report differs from complete native shard selection')
        groups = data['native_ids']
        require(isinstance(groups,dict) and groups.keys() <= files.keys(),'Native ID index outside selected files')
        allowed_mutators = set(selected['mutators'])
        observed = {}
        accounted = Counter()
        for path, values in files.items():
            issued = groups.get(path,{})
            require(isinstance(issued,dict) and issued.keys() <= allowed_mutators,
                    'Generated mutant outside native mutator selection')
            file_count = 0
            for mutator, ids in issued.items():
                require(isinstance(ids,list) and ids,'Missing native mutant IDs')
                for mid in ids:
                    require(isinstance(mid,str) and re.fullmatch('[0-9a-f]{16}',mid) and mid not in all_ids,
                            'Malformed or duplicate native mutant identity')
                    all_ids.add(mid)
                    observed[mid] = (path,mutator)
                file_count += len(ids)
            require(file_count == sum(values.values()),'File count differs from actual generated identities')
            measurement(values)
            per_file[path].update(values)
            accounted.update(values)
        require(accounted==Counter(counts),'Inconsistent per-file counts')
        if shard == 2:
            from mutation_occurrence_evidence import verify_scheduled_report
            verify_scheduled_report(data.get('occurrence_proof'),source,expected_source,observed)
        else:
            require('occurrence_proof' not in data, 'Foreign occurrence proof outside the enrolled shard')
        zeros = data['non_kills']
        ids = set(zeros)
        require(not ids.intersection(zero_rows),'Duplicate non-kill receipt ID across scheduled shards')
        zero_rows.update(zeros)
        pop = data['population_sha256']
        require(isinstance(pop,str) and len(pop)==64 and all(c in '0123456789abcdef' for c in pop),
                'Missing actual native per-shard population identity')
        populations_by_shard[shard] = pop
        by_path = defaultdict(Counter)
        for mid, row in zeros.items():
            require(isinstance(mid,str) and len(mid)==16 and all(c in '0123456789abcdef' for c in mid)
                    and observed.get(mid)==(row['file'],row['mutator']) and row['category'] in CATEGORIES-{'killed','incomplete','invalidated'}
                    and isinstance(row['mutator'],str) and row['mutator'] and isinstance(row['receipt_sha256'],str)
                    and len(row['receipt_sha256'])==64 and all(c in '0123456789abcdef' for c in row['receipt_sha256']),
                    'Invalid per-ID non-kill provenance')
            sample = row['observation']
            require(all(isinstance(sample.get(k),str) and len(sample[k])==64 and all(c in '0123456789abcdef' for c in sample[k])
                        for k in ('original_sha256','modified_sha256')) and sample['original_sha256'] != sample['modified_sha256']
                    and isinstance(sample['lines'],list) and len(sample['lines'])==2
                    and all(type(n) is int for n in sample['lines']) and 0<sample['lines'][0]<=sample['lines'][1]
                    and (('diff_sha256' in sample and 'process' in sample and 'streams' in sample)
                         or (sample.get('raw_retired') is True and 'archive_sha256' in sample and 'classification' in sample)),
                    'Missing non-kill render coordinate or process evidence')
            by_path[row['file']][row['category']] += 1
        require(all(Counter({c:n for c,n in values.items() if c!='killed'})==by_path[path] for path,values in files.items()),
                'Unaccounted per-file non-kill receipt')
        observed_by_shard[shard]=review_identity([groups,files,zeros])
        per_shard[shard]=measurement(counts)
        by_id[shard] = counts
    require(set(by_id) == set(range(1, 14)), 'Missing shard reports')
    material=[head,*identity,digest(source / SHARDS),sorted(observed_by_shard.items())]
    subject=review_identity(material)
    pool=review_identity(sorted(populations_by_shard.items()))
    result=review_non_kills(zero_rows,subject,pool,expected_source,review,evidence_root)
    return {'policy': POLICY, 'shards': dict(sorted(by_id.items())), 'killed': killed, 'total': total,
            'per_shard': per_shard, 'per_file': {p: file_measurement(v) for p,v in sorted(per_file.items())},
            'score_percent': 100*killed/total, 'measurement_complete': True,
            'qualification':result, 'passed':result['status']=='QUALIFIED', 'non_kills':len(zero_rows)}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, default=HERE.parents[1])
    parser.add_argument('--php', default='php')
    sub = parser.add_subparsers(dest='action', required=True)
    sub.add_parser('ids')
    check = sub.add_parser('check')
    check.add_argument('--manifest', action='store_true')
    run = sub.add_parser('run')
    run.add_argument('shard', type=int, choices=range(1, 14))
    run.add_argument('--work-dir', type=Path, required=True)
    run.add_argument('--report', type=Path, required=True)
    collect = sub.add_parser('collect')
    collect.add_argument('reports', type=Path)
    collect.add_argument('--dispositions',type=Path,help='Evidence-backed per-ID analysis for this measured aggregate')
    collect.add_argument('--require-reviewed',action='store_true',help='Require substantive closure for all thirteen shards')
    args = parser.parse_args()
    source = args.source.resolve()
    if args.action == 'ids':
        print(json.dumps([row['shard'] for row in definitions(source)]))
        return 0
    php = str(Path(shutil.which(args.php) or args.php).resolve(strict=True))
    measured_runtime = runtime_identity(php, os.environ)
    if args.action in {'run', 'collect'}:
        require(measured_runtime['runtime'][0].split('.')[:2] == ['8', '4'],
                'Scheduled mutation runs and collection use PHP 8.4')
    if args.action == 'run' or (args.action == 'check' and args.manifest):
        require('pdo_sqlite' in measured_runtime['runtime'][2],
                'The mutation suite requires PDO SQLite for the real connection factory test')
    plan = populations(source, php, source)
    if args.action == 'collect':
        review_path = args.dispositions.absolute() if args.dispositions else None
        from mutation_evidence import read as read_evidence
        result = aggregate(source, [read_evidence(p.absolute()) for p in args.reports.glob('*/shard.json')],
                           plan, digest(source / 'composer.lock'),
                           signature([measured_runtime, len(os.sched_getaffinity(0))]),
                           read_evidence(review_path) if review_path else None, review_path.parent if review_path else None)
        print(json.dumps(result))
        return 0 if result['measurement_complete'] and (not args.require_reviewed or result['passed']) else 1
    if args.action == 'run':
        result = observe(source, php, args.work_dir.resolve(), args.shard, plan)
        with args.report.open('x') as out:
            print(json.dumps(result), file=out)
    elif args.manifest:
        from mutation_resources import OUTPUT_CAP, validate_runtime
        validate_runtime(source)
        manifest = {
            'head': subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=source, text=True).strip(),
            'source_sha256': signature(source_identity(source)), 'lock_sha256': digest(source / 'composer.lock'),
            'partition_sha256': signature(plan), 'php': measured_runtime,
            'resources': {
                'cpu_affinity': sorted(os.sched_getaffinity(0)),
                'php_memory_limit_per_process': '2G', 'workspace_limit_bytes': 8 * 1024**3,
                'disk_reserve_bytes': 2 * 1024**3, 'free_inode_reserve': 65536,
                'outer_output_limit_bytes': 16 * 1024**2, 'inner_stream_limit_bytes': OUTPUT_CAP,
                'outer_wall_limit_seconds': None, 'progress_interval_seconds': 300,
                'worker_timeout': 'int(initial_suite_seconds + max(5, initial_suite_seconds * 0.2))',
            },
            'core_command': read(source / 'composer.json')['scripts']['test:mutation:core'],
            'evidence': ['.verification-host.json', 'execution-summary.json', 'mutation-resources/identity.json',
                         'mutation-resources/generation-selection.json', 'mutation-resources/observations/inventory.json',
                         'conservative-result.json', 'shard.json'],
            'phpunit_xml_sha256': digest(source / 'phpunit.xml'),
            'commands': {row['shard']: flags(row) for row in definitions(source)},
            'qualification_policy': POLICY,
            **plan,
        }
        print(json.dumps(manifest, indent=2))
    else:
        print(json.dumps({'eligible': len(plan['eligible']), 'core': len(plan['core']),
                          'default_mutators': len(plan['default']), 'sha256': signature(plan),
                          'shards': [len(s['files']) for s in plan['shards']]}))
    return 0


if __name__ == '__main__':
    sys.exit(main())
