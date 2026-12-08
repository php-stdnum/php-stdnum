#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Stage a bounded failure diagnostic from one managed mutation attempt."""
import argparse
from itertools import islice
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import sys
import tempfile

from mutation_policy import CATEGORIES

WINDOW = 32 * 1024
REPORT_LIMIT = 96 * 1024
MAX_ISSUES = 32
SHA256 = re.compile(r'[0-9a-f]{64}')
MUTANT_ID = re.compile(r'[0-9a-f]{16}')
ISSUES = (
    'Independent zero outcome differs', 'Raw mutation differs from complete generation',
    'Missing applied mutation byte or diff readback', 'Changed original/rendered observer source',
    'Wrong actual native render', 'An uncovered ID was actually dispatched', 'Incomplete worker or changed timeout',
    'Wrong dispatched mutation environment', 'Substituted worker runtime or mutation source',
    'Missing actual native per-mutant timeout', 'Missing completed child source, filter or printer proof',
    'Missing physical file', 'Indirect or missing file', 'Evidence exceeds bounded readback',
    'Malformed native selected filters', 'Duplicate native selected filter',
)
# Match only fixed diagnostic vocabulary and bounded numbers. Exception messages,
# test names, source lines, paths, command arguments and surrounding text stay local.
LOG_SIGNATURE = re.compile(
    rb'PHP Fatal error:[ ]{0,8}Allowed memory size of [0-9]{1,16} bytes exhausted \(tried to allocate [0-9]{1,16} bytes\)'
    rb'|Maximum execution time of [0-9]{1,8} seconds exceeded'
    rb'|(?:Uncaught )?(?:TypeError|ValueError|RuntimeException|ParseError|ErrorException)\b'
    rb'|PHP (?:Fatal error|Parse error|Warning|Deprecated|Notice):'
    rb'|Segmentation fault|No tests (?:executed|found)|An error occurred inside PHPUnit'
    rb'|Tests:[ ]*(?:[0-9]{1,8} (?:passed|failed|skipped|pending|risky)(?:, )?){1,6} \([0-9]{1,12} assertions?\)'
)


def integer(value, *, minimum=0):
    return value if type(value) is int and minimum <= value <= 2**63 - 1 else None


def token(value, pattern):
    return value if isinstance(value, str) and pattern.fullmatch(value) else None


def safe_issue(message):
    if isinstance(message, str):
        for reason in ISSUES:
            if message == reason or message.startswith(reason + ' '):
                return reason
        if message.startswith('[Errno 2] No such file or directory:'):
            return 'Missing physical file'
    return 'Unrecognised verification failure'


def write_incomplete_summary(session, result):
    """Project the existing observer result before its full records leave memory."""
    ids = result['unverified_measurements']
    selected = dict.fromkeys(ids[:MAX_ISSUES])
    for row in result['mutants']:
        if row['id'] in selected:
            selected[row['id']] = safe_issue(row.get('measurement_issue'))
    summary = {'measurement_complete': False, 'total': result['total'], 'counts': result['counts'],
               'unverified_total': len(ids), 'unverified': [
                   {'id': mid, 'reason': reason} for mid, reason in selected.items()]}
    try:
        with (Path(session) / 'diagnostic-observation.json').open('x') as out:
            json.dump(summary, out)
    except OSError:
        print('Could not retain the incomplete observation summary.', file=sys.stderr)


def bind_attempt(workspace, source_sha, lock_sha):
    # Keep cancellation evidence in the existing marker before the native process starts.
    workspace.state.update(source_identity=source_sha, lock_sha256=lock_sha)
    try:
        revision = subprocess.run(['git', 'rev-parse', '--verify', 'HEAD'], cwd=workspace.source,
                                  capture_output=True, text=True, timeout=5)
        if revision.returncode == 0:
            workspace.state['head'] = revision.stdout.strip()
        with tempfile.TemporaryDirectory(dir=workspace.work) as temporary:
            marker = Path(temporary) / 'marker.json'
            marker.write_text(json.dumps(workspace.state) + '\n')
            marker.replace(workspace.marker)
    except (OSError, subprocess.SubprocessError):
        print('Could not bind all optional mutation diagnostic metadata.', file=sys.stderr)


