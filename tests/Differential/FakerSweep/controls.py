# SPDX-License-Identifier: MIT
"""Shared physical source preparation and bounded capture for the Faker sweep controls."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parents[1] / 'Integration'))
from verification_storage import checked_run, storage_environment


def physical_copy(source, target):
    subprocess.run([sys.executable, str(HERE.parent / 'CommonSet/prepare.py'), '--runtime-only',
                    str(source), str(target)], check=True, stdout=subprocess.DEVNULL)
    hashes = json.loads(target.with_name(target.name + '-source.json').read_text())['files']
    return {name: (digest, (source / name).stat().st_mode & 0o777) for name, digest in hashes.items()}


def assert_restored(target, expected):
    for name, (digest, mode) in expected.items():
        path = target / name
        if hashlib.sha256(path.read_bytes()).hexdigest() != digest or path.stat().st_mode & 0o777 != mode:
            raise RuntimeError('A physical source byte or mode changed after restoration.')


def declared(tree):
    rows = json.loads((tree / 'resources/registry/faker-quality.generated.json').read_text())['rows']
    return {'classes': sorted(row['class'] for row in rows),
            'fakers': sorted(row['class'] for row in rows if row['fakeable'])}


def profile_count(php, classes):
    code = '$baselineFakers=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);echo count(require $argv[1]);'
    return int(subprocess.check_output([php, '-r', code, str(HERE / 'combos.php')], input=json.dumps(classes).encode()))


def capture(args, workspace, php, log):
    env = storage_environment(workspace, root=os.environ.get('STDNUM_VERIFY_ROOT', workspace.parent),
                              base=dict(os.environ, PHP=php, STDNUM_SWEEP_STORAGE_READY='1'))
    log = Path(log)
    errors = log.with_suffix('.stderr')
    try:
        checked_run(args, HERE, env, log, stderr_log=errors)
        code = 0
    except RuntimeError:
        status = log.with_suffix(log.suffix + '.status.json')
        if not status.exists():
            raise
        report = json.loads(status.read_text())
        if report['truncated'] or report['resource_failure'] or not report['exit']:
            raise
        code = report['exit']
    return subprocess.CompletedProcess(args, code, log.read_bytes(), errors.read_bytes())
