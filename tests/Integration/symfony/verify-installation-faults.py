#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove five installation assertions discriminate in disposable real apps.

Example: --full-app=/tmp/symfony81 --full-php=php8.4
         --minimal-app=/tmp/symfony74-minimal --minimal-php=php8.3 --out=/tmp/installation-faults
Framework dependencies are copied read-only; only private package/fixture copies
are mutated. Every applied change must fail an assertion, restore exactly, and pass.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import xml.etree.ElementTree as ET


def execute(tree, php, selection, out, label, red):
    report = out / (label + '.xml')
    env = dict(os.environ, STDNUM_SYMFONY_ENV=str(tree), STDNUM_SYMFONY_VALIDATOR='1')
    env['STDNUM_SYMFONY_FORMS'] = '1' if (tree / 'vendor/symfony/form').exists() else '0'
    env['STDNUM_SYMFONY_SERIALIZER'] = '1' if (tree / 'vendor/symfony/serializer').exists() else '0'
    args = [php, str(tree / 'vendor/bin/pest'), '--configuration=' + str(tree / 'phpunit.generated.xml'),
            '--filter=' + selection, '--parallel', '--processes=28', '--compact', '--log-junit=' + str(report)]
    with (out / (label + '.log')).open('wb') as stream:
        process = subprocess.run(args, cwd=tree / 'package/tests/Integration/symfony', env=env, stdout=stream, stderr=subprocess.STDOUT)
    if not report.is_file():
        raise RuntimeError('No test execution evidence: ' + label)
    suites = ET.parse(report).getroot().findall('testsuite')
    counts = {key: sum(int(suite.get(key, '0')) for suite in suites)
              for key in ['tests', 'assertions', 'failures', 'errors', 'skipped']}
    if counts['tests'] != 1 or counts['assertions'] <= 0 or counts['errors'] or counts['skipped']:
        raise RuntimeError('Incomplete/errored assertion population ' + label + ': ' + json.dumps(counts))
    if red:
        if process.returncode == 0 or counts['failures'] <= 0:
            raise RuntimeError('Applied defect did not cause an assertion failure: ' + label)
    elif process.returncode or counts['failures']:
        raise RuntimeError('Passing control failed: ' + label)
    return dict(counts, exit=process.returncode, junit=str(report))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--full-app', type=Path, required=True)
    parser.add_argument('--full-php', default='php8.4')
    parser.add_argument('--minimal-app', type=Path, required=True)
    parser.add_argument('--minimal-php', default='php8.3')
    parser.add_argument('--out', type=Path, required=True)
    args = parser.parse_args()
    out = args.out.resolve()
    out.mkdir(parents=True, exist_ok=False)
    work = Path(tempfile.mkdtemp(prefix='installation-', dir=out))
    trees, binaries = {}, {}
    for lane, donor, binary in [('full', args.full_app, args.full_php), ('minimal', args.minimal_app, args.minimal_php)]:
        source = donor.resolve()
        tree = work / lane
        shutil.copytree(source, tree, ignore=shutil.ignore_patterns('vendor', 'var', 'composer-cache', 'composer-home', '__pycache__'))
        shutil.copytree(source / 'vendor', tree / 'vendor', copy_function=os.link)
        package = tree / 'vendor/php-stdnum/php-stdnum'
        shutil.rmtree(package)
        shutil.copytree(source / 'vendor/php-stdnum/php-stdnum', package)
        config = tree / 'phpunit.generated.xml'
        config.write_text(config.read_text().replace(str(source), str(tree)))
        trees[lane] = tree
        binaries[lane] = shutil.which(binary)
        if not binaries[lane]:
            raise RuntimeError('Requested PHP binary unavailable')
        resolved = subprocess.check_output([binaries[lane], '-r', 'require "vendor/autoload.php"; echo (new ReflectionClass(Stdnum\\Symfony\\DependencyInjection\\StdnumExtension::class))->getFileName();'], cwd=tree, text=True)
        if Path(resolved).resolve() != (package / 'src/Symfony/DependencyInjection/StdnumExtension.php').resolve():
            raise RuntimeError('Disposable app autoloads another source tree')
    extension = 'vendor/php-stdnum/php-stdnum/src/Symfony/DependencyInjection/StdnumExtension.php'
    faults = [
        ('missing-manual-bundle', 'full', 'package/tests/Integration/symfony/config/bundles.php',
         "    Stdnum\\Symfony\\StdnumBundle::class => ['all' => true],\n", '',
         'testManualBundlesPhpActivatesGenericBundleAndWarmsRealCache', 1),
        ('serializer-enabled-without-opt-in', 'full', 'vendor/php-stdnum/php-stdnum/src/Symfony/DependencyInjection/Configuration.php',
         "$serializer->booleanNode('enabled')->defaultFalse()",
         "$serializer->booleanNode('enabled')->defaultTrue()",
         'testInstalledSerializerDoesNotActivatePackageNormalizerByItself', 1),
        ('missing-serializer-silently-skipped', 'minimal', extension,
         "throw new LogicException('Install symfony/serializer before enabling stdnum.serializer.enabled.');", 'return;',
         'testSerializerEnablesIndependentlyAndCoversEveryRegisteredClass', 1),
        ('wrong-normalizer-priority', 'full', extension,
         "->addTag('serializer.normalizer', ['priority' => 1000])", "->addTag('serializer.normalizer', ['priority' => -2000])",
         'testSerializerPriorityHonoursSelectedMaskBeforeCoreJson', 1),
        ('disabled-form-component-autoload', 'full', extension,
         "$formsInstalled = $config['forms'] !== false && interface_exists(FormTypeInterface::class);",
         '$formsInstalled = interface_exists(FormTypeInterface::class);',
         'testExplicitlyDisabledFeaturesDoNotProbeOrLoadOptionalComponents', 1),
    ]
    records = []
    try:
        for label, lane, relative, before, after, selection, expected in faults:
            tree, php = trees[lane], binaries[lane]
            path = tree / relative
            original = path.read_bytes()
            if original.decode().count(before) != expected:
                raise RuntimeError('Fault target changed: ' + label)
            changed = original.decode().replace(before, after, 1).encode()
            control = execute(tree, php, selection, out, label + '-control', False)
            try:
                path.write_bytes(changed)
                if path.read_bytes() != changed or changed == original:
                    raise RuntimeError('Fault application/read-back failed')
                shutil.rmtree(tree / 'var', ignore_errors=True)
                red = execute(tree, php, selection, out, label + '-fault', True)
            finally:
                path.write_bytes(original)
                if path.read_bytes() != original:
                    raise RuntimeError('Byte-exact restoration failed')
                shutil.rmtree(tree / 'var', ignore_errors=True)
            restored = execute(tree, php, selection, out, label + '-restored', False)
            records.append({'fault': label, 'lane': lane, 'path': relative,
                            'original_sha256': hashlib.sha256(original).hexdigest(), 'applied_sha256': hashlib.sha256(changed).hexdigest(),
                            'applied_read_back': True, 'control': control, 'red': red,
                            'restored': restored, 'restored_bytes_exact': True})
        if len(records) != 5:
            raise RuntimeError('Incomplete focused fault population')
        (out / 'results.json').write_text(json.dumps({'fault_count': 5, 'faults': records, 'all_restored_exactly': True}, indent=2) + '\n')
        print('Five applied defects detected by positive assertions; exact restoration and passing controls.')
    finally:
        shutil.rmtree(work)


if __name__ == '__main__':
    main()