def record_failure(workspace, error):
    reason = str(error)
    # Large ID lists already live in conservative-result.json and the process log.
    if reason.startswith(('Incomplete mutation measurement:', 'Incomplete native mutation measurement:')):
        reason = reason.split(':', 1)[0] + '; see conservative-result.json'
    workspace.state.update(state='failed', result_summary={'passed': False, 'reason': reason})
    try:
        workspace.marker.write_text(json.dumps(workspace.state, indent=2) + '\n')
    except OSError:
        print('Could not retain the failure marker.', file=sys.stderr)


def direct(path):
    if path != path.resolve():
        raise ValueError('Indirect diagnostic path')
    return path


def evidence_file(path):
    direct(path)
    try:
        fd = os.open(path, os.O_RDONLY | os.O_NONBLOCK | os.O_NOFOLLOW)
    except FileNotFoundError:
        return None
    stream = os.fdopen(fd, 'rb')
    info = os.fstat(fd)
    if not stat.S_ISREG(info.st_mode) or info.st_nlink != 1 or info.st_uid != os.getuid():
        stream.close()
        raise ValueError('Expected an owned, regular diagnostic input')
    return stream


def metadata(path):
    stream = evidence_file(path)
    if stream is None:
        return {}
    with stream:
        raw = stream.read(1024 * 1024 + 1)
    if len(raw) > 1024 * 1024:
        return {}
    try:
        data = json.loads(raw)
    except (ValueError, RecursionError):
        return {}
    return data if isinstance(data, dict) else {}


def excerpt(raw):
    raw = re.sub(rb'\x1b\[[0-9;]*m', b'', raw)
    return '\n'.join(match.group().decode('ascii') for match in LOG_SIGNATURE.finditer(raw))


def log_summary(path, status):
    stream = evidence_file(path)
    if stream is None:
        return None
    with stream:
        size = os.fstat(stream.fileno()).st_size
        first = stream.read(min(size, WINDOW))
        tail_start = max(len(first), size - WINDOW)
        stream.seek(tail_start)
        last = stream.read(min(WINDOW, size - tail_start))
    seen = integer(status.get('output_bytes_seen'))
    capture_truncated = status.get('truncated') if type(status.get('truncated')) is bool else None
    return {'original_bytes': seen, 'retained_bytes': size, 'capture_truncated': capture_truncated,
            'truncated': True if size > len(first) + len(last) else capture_truncated,
            'head': excerpt(first), 'tail': excerpt(last)}


def observation_fields(data, marker):
    if data.get('measurement_complete') is not False:
        data = {}
    observed = data
    if not observed and marker.get('state') == 'passed':
        # The shard wrapper checks the observer's sealed result before writing shard.json.
        result = marker.get('result_summary')
        if isinstance(result, dict):
            observed = result.get('observation', result)
            if not isinstance(observed, dict):
                observed = {}
    counts = observed.get('counts')
    if not isinstance(counts, dict) or set(counts) - CATEGORIES or any(integer(v) is None for v in counts.values()):
        counts = None
    total = integer(data.get('unverified_total'))
    issues = data.get('unverified')
    sample = None
    if isinstance(issues, list):
        sample = [{'id': row['id'], 'reason': safe_issue(row.get('reason'))} for row in issues[:MAX_ISSUES]
                  if isinstance(row, dict) and token(row.get('id'), MUTANT_ID)]
    return {'counts': counts, 'total': integer(observed.get('total')),
            'measurement_complete': data.get('measurement_complete'),
            'unverified_total': total, 'unverified': sample,
            'unverified_truncated': total > len(sample) if total is not None and sample is not None else None}


