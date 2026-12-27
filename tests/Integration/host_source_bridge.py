# SPDX-License-Identifier: MIT
"""Check physical package contents and executed dependencies for an integration host."""
from pathlib import Path
import json
import os
import stat
import subprocess
import xml.etree.ElementTree as ET

from verification_storage import CommandError, checked_run, digest, signature, source_identity

def qualify_tool_changes(original, current):
    if original != current:
        raise RuntimeError('Source changed during host verification')
    return []


def runtime_receipt(source, receipt):
    """Select shipped runtime files using the same Git export policy as the package."""
    runtime = {name: checksum for name, checksum in receipt.items()
               if name.startswith(('src/', 'resources/')) or name == 'composer.json'}
    # An ignored directory excludes its descendants in archives.
    paths = {part for name in runtime for part in (Path(name), *Path(name).parents) if part != Path('.')}
    query = b''.join(os.fsencode(path) + b'\0' for path in sorted(paths))
    fields = subprocess.check_output(['git', 'check-attr', '-z', '--stdin', 'export-ignore'],
                                     cwd=source, input=query).split(b'\0')
    excluded = {Path(os.fsdecode(path)) for path, value in zip(fields[::3], fields[2::3]) if value == b'set'}
    return {name: checksum for name, checksum in runtime.items()
            if all(part not in excluded for part in (Path(name), *Path(name).parents))}


def verify_installed_runtime(source, snapshot, installed, receipt):
    """Compare the library in vendor/ with the source. The autoloader would also find an extra file."""
    runtime = runtime_receipt(source, receipt)
    for name, checksum in runtime.items():
        path = installed / name
        # Mirroring can apply the installer's umask. Git records executable status.
        if (path.is_symlink() or not path.is_file() or digest(path) != checksum
                or (path.stat().st_mode ^ (snapshot / name).stat().st_mode) & stat.S_IXUSR):
            raise RuntimeError(f'Installed runtime source differs: {name}')
    present = {str(path.relative_to(installed)) for directory in ['src', 'resources']
               for path in (installed / directory).rglob('*') if path.is_symlink() or not path.is_dir()}
    if extra := sorted(present - runtime.keys()):
        raise RuntimeError(f'Installed runtime source has an additional file: {extra[0]}')
    return runtime


def physical_snapshot_identity(package, receipt):
    actual = {}
    for path in package.rglob('*'):
        if path.is_symlink(): raise RuntimeError('Physical host snapshot contains a symlink')
        if path.is_file():
            name = str(path.relative_to(package))
            actual[name] = {'sha256': digest(path), 'bytes': path.stat().st_size, 'mode': stat.S_IMODE(path.stat().st_mode)}
    observed = {name: row['sha256'] for name, row in actual.items()}
    if changed := sorted(name for name in observed.keys() | receipt.keys() if observed.get(name) != receipt.get(name)):
        raise RuntimeError(f'Physical host snapshot differs from the original complete source receipt: {changed[0]}')
    return actual


def require_clean_report(php, work, environment):
    """Refuse a suite that raised a deprecation or notice. Pest prints them and passes, whatever phpunit.xml asks for."""
    log = work/'application.log'
    try:
        checked_run([php, work/'package/bin/check-junit.php', work/'junit.xml', log, '--host'], work, environment, work/'report.log')
    except CommandError as error:
        raise CommandError(f'The application suite did not pass cleanly; see {log}', log) from error


def host_test_counts(report_path, configuration):
    """Require an assertion in every test and a test in every configured host suite. Pest passes a risky test."""
    report = ET.parse(report_path).getroot()
    counts = {key: sum(int(s.get(key, '0')) for s in report.findall('testsuite'))
              for key in ('tests', 'assertions', 'failures', 'errors', 'skipped')}
    suites = {case.get('class', '').split('\\')[-1] for case in report.iter('testcase')
              if int(case.get('assertions', '0')) > 0}
    idle = [case.get('name') for case in report.iter('testcase') if int(case.get('assertions', '0')) == 0]
    expected = {Path(file.text).stem for file in configuration.findall('testsuites/testsuite/file')}
    if not expected or idle or expected - suites or any(counts[key] for key in ('failures', 'errors', 'skipped')):
        raise RuntimeError(f'Host tests incomplete: missing {sorted(expected - suites)}, without assertions {idle}, counts {counts}')
    return counts


def complete_application_host(storage, result, receipt):
    """Record the result of a host whose source, snapshot and installed library are still the ones it tested."""
    if result.get('passed') is False:
        raise RuntimeError('Failed application checks cannot qualify a host')
    if storage.reuse and digest(storage.work/'composer.lock') != storage.previous['lock_sha256']:
        raise RuntimeError('The qualified reused dependency lock changed during execution')
    original = physical_snapshot_identity(storage.work/'package', receipt)
    if signature(original) != storage.state['source_identity']:
        raise RuntimeError('Original physical snapshot modes/bytes differ from the initial source identity')
    qualify_tool_changes(original, source_identity(storage.source))
    verify_installed_runtime(storage.source, storage.work/'package', storage.work/'vendor/php-stdnum/php-stdnum', receipt)
    (storage.work/'result.json').write_text(json.dumps(result, indent=2) + '\n')
    storage.complete(result)
