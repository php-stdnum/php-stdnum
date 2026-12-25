#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Install one exact FakerPHP release alongside a physical no-dev stdnum consumer."""

import argparse
import json
from pathlib import Path
import shutil
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from host_source_bridge import complete_application_host, verify_installed_runtime
from verification_storage import Workspace, checked_run, run_command_line, runtime_identity


RELEASES = {
    '1.24.0': 'a136842a532bac9ecd8a1c723852b09915d7db50',
    '1.24.1': 'e0ee18eb1e6dc3cda3ce9fd97e5a0689a88a64b5',
}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--php', required=True)
    parser.add_argument('--faker', choices=RELEASES, required=True)
    parser.add_argument('--work-dir', type=Path, required=True)
    args = parser.parse_args()
    source = Path(__file__).resolve().parents[3]
    php, composer = shutil.which(args.php), shutil.which('composer')
    if not php or not composer:
        parser.error('PHP and Composer must be installed.')
    workspace = Workspace(source, args.work_dir)
    work = workspace.work
    environment = workspace.environment()
    environment.update(COMPOSER_HOME=str(work / 'composer-home'), COMPOSER_AUTH='{}',
                       COMPOSER_ROOT_VERSION='1.0.0')
    try:
        receipt = workspace.snapshot()
        (work / 'source-sha256.json').write_text(json.dumps(receipt, sort_keys=True) + '\n')
        runtime = runtime_identity(php, environment)
        workspace.qualify({'fakerphp': args.faker, 'production': True}, runtime)
        manifest = {
            'name': 'php-stdnum/fakerphp-consumer',
            'description': 'Physical FakerPHP integration test host.',
            'license': 'MIT',
            'require': {'fakerphp/faker': args.faker, 'php-stdnum/php-stdnum': 'dev-local'},
            'repositories': [{'type': 'path', 'url': str(work / 'package'),
                              'options': {'symlink': False, 'versions': {'php-stdnum/php-stdnum': 'dev-local'}}}],
            'config': {'allow-plugins': False},
        }
        (work / 'composer.json').write_text(json.dumps(manifest, indent=4) + '\n')

        def run(name, command):
            return checked_run(command, work, environment, work / (name + '.log'))

        run('install', [php, composer, 'install', '--no-dev', '--prefer-dist', '--no-interaction', '--no-progress'])
        run('platform', [php, composer, 'check-platform-reqs', '--no-dev'])
        lock = json.loads((work / 'composer.lock').read_bytes())
        installed = json.loads((work / 'vendor/composer/installed.json').read_bytes())

        def versions(packages):
            return {p['name']: (p['version'].lstrip('v'), p.get('source', p['dist'])['reference']) for p in packages}

        expected = versions(lock['packages'])
        if (lock['packages-dev'] or installed['dev'] or versions(installed['packages']) != expected
                or set(expected) != {'fakerphp/faker', 'psr/container', 'symfony/deprecation-contracts', 'php-stdnum/php-stdnum'}
                or expected['fakerphp/faker'] != (args.faker, RELEASES[args.faker])):
            raise RuntimeError('The installed graph differs from the pinned production dependency contract.')
        package = work / 'vendor/php-stdnum/php-stdnum'
        if package.is_symlink() or package.resolve() != package:
            raise RuntimeError('The consumer must execute a physical package installation.')
        verify_installed_runtime(source, work / 'package', package, receipt)
        audit = json.loads(run('audit', [php, composer, '--no-cache', 'audit', '--locked', '--format=json']))
        if audit.get('advisories') != [] and audit.get('advisories') != {}:
            raise RuntimeError('Packagist audit did not confirm a clean graph.')
        if audit.get('abandoned') or audit.get('ignored-advisories') or audit.get('filter'):
            raise RuntimeError('The production graph includes abandoned packages or ignored findings.')
        result = json.loads(run('provider', [php, '-d', 'zend.exception_ignore_args=0',
                                             str(work / 'package/tests/Integration/fakerphp/probe.php'),
                                             str(work / 'vendor/autoload.php')]))
        summary = {'passed': True, 'php': runtime['runtime'][0], 'packages': expected,
                   'source_identity': workspace.state['source_identity'], 'audit': audit, 'provider': result}
        complete_application_host(workspace, summary, receipt)
        print(json.dumps(summary))
    finally:
        workspace.close()


if __name__ == '__main__':
    run_command_line(main)