def build(source, root, scope, wrapper_exit):
    sessions = direct(root / 'sessions')
    if scope == 'core':
        matches = list(islice(sessions.glob('mutation-*'), 2))
        if len(matches) > 1:
            raise ValueError('Ambiguous shared-core sessions')
        work = direct(matches[0]) if matches else None
    else:
        work = direct(sessions / ('shard-' + scope))
    marker = metadata(work / '.verification-host.json') if work and work.exists() else {}
    if marker and (marker.get('source_root') != str(source) or marker.get('workspace') != str(work)
                   or not token(marker.get('run_id'), re.compile(r'[0-9a-f]{32}'))):
        raise ValueError('Diagnostic session identity mismatch')
    status = observation = child = {}
    log = None
    if marker:
        status = metadata(work / 'mutation.log.status.json')
        observation = metadata(work / 'diagnostic-observation.json')
        child = metadata(work / 'mutation-resources/failure.json')
        log = log_summary(work / 'mutation.log', status)

    resource = None
    reason = status.get('resource_failure')
    if isinstance(reason, str):
        resource = 'Unclassified execution failure'
        for name in ('Verification output budget exceeded', 'Verification free-space reserve exhausted',
                     'Verification free-inode reserve exhausted', 'Verification workspace budget exceeded',
                     'Mutation workspace budget exceeded'):
            if reason.startswith(name):
                resource = name
                break
    child_limit = None
    if child.get('reason') == 'mutation_child_output_limit' and child.get('channel') in ('stdout', 'stderr'):
        resource = 'Mutation child output budget exceeded'
        child_limit = {'channel': child['channel'], 'bytes': integer(child.get('bytes')), 'limit': integer(child.get('limit'))}

    native = integer(status.get('exit'), minimum=-255)
    summary = observation_fields(observation, marker)
    if resource:
        failure = 'execution_resource_failure' if resource != 'Unclassified execution failure' else 'execution_failure'
    elif summary['measurement_complete'] is False:
        failure = 'incomplete_measurement'
    elif native not in (0, None):
        failure = 'native_process_failure'
    elif wrapper_exit not in (0, None):
        failure = 'wrapper_failure'
    else:
        failure = 'unknown'
    outcome = os.environ.get('STDNUM_MUTATION_STEP_OUTCOME')
    return {'kind': 'mutation-failure-diagnostic', 'scope': 'core' if scope == 'core' else 'shard',
            'step_outcome': outcome if outcome in ('failure', 'cancelled') else None,
            'shard': None if scope == 'core' else int(scope), 'run_id': marker.get('run_id'),
            'head': token(marker.get('head'), re.compile(r'[0-9a-f]{40}')),
            'source_sha256': token(marker.get('source_identity'), SHA256),
            'lock_sha256': token(marker.get('lock_sha256'), SHA256),
            'native_exit': native, 'wrapper_exit': wrapper_exit, 'failure_classification': failure,
            **summary, 'resource_failure': resource, 'child_output_limit': child_limit,
            'peak_sampled_mutation_allocated_bytes': integer(status.get('peak_sampled_mutation_allocated_bytes')),
            'log': log}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument('--scope', choices=['core', *map(str, range(1, 14))], required=True)
    parser.add_argument('--wrapper-exit', type=int, default=os.environ.get('STDNUM_MUTATION_WRAPPER_EXIT') or None)
    parser.add_argument('--output', type=Path, required=True)
    args = parser.parse_args()
    if args.wrapper_exit is not None and not 0 <= args.wrapper_exit <= 255:
        parser.error('Invalid wrapper exit status')
    destination = direct(args.output.absolute())
    directory = direct(Path(os.environ['RUNNER_TEMP']).absolute())
    if destination != directory / 'mutation-diagnostic.json':
        parser.error('Use the dedicated diagnostic filename under RUNNER_TEMP')
    root = direct(Path(os.path.abspath(os.environ['STDNUM_VERIFY_ROOT'])))
    report = build(args.source.resolve(), root, args.scope, args.wrapper_exit)
    encoded = (json.dumps(report, indent=2) + '\n').encode('ascii')
    if len(encoded) > REPORT_LIMIT:
        parser.error('Diagnostic exceeds the 96 KiB output budget')
    with tempfile.NamedTemporaryFile(dir=directory) as out:
        out.write(encoded)
        out.flush()
        os.link(out.name, destination)


if __name__ == '__main__':
    main()
