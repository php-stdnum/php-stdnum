#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Discriminate focused CNPJ faults on an independent physical source copy.

Uses the established bounded runner and parallel28. Dependencies are read-only
hardlinks; Composer metadata/lock and actual executed BR paths are qualified.
No main-tree file is mutated. Use a disposable workspace.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import xml.etree.ElementTree as ET

sys.dont_write_bytecode = True


def digest(data):
    return hashlib.sha256(data).hexdigest()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', required=True, type=Path)
    parser.add_argument('--php', default=shutil.which('php'))
    args = parser.parse_args()
    repo = Path(__file__).resolve().parents[3]
    sys.path.insert(0, str(repo / 'tests/Integration'))
    from verification_storage import storage_environment, checked_run, require_data_filesystem
    out = args.out.resolve()
    if out == repo or repo in out.parents:
        raise ValueError('Use a fresh ephemeral directory outside the repository')
    require_data_filesystem(out)
    out.mkdir(parents=True, exist_ok=False)
    env = storage_environment(out, max_work_bytes=2*1024**3, max_output_bytes=2*1024**2)
    tree = out / 'physical'
    shutil.copytree(repo, tree, ignore=shutil.ignore_patterns('.git', 'vendor', 'var', 'build', '.pest', '.phpunit.cache', '__pycache__'))
    shutil.copytree(repo / 'vendor', tree / 'vendor', symlinks=False, copy_function=os.link)
    for name in ['composer.lock', 'vendor/composer/installed.json', 'vendor/composer/installed.php']:
        assert (tree / name).read_bytes() == (repo / name).read_bytes(), name
    probe = r'''require 'vendor/autoload.php'; $paths=[]; foreach([Stdnum\BR\Cnpj::class, Stdnum\BR\Internal\CnpjChecksum::class, Stdnum\BR\Internal\CnpjFaker::class] as $class) $paths[$class]=(new ReflectionClass($class))->getFileName(); echo json_encode($paths,JSON_THROW_ON_ERROR);'''
    paths = json.loads(subprocess.check_output([args.php, '-r', probe], cwd=tree, env=env))
    assert all(Path(path).is_relative_to(tree / 'src/BR') for path in paths.values())

    def run(label, selection, red):
        xml, log = out / (label + '.xml'), out / (label + '.log')
        command = [args.php, 'vendor/bin/pest', 'tests/BR/Cnpj', '--parallel', '--processes=28', '--log-junit=' + str(xml)]
        if selection:
            command.append('--filter=' + selection)
        try:
            checked_run(command, tree, env, log)
        except RuntimeError:
            statusfile = log.with_suffix('.log.status.json')
            if not red or not statusfile.is_file():
                raise
            status = json.loads(statusfile.read_bytes())
            if status['exit'] == 0 or status['resource_failure'] or status['truncated']:
                raise
        status = json.loads(log.with_suffix('.log.status.json').read_bytes())
        code = status['exit']
        assert not status['resource_failure'] and not status['truncated']
        cases = ET.parse(xml).getroot().findall('.//testcase')
        row = dict(tests=len(cases), assertions=sum(int(case.get('assertions', 0)) for case in cases),
                   failures=sum(len(case.findall('failure')) for case in cases), errors=sum(len(case.findall('error')) for case in cases),
                   skipped=sum(len(case.findall('skipped')) for case in cases))
        assert row['tests'] == (1 if selection else 17) and row['assertions'] > 0 and row['errors'] == row['skipped'] == 0, (label, row)
        assert (code != 0 and row['failures'] > 0) if red else (code == 0 and row['failures'] == 0), (label, row, code)
        return dict(exit=code, **row, log_bytes=log.stat().st_size, truncated=False)

    faults = [
        ('first-control-weight', 'src/BR/Internal/CnpjChecksum.php', '[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]', '[4, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]', 'builds the two independent CNPJ controls directly'),
        ('second-control-weight', 'src/BR/Internal/CnpjChecksum.php', '[6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]', '[5, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]', 'builds the two independent CNPJ controls directly'),
        ('ascii-mapping', 'src/BR/Internal/CnpjChecksum.php', '(ord($body[$position]) - 48)', '(ord($body[$position]) - 55)', 'builds the two independent CNPJ controls directly'),
        ('alphabetic-controls', 'src/BR/Cnpj.php', "[0-9A-Z]{12}[0-9]{2}", "[0-9A-Z]{12}[0-9A-Z]{2}", 'rejects CNPJ non ASCII and decimal control violations'),
        ('case-fold', 'src/BR/Cnpj.php', r'$normalized = trim($value, " \t\n\r\v\f");', r'$normalized = strtoupper(trim($value, " \t\n\r\v\f"));', 'allows only compact and exact printed CNPJ punctuation'),
        ('raw-mask', 'src/BR/Cnpj.php', 'CnpjFormat::Masked => Mask::window($this->value)', 'CnpjFormat::Masked => $this->value', 'preserves the RFB manual construction'),
        ('numeric-compatibility', 'src/BR/Cnpj.php', "if ($normalized === '00000000000000')", "if (preg_match('/\\A[0-9]{14}\\z/D', $normalized) === 1)", 'preserves the RFB manual construction'),
        ('faker-domain', 'src/BR/Internal/CnpjFaker.php', '$alphanumeric && $position === 0 ? 10 : 0', '$alphanumeric && $position === 0 ? 0 : 0', 'returns the complete independently expected CNPJ construction'),
    ]
    rows = []
    for label, relative, old, new, selection in faults:
        path = tree / relative
        original = path.read_bytes()
        assert original.count(old.encode()) == 1, (label, 'Fault must match one actual source site')
        control = run(label + '-control', selection, False)
        changed = original.replace(old.encode(), new.encode(), 1)
        assert changed != original
        try:
            path.write_bytes(changed)
            assert path.read_bytes() == changed
            red = run(label + '-applied', selection, True)
        finally:
            path.write_bytes(original)
            assert path.read_bytes() == original
        restored = run(label + '-restored', selection, False)
        rows.append(dict(fault=label, file=relative, original_sha256=digest(original), applied_sha256=digest(changed),
                         applied_readback=True, exact_restoration=True, control=control, red=red, restored=restored))
        (out / 'progress.json').write_text(json.dumps(rows, indent=2) + '\n')
        print(label + ': applied assertion RED, exact-restored GREEN', flush=True)
    result = dict(php=subprocess.check_output([args.php, '-v'], text=True).splitlines()[0], source_paths=paths,
                  lock_sha256=digest((tree / 'composer.lock').read_bytes()),
                  installed_sha256=digest((tree / 'vendor/composer/installed.json').read_bytes()), faults=rows)
    (out / 'result.json').write_text(json.dumps(result, indent=2) + '\n')


if __name__ == '__main__':
    main()
