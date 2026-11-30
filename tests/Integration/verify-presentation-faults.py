#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Apply thirteen presentation defects in disposable source/application copies.

Run after real Laravel/Symfony application builders have passed:
  python3 tests/Integration/verify-presentation-faults.py --out=/tmp/presentation-faults \
    --php=php8.4 --laravel-php=php8.3 --laravel-app=/tmp/presentation-laravel12 \
    --symfony-php=php8.3 --symfony-app=/tmp/presentation-symfony74

Framework vendors are hardlinked read-only; each Stdnum source package is copied
physically. Mutations, compiled containers and test caches are local to disposable
copies. A positive assertion population, zero bootstrap errors/skips, byte-readback
of the applied change, exact restoration and restored GREEN are all mandatory.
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


def digest(value):
    return hashlib.sha256(value).hexdigest()


def copy_tree(source, target):
    shutil.copytree(source, target, ignore=shutil.ignore_patterns(
        '.git', 'vendor', 'build', 'var', '.pest', '.phpunit.cache', '__pycache__'))
    shutil.copytree(source / 'vendor', target / 'vendor', copy_function=os.link)
    installed = target / 'vendor/php-stdnum/php-stdnum'
    if installed.exists():
        shutil.rmtree(installed)
        shutil.copytree(source / 'vendor/php-stdnum/php-stdnum', installed)
    return target


def verify_source(php, cwd, expected, environment):
    command = [php, '-r', 'require "vendor/autoload.php"; echo (new ReflectionClass(Stdnum\\Integration\\IdentifierPresenter::class))->getFileName();']
    result = subprocess.run(command, cwd=cwd, env=environment, capture_output=True, text=True)
    if result.returncode or Path(result.stdout).resolve() != expected.resolve():
        raise RuntimeError('The child did not execute its own copied source: ' + str(cwd))
    return result.stdout


def counts(junit):
    if not junit.is_file():
        raise RuntimeError('No JUnit execution proof: ' + str(junit))
    suites = ET.parse(junit).getroot().findall('testsuite')
    if not suites:
        raise RuntimeError('Empty JUnit suite: ' + str(junit))
    return {key: sum(int(suite.get(key, '0')) for suite in suites)
            for key in ['tests', 'assertions', 'failures', 'errors', 'skipped']}


def run(command, cwd, environment, out, label, expected, red):
    junit = out / (label + '.xml')
    logfile = out / (label + '.log')
    with logfile.open('wb') as log:
        result = subprocess.run([*command, '--log-junit=' + str(junit)], cwd=cwd, env=environment,
                                stdout=log, stderr=subprocess.STDOUT)
    actual = counts(junit)
    if actual['tests'] != expected or actual['assertions'] <= 0 or actual['errors'] or actual['skipped']:
        raise RuntimeError('Incomplete or errored population ' + label + ': ' + json.dumps(actual))
    if red:
        if result.returncode == 0 or actual['failures'] <= 0:
            raise RuntimeError('Applied defect did not cause an assertion failure: ' + label)
    elif result.returncode or actual['failures']:
        raise RuntimeError('GREEN control failed: ' + label)
    return {'exit': result.returncode, **actual, 'junit': str(junit), 'log': str(logfile)}


