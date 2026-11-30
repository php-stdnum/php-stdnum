#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove failed/truncated native-child assertions discriminate in physical copies.

Only the disposable Runner is damaged. Real Pest assertions must fail without
test errors, and the exact restored source must pass the same parallel suite.
The development tooling is external; every library and test helper class loads
from the physical copy and its source path is checked before the suite starts.
"""

import argparse
from concurrent.futures import ThreadPoolExecutor
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import xml.etree.ElementTree as ET


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--tooling', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', default='php8.4')
    args = parser.parse_args()
    source, tooling, output = args.source.resolve(), args.tooling.resolve(), args.out.resolve()
    php = shutil.which(args.php)
    if php is None or output.exists() or any(root == output or root in output.parents for root in [source, tooling]):
        raise RuntimeError('Use valid tooling and a fresh external physical output.')
    output.mkdir(parents=True)

    def sha(data):
        return hashlib.sha256(data).hexdigest()

    def control(spec):
        label, old, new = spec
        directory = output / label
        directory.mkdir()
        tree = directory / 'physical'
        tree.mkdir()
        hashes = {}
        for component in ['src', 'resources', 'tests']:
            if any(path.is_symlink() for path in (source / component).rglob('*')):
                raise RuntimeError('A physical source tree is required.')
            shutil.copytree(source / component, tree / component,
                            ignore=shutil.ignore_patterns('__pycache__', '*.pyc'))
            for path in (tree / component).rglob('*'):
                if path.is_file():
                    relative = str(path.relative_to(tree))
                    if path.read_bytes() != (source / relative).read_bytes():
                        raise RuntimeError('The source copy did not read back.')
                    hashes[relative] = sha(path.read_bytes())
        for name in ['composer.json', 'phpunit.xml']:
            shutil.copy2(tooling / name, tree / name)
        bootstrap = tree / 'physical-bootstrap.php'
        # Composer supplies Pest/PHPUnit only. Prepending the local map makes
        # runtime source identity an executed assertion rather than a promise.
        bootstrap.write_text("<?php\nrequire " + json.dumps(str(tooling / 'vendor/autoload.php')) + ";\n" + r'''
spl_autoload_register(static function (string $class): void {
    $prefix = str_starts_with($class, 'Stdnum\\Tests\\') ? 'Stdnum\\Tests\\' : 'Stdnum\\';
    if (!str_starts_with($class, $prefix)) return;
    $directory = $prefix === 'Stdnum\\Tests\\' ? '/tests/' : '/src/';
    $path = __DIR__.$directory.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($path)) require $path;
}, true, true);
foreach ([Stdnum\Registry\Registry::class, Stdnum\Tests\Differential\Runner::class,
          Stdnum\Tests\Differential\Arm::class] as $class) {
    $path = realpath((new ReflectionClass($class))->getFileName());
    if (!str_starts_with($path, __DIR__.'/')) throw new RuntimeException('Wrong physical source path.');
}
''')
        query = 'require ' + json.dumps(str(bootstrap)) + r''';$out=[];
foreach([Stdnum\Registry\Registry::class,Stdnum\Tests\Differential\Runner::class,
Stdnum\Tests\Differential\Arm::class] as $class){$out[$class]=(new ReflectionClass($class))->getFileName();}
echo json_encode($out,JSON_THROW_ON_ERROR);'''
        paths = json.loads(subprocess.check_output([php, '-r', query], cwd=tree))

        def run(name):
            junit = directory / (name + '.xml')
            temporary = directory / (name + '-tmp')
            temporary.mkdir()
            environment = dict(os.environ, TMPDIR=str(temporary))
            child = subprocess.run([php, str(tooling / 'vendor/bin/pest'),
                'tests/Differential/RunnerSafetyTest.php', '--bootstrap=' + str(bootstrap),
                '--parallel', '--processes=28', '--colors=never', '--log-junit=' + str(junit)],
                cwd=tree, env=environment, capture_output=True)
            (directory / (name + '.stdout')).write_bytes(child.stdout)
            (directory / (name + '.stderr')).write_bytes(child.stderr)
            suite = ET.parse(junit).getroot().find('testsuite')
            result = {key: int(suite.get(key, '0')) for key in ['tests', 'assertions', 'failures', 'errors', 'skipped']}
            if result['tests'] != 15 or result['assertions'] <= 0 or result['errors'] or result['skipped']:
                raise RuntimeError('The Runner control did not execute positive assertion tests without errors.')
            return {'exit': child.returncode, **result}

        baseline = run('control')
        if baseline['exit'] or baseline['failures']:
            raise RuntimeError('The clean native-child guard suite did not pass.')
        target = tree / 'tests/Differential/Runner.php'
        original = target.read_bytes()
        if original.count(old) != 1:
            raise RuntimeError('The actual Runner fault anchor is not unique.')
        damaged = original.replace(old, new, 1)
        target.write_bytes(damaged)
        if target.read_bytes() != damaged or damaged == original:
            raise RuntimeError('The native Runner guard fault did not apply.')
        subprocess.run([php, '-l', str(target)], check=True, stdout=subprocess.DEVNULL)
        try:
            broken = run('applied')
            if broken['exit'] == 0 or broken['failures'] < (1 if label == 'global-scope-population' else 2):
                raise RuntimeError('The real native-child assertions did not detect the bypassed guard.')
        finally:
            target.write_bytes(original)
            if target.read_bytes() != original:
                raise RuntimeError('The native Runner guard did not restore exactly.')
        restored = run('restored')
        if restored['exit'] or restored['failures'] or any(
            sha((tree / path).read_bytes()) != digest for path, digest in hashes.items()
        ):
            raise RuntimeError('The exact restored Runner control did not pass.')
        result = {'control': label, 'source_paths': paths, 'control_suite': baseline,
            'applied_suite': broken, 'restored_suite': restored, 'applied_readback': True,
            'before_sha256': sha(original), 'applied_sha256': sha(damaged),
            'restored_byte_identically': True}
        (directory / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
        print(label, broken['failures'], 'real assertion failures; restored GREEN', flush=True)
        return result

    specifications = [
        ('failed-child', b'if ($status !== 0 || $stderr !== \'\') {', b'if (false) {'),
        ('truncated-child', b"if ($observed <= 0 || $completion['expected'] !== $observed || $completion['observations'] !== $observed) {", b'if (false) {'),
        ('global-scope-population',
         b'((getenv("STDNUM_COMPARE_KIND_VALUES") ? count(json_decode(getenv("STDNUM_COMPARE_KIND_VALUES"), true, flags: JSON_THROW_ON_ERROR)) : count(\\Stdnum\\Kind::cases())) + 1 + (getenv("STDNUM_COMPARE_GLOBAL_SCOPE") === "1" ? 1 : 0)) * (count($corpus) + 1)',
         b'(count(\\Stdnum\\Kind::cases()) + 1) * (count($corpus) + 1)'),
    ]
    with ThreadPoolExecutor(2) as pool:
        results = list(pool.map(control, specifications))
    (output / 'result.json').write_text(json.dumps({'controls': results,
        'php_binary': php, 'php_version': subprocess.check_output([php, '-r', 'echo PHP_VERSION;'], text=True)}, indent=2) + '\n')


if __name__ == '__main__':
    main()
