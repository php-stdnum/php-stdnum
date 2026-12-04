#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Provision isolated, audited comparison installations and run the PHP performance probes."""
import argparse
import json
import os
from pathlib import Path
import platform
import subprocess
import sys
import tarfile

HERE = Path(__file__).resolve().parent
SOURCE = HERE.parents[1]
sys.dont_write_bytecode = True
sys.path.insert(0, str(SOURCE / 'tests/Integration'))
from verification_storage import Workspace, checked_run, digest, tree_identity, signature

GRAPH = {
    'core': {},
    'provider': {'fakerphp/faker': '1.24.1', 'illuminate/contracts': '12.74.0'},
    'comparison': {'globalcitizen/php-iban': '5.0.4', 'mlocati/vat-lib': '1.5.0',
                   'nicebooks/isbn': '0.8.43', 'respect/validation': '2.5.0', 'symfony/validator': '7.4.25'},
}


# Pin the indirect versions without changing either installed package's requirements.
TRANSITIVE = {
    'core': {},
    'provider': {'psr/container': '2.0.2', 'psr/simple-cache': '3.0.0', 'symfony/deprecation-contracts': '3.8.1'},
    'comparison': {'respect/stringifier': '1.0.0', 'symfony/deprecation-contracts': '3.8.1',
                   'symfony/polyfill-ctype': '1.37.0', 'symfony/polyfill-mbstring': '1.43.3',
                   'symfony/polyfill-php83': '1.43.0', 'symfony/translation-contracts': '3.8.1'},
}
GRAPH_SHA256 = {
    'core': '23c395ec1b436238b208f944746c44dc3db24c3cb67fedbf1a4c07f1e8f69d37',
    'provider': 'a744fff01083c32ffb989d4de6760a76a7f801050e895f3755a0943264496199',
    'comparison': '68ecf8fcc8dbd0dde9d28e5098cd9c51999fa1855c849346c3bd9fe0f9d56315',
}
COMPOSER_SHA256 = '04f8b003da4e3a2459056591fbfebd02b4dc3e5adeb158616b90cf55a65113ec'


def prepare(ws, php, composer, ref, names=GRAPH):
    work, env = ws.work, ws.environment()
    env['COMPOSER_MEMORY_LIMIT'] = '512M'
    if digest(composer) != COMPOSER_SHA256:
        raise ValueError('Expected the qualified Composer 2.11.3 PHAR')
    archive = work / 'package.tar'
    checked_run(['git', 'archive', '--format=tar', '--output', archive, ref, 'src', 'resources', 'composer.json'],
                SOURCE, env, work / 'export.log')
    package = work / 'package'
    package.mkdir()
    with tarfile.open(archive) as stream:
        stream.extractall(package, filter='data')
    identity = tree_identity(package)
    graphs = {}
    for name in names:
        requirement = GRAPH[name]
        host = work / name
        host.mkdir()
        manifest = {'name': 'bench/' + name, 'version': '1.0.0', 'require': requirement, 'config': {'allow-plugins': False}}
        if name != 'comparison':
            manifest['repositories'] = [{'type': 'path', 'url': '../package',
                                         'options': {'symlink': False, 'reference': 'config',
                                                     'versions': {'php-stdnum/php-stdnum': 'dev-benchmark'}}}]
            manifest['require'] = dict(requirement, **{'php-stdnum/php-stdnum': 'dev-benchmark'})
        (host / 'composer.json').write_text(json.dumps(manifest, indent=2) + '\n')
        command = [php, composer]
        pins = [f'--with={pkg}:{version}' for pkg, version in TRANSITIVE[name].items()]
        checked_run(command + ['update', *pins, '--no-dev', '--prefer-dist', '--no-interaction', '--no-plugins',
                               '--no-scripts', '--no-progress'],
                    host, env, host / 'install.log')
        checked_run(command + ['check-platform-reqs', '--no-dev'], host, env, host / 'platform.log')
        audit = json.loads(checked_run(command + ['audit', '--no-dev', '--format=json'],
                                       host, env, host / 'audit.json'))
        if any(audit.values()):
            raise RuntimeError('Unclean installed comparison graph: ' + name)
        if name != 'comparison' and tree_identity(host / 'vendor/php-stdnum/php-stdnum') != identity:
            raise RuntimeError('Installed package source or modes differ')
        lock = json.loads((host / 'composer.lock').read_text())['packages']
        installed = json.loads((host / 'vendor/composer/installed.json').read_text())['packages']
        def references(rows):
            return {p['name']: [p['version'], p.get('source', {}).get('reference'), p['dist']['reference']]
                    for p in rows}
        if references(installed) != references(lock):
            raise RuntimeError('Installed package metadata differs from lock')
        if signature(references(installed)) != GRAPH_SHA256[name]:
            raise RuntimeError(f'{name} graph differs from the pinned historical comparison. '
                               'For the published core package, use run.py release.')
        graphs[name] = {'lock': digest(host / 'composer.lock'), 'packages': references(installed)}
    return {'graphs': graphs, 'production': signature(identity), 'composer': digest(composer), 'ref': ref}