def mutation(path, before, after, expected=1):
    original = path.read_bytes()
    text = original.decode()
    if text.count(before) != expected:
        raise RuntimeError('Fault target count changed at ' + str(path) + ': ' + repr(before))
    return original, text.replace(before, after, 1).encode()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--tree', type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', default='php')
    parser.add_argument('--laravel-app', type=Path, required=True)
    parser.add_argument('--laravel-php', default='php')
    parser.add_argument('--symfony-app', type=Path, required=True)
    parser.add_argument('--symfony-php', default='php')
    parser.add_argument('--only', action='append', help='Run a named focused fault while developing the harness; final acceptance omits this flag.')
    args = parser.parse_args()
    source = args.tree.resolve()
    out = args.out.resolve()
    out.mkdir(parents=True, exist_ok=False)
    runtimes = {name: shutil.which(value) for name, value in [
        ('root', args.php), ('laravel', args.laravel_php), ('symfony', args.symfony_php)]}
    if not all(runtimes.values()):
        raise RuntimeError('Every requested PHP runtime must be available.')
    work = Path(tempfile.mkdtemp(prefix='stdnum-presentation-faults-', dir=out))
    try:
        trees = {
            'root': copy_tree(source, work / 'root'),
            'laravel': copy_tree(args.laravel_app.resolve(), work / 'laravel'),
            'symfony': copy_tree(args.symfony_app.resolve(), work / 'symfony'),
        }
        environments = {name: os.environ.copy() for name in trees}
        for name, tree in trees.items():
            shim = tree / 'fault-php-bin'
            shim.mkdir()
            (shim / 'php').symlink_to(runtimes[name])
            environments[name]['PATH'] = str(shim) + os.pathsep + environments[name].get('PATH', '')
        environments['laravel'].update({
            'STDNUM_APP_AUTOLOAD': str(trees['laravel'] / 'vendor/autoload.php'),
            'STDNUM_APP_VENDOR': str(trees['laravel'] / 'vendor'),
            'STDNUM_SOURCE_ROOT': str(trees['laravel'] / 'package'),
        })
        environments['symfony'].update({
            'STDNUM_SYMFONY_ENV': str(trees['symfony']),
            'STDNUM_SYMFONY_FORMS': '1',
            'STDNUM_SYMFONY_SERIALIZER': '1',
        })
        config = trees['symfony'] / 'phpunit.generated.xml'
        config.write_text(config.read_text().replace(str(args.symfony_app.resolve()), str(trees['symfony'])))
        resolved = {}
        for name, tree in trees.items():
            relative = 'src/Integration/IdentifierPresenter.php' if name == 'root' else 'vendor/php-stdnum/php-stdnum/src/Integration/IdentifierPresenter.php'
            resolved[name] = verify_source(runtimes[name], tree, tree / relative, environments[name])

        presenter = 'src/Integration/IdentifierPresenter.php'
        normalizer = 'src/Symfony/Serializer/IdentifierNormalizer.php'
        resource = 'src/Laravel/Resources/IdentifierResource.php'
        extension = 'src/Symfony/DependencyInjection/StdnumExtension.php'
        registered_samples = int(subprocess.check_output([runtimes['root'], '-r',
            'require "vendor/autoload.php"; require "tests/Integration/Fixtures/IdentifierSamples.php"; '
            'echo count(Stdnum\\Tests\\Integration\\Fixtures\\IdentifierSamples::all());'],
            cwd=trees['root'], env=environments['root'], text=True))
        # Each row names a real behavior assertion, never merely successful bootstrap.
        faults = [
            ('mask-failure-raw-fallback', 'root', presenter,
             "throw new PresentationException('presentation_failed', $entry['id']);\n        }\n        if (! is_string($formatted)",
             "return $identifier->compact();\n        }\n        if (! is_string($formatted)",
             'tests/Integration/PresenterTest.php', 'fails closed when an allowlisted native masking branch is broken', 1, 1),
            ('eu-partial-redaction', 'root', presenter,
             'return Mask::window($identifier->compact());', 'return Mask::revealTrailing($identifier->compact(), 2);',
             'tests/Integration/PresenterTest.php', 'fully redacts an absent native mask', 1, 1),
            ('masked-default', 'root', presenter,
             "string|UnitEnum $representation = 'canonical'", "string|UnitEnum $representation = 'masked'",
             'tests/Integration/PresenterTest.php', 'uses canonical defaults across presenter entry points', 1, 3),
            ('cnp-getter-expansion', 'laravel', resource,
             '$this->envelope = $envelope;',
             "if ($identifier instanceof \\Stdnum\\RO\\Cnp\\Cnp) { $envelope['birth_date'] = $identifier->getBirthDate()->format('Y-m-d'); }\n        $this->envelope = $envelope;",
             '', 'testNullFactoriesRootWrappingNativeFormatsZerosAndNoRichCnpExport', 1, 1),
            ('wrong-registered-target', 'root', normalizer,
             '[$codec] = $this->context($type, $context, true);',
             '[$codec] = $this->context($type, $context, true);\n        if ($data instanceof Validator) { return $data; }',
             'tests/Integration/SymfonySerializerTest.php', 'rejects invalid data per type', registered_samples, 1),
            ('arbitrary-selector-autoload', 'root', presenter,
             '$codec = new IdentifierCodec($type, $options, $now);',
             'class_exists($type);\n            $codec = new IdentifierCodec($type, $options, $now);',
             'tests/Integration/PresenterTest.php', 'rejects arbitrary selectors without autoload', 1, 1),
            ('direct-null-object', 'root', normalizer,
             '[$codec] = $this->context($type, $context, true);',
             "[$codec] = $this->context($type, $context, true);\n        if ($data === null && $type === \\Stdnum\\RO\\Vat::class) { return $codec->parse('11111110'); }",
             'tests/Integration/SymfonySerializerTest.php', 'rejects invalid data per type', registered_samples, 1),
            ('serializer-priority-bypass', 'symfony', extension,
             "->addTag('serializer.normalizer', ['priority' => 1000])", "->addTag('serializer.normalizer', ['priority' => -2000])",
             '', 'testSerializerPriorityHonoursSelectedMaskBeforeCoreJson', 1, 1),
            ('supported-population-loss', 'root', normalizer,
             "return array_fill_keys(array_column(Registry::all(), 'class'), true);",
             "return array_fill_keys(array_values(array_diff(array_column(Registry::all(), 'class'), [\\Stdnum\\CH\\Ahv::class])), true);",
             'tests/Integration/SymfonySerializerTest.php', 'provides the opt-in normalizer and exact positive registry population', 1, 1),
            ('unsupported-native-accepted', 'root', presenter,
             "throw new InvalidArgumentException('The requested identifier representation is not a supported native format.');",
             'return $identifier->compact();',
             'tests/Integration/PresenterTest.php', 'validates native formats and parser configuration', 1, 1),
            ('invalid-string-swallowed', 'root', presenter,
             'throw new PresentationException(ReasonCode::for($exception->reason), $codec->id);',
             'return Mask::window($value);',
             'tests/Integration/PresenterTest.php', 'presents each registered type', registered_samples, 1),
            ('input-bearing-trace', 'root', presenter,
             '#[\\SensitiveParameter] mixed $value,', 'mixed $value,',
             'tests/Integration/PresenterTest.php', 'protects every presenter input argument', 1, 1),
            ('missing-integration-fixture', 'root', 'tests/Integration/Fixtures/IdentifierSamples.php',
             "            \\Stdnum\\CH\\Ahv::class => ['7560000000002', '7560000000003', '756.0000.0000.02'],\n", '',
             'tests/Integration/PresenterTest.php', 'requires exact registry and presenter specimen populations', 1, 1),
        ]
        if args.only:
            known = {row[0] for row in faults}
            if not set(args.only) <= known:
                raise RuntimeError('Unknown fault selection.')
            faults = [row for row in faults if row[0] in args.only]
        records = []
        for label, lane, relative, before, after, testfile, selection, population, occurrences in faults:
            tree = trees[lane]
            installed = tree if lane == 'root' else tree / 'vendor/php-stdnum/php-stdnum'
            path = installed / relative
            if lane == 'root':
                command = [runtimes[lane], 'vendor/bin/pest', testfile, '--filter=' + selection,
                           '--parallel', '--processes=28', '--compact']
                cwd = tree
            elif lane == 'laravel':
                command = [runtimes[lane], str(tree / 'vendor/bin/paratest'), '-p28', '-c',
                           str(tree / 'package/tests/Integration/laravel/phpunit.xml'), '--filter=' + selection]
                cwd = tree
            else:
                command = [runtimes[lane], str(tree / 'vendor/bin/pest'), '--configuration=' + str(config),
                           '--filter=' + selection, '--parallel', '--processes=28', '--compact']
                cwd = tree / 'package/tests/Integration/symfony'
            control = run(command, cwd, environments[lane], out, label + '-control', population, False)
            original, changed = mutation(path, before, after, occurrences)
            if changed == original:
                raise RuntimeError('Fault did not change bytes: ' + label)
            try:
                path.write_bytes(changed)
                if path.read_bytes() != changed or digest(path.read_bytes()) == digest(original):
                    raise RuntimeError('Fault application read-back failed: ' + label)
                # Recompile from the mutated extension, never a cached donor container.
                if lane == 'symfony':
                    shutil.rmtree(tree / 'var', ignore_errors=True)
                red = run(command, cwd, environments[lane], out, label + '-fault', population, True)
            finally:
                path.write_bytes(original)
                if path.read_bytes() != original:
                    raise RuntimeError('Exact restoration failed: ' + label)
            if lane == 'symfony':
                shutil.rmtree(tree / 'var', ignore_errors=True)
            restored = run(command, cwd, environments[lane], out, label + '-restored', population, False)
            records.append({'fault': label, 'lane': lane, 'path': relative,
                            'original_sha256': digest(original), 'applied_sha256': digest(changed),
                            'applied_read_back': True, 'control': control, 'red': red,
                            'restored': restored, 'restored_bytes_exact': True})
        result = {'source': str(source), 'own_sources': resolved, 'fault_count': len(records),
                  'faults': records, 'all_restored_exactly': True, 'complete_campaign': len(records) == 13}
        (out / 'results.json').write_text(json.dumps(result, indent=2) + '\n')
        print(json.dumps({'faults_detected': len(records), 'all_restored_exactly': True,
                          'results': str(out / 'results.json')}))
    finally:
        shutil.rmtree(work)


if __name__ == '__main__':
    main()