def probe(ws, php, variant, opcache, mode, specimen=None, host=None):
    name = '-'.join(str(p) for p in [Path(php).name, int(opcache), mode, specimen, variant])
    env = ws.environment()
    env.update(STDNUM_BENCH_HOST=str(host or ws.work), STDNUM_BENCH_COMPARISON=str(ws.work / 'comparison'),
               STDNUM_BENCH_MODE=mode,
               STDNUM_BENCH_CASE=specimen or '')
    command = [php, '-d', 'pcov.enabled=0', '-d', 'memory_limit=256M',
               '-d', 'opcache.enable_cli=' + str(int(opcache)), '-d', 'opcache.jit=disable',
               '-d', 'opcache.file_update_protection=0', HERE / 'workloads.php']
    report = json.loads(checked_run(command, ws.work, env, ws.work / (name + '.json'),
                                    stderr_log=ws.work / (name + '.err'), reject_stderr=True))
    if report['runtime']['opcache'] != opcache or report['runtime']['pcov'] != '0':
        raise RuntimeError('Actual runtime configuration differs from measurement policy')
    return report


def main():
    parser = argparse.ArgumentParser(description=__doc__, epilog='For the published core package, use run.py release --help.')
    parser.add_argument('workspace', type=Path)
    parser.add_argument('--composer', type=Path, required=True)
    parser.add_argument('--ref', default='HEAD')
    parser.add_argument('--php', default='php8.4')
    parser.add_argument('--confirm', nargs='*', default=['php8.3', 'php8.5'])
    parser.add_argument('--fpm', default=None, help='optional versioned local FPM executable')
    args = parser.parse_args()
    if len(os.sched_getaffinity(0)) != 1:
        parser.error('Pin this single-worker campaign to one available CPU with taskset')
    memory = next(int(row.split()[1]) for row in Path('/proc/meminfo').read_text().splitlines()
                  if row.startswith('MemAvailable:'))
    if memory < 1024 * 1024:
        parser.error('This single-worker Linux benchmark needs 1 GiB available memory')
    ws = Workspace(SOURCE, args.workspace, max_work_bytes=512 * 1024**2, max_output_bytes=2 * 1024**2)
    try:
        ref = subprocess.check_output(['git', 'rev-parse', args.ref + '^{commit}'], cwd=SOURCE, text=True).strip()
        result = prepare(ws, args.php, args.composer.resolve(), ref)
        result.update(system=platform.uname()._asdict(), cpu=sorted(os.sched_getaffinity(0)),
                      load_start=os.getloadavg(), measurements=[])
        for php in [args.php, *args.confirm]:
            cases = [('competitive', host) for host in ['core', 'comparison']]
            if php == args.php:
                cases += [('generation', None), ('adapter', None), ('lookup', None)]
                cases += [('detection', s) for s in ['iban', 'vat', 'ambiguous', 'invalid', 'none', 'limit', 'over', 'country', 'kind']]
            for run in range(3):
                for mode, specimen in cases if run % 2 == 0 else reversed(cases):
                    settings = [False, True] if mode in ['competitive', 'lookup', 'generation', 'detection'] and php == args.php else [False]
                    for enabled in settings:
                        result['measurements'].append(probe(ws, php, run, enabled, mode, specimen))
        for enabled in [False, True]:
            for mode in ['direct', 'registry', 'first-fake', 'first-provider']:
                for run in range(9):
                    result['measurements'].append(probe(ws, args.php, run, enabled, mode))
        from fpm import sample_cli, sample_fpm
        result['cli_requests'] = sample_cli(ws, args.php, HERE / 'request.php')
        result['pairs'] = [probe(ws, args.php, run, enabled, 'paired') for run in range(3) for enabled in [False, True]]
        result['retention'] = probe(ws, args.php, 0, True, 'retention')
        if args.fpm:
            result['fpm'] = sample_fpm(ws, args.fpm, HERE / 'request.php')
        result['load_end'] = os.getloadavg()
        (ws.work / 'measurements.json').write_text(json.dumps(result, indent=2) + '\n')
        ws.complete_external({'ref': ref, 'measurements_sha256': digest(ws.work / 'measurements.json')})
    finally:
        ws.close()


if __name__ == '__main__':
    if sys.argv[1:2] == ['release']:
        from release import run_release
        run_release(sys.argv[2:])
    else:
        main()
