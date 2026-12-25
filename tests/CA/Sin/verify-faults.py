#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove SIN assertions against applied defects in disposable physical copies.

Every selected defect must produce positive assertion failures, no errors/skips,
and the same selected test names. Exact restoration runs all frozen native tests.
Usage: python3 tests/CA/Sin/verify-faults.py OUTPUT --php=php8.3 --vendor=VENDOR
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import xml.etree.ElementTree as ET


def require(condition, message):
    if not condition:
        raise AssertionError(message)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('output', type=Path)
    parser.add_argument('--php', default=shutil.which('php8.4') or 'php')
    parser.add_argument('--vendor', type=Path)
    args = parser.parse_args()
    repo = Path(__file__).resolve().parents[3]
    out = args.output.resolve()
    require(out != repo and repo not in out.parents, 'Use an output outside the repository')
    out.mkdir(parents=True, exist_ok=False)
    tree = out / 'physical'
    shutil.copytree(repo, tree, ignore=shutil.ignore_patterns(
        '.git', 'vendor', 'build', 'var', '.phpunit.cache', '.pest', '__pycache__'))
    # Dependency bytes are read only; all mutable production/test files are copies.
    shutil.copytree((args.vendor or repo / 'vendor').resolve(), tree / 'vendor',
                    symlinks=False, copy_function=os.link)
    php = Path(shutil.which(args.php) or args.php).resolve()
    runtime = out / 'runtime'
    runtime.mkdir()
    (runtime / 'php').symlink_to(php)
    env = os.environ.copy()
    env['PATH'] = str(runtime) + os.pathsep + env['PATH']
    paths = ['src/CA/Sin.php', 'src/CA/SinFormat.php', 'src/CA/InvalidSinException.php',
             'src/CA/Internal/SinFaker.php', 'src/Algorithm/Luhn.php']
    classes = ['Stdnum\\CA\\Sin', 'Stdnum\\CA\\SinFormat', 'Stdnum\\CA\\InvalidSinException',
               'Stdnum\\CA\\Internal\\SinFaker', 'Stdnum\\Algorithm\\Luhn']
    probe = ('require "vendor/autoload.php"; echo json_encode(array_map('
             'fn($c)=>(new ReflectionClass($c))->getFileName(),' + repr(classes) + '));')
    own = json.loads(subprocess.check_output([str(php), '-r', probe], cwd=tree, env=env))
    require(own == [str(tree / p) for p in paths], 'Faults must execute their own physical sources')
    frozen_tests = ['tests/CA/Sin/SinTest.php', 'tests/CA/Sin/FakerTest.php',
                    'tests/CA/Sin/LuhnOrientationTest.php']
    configuration = ET.parse(tree / 'phpunit.xml')
    suites = configuration.getroot().find('testsuites')
    suites.clear()
    suite = ET.SubElement(suites, 'testsuite', name='sin-faults')
    for test in frozen_tests:
        ET.SubElement(suite, 'file').text = test
    configuration.write(tree / 'phpunit.sin-faults.xml', encoding='utf-8', xml_declaration=True)

    def run(label, selection=None, red=False, expected_names=None):
        junit = out / (label + '.xml')
        command = [str(php), 'vendor/bin/pest', '--configuration=phpunit.sin-faults.xml', '--parallel', '--processes=28',
                   '--compact', '--log-junit=' + str(junit)]
        if selection:
            command.append('--filter=' + selection)
        with (out / (label + '.log')).open('wb') as log:
            child = subprocess.run(command, cwd=tree, env=env, stdout=log, stderr=subprocess.STDOUT)
        require(junit.is_file(), label + ': missing complete JUnit')
        cases = ET.parse(junit).getroot().findall('.//testcase')
        names = sorted(case.get('name') for case in cases)
        counts = dict(tests=len(cases), assertions=sum(int(c.get('assertions', 0)) for c in cases),
                      failures=sum(len(c.findall('failure')) for c in cases),
                      errors=sum(len(c.findall('error')) for c in cases),
                      skipped=sum(len(c.findall('skipped')) for c in cases))
        require(counts['tests'] > 0 and counts['assertions'] > 0, label + ': empty population')
        require(counts['errors'] == counts['skipped'] == 0,
                label + ': errors/skips cannot substitute for assertions: ' + repr(counts))
        if expected_names is not None:
            require(names == expected_names, label + ': changed/truncated selected population')
        if red:
            require(child.returncode != 0 and counts['failures'] > 0, label + ': defect escaped')
        else:
            require(child.returncode == 0 and counts['failures'] == 0, label + ': GREEN run failed: ' + repr(counts))
        return dict(exit=child.returncode, **counts), names

    native, _, exception, faker, luhn = paths
    arithmetic = 'proves the existing Luhn primitive agrees'
    grammar = 'returns exact grammar width administrative-component and checksum reasons'
    presentation = 'preserves every significant zero'
    faker_seeds = 'forms a bounded two-draw structural SIN'
    faults = [
        ('wrong-Luhn-orientation', luhn, b'if ($i % 2 === 1)', b'if ($i % 2 === 0)', arithmetic),
        ('missing-double-digit-adjustment', luhn, b'$d -= 9;', b'$d -= 0;', arithmetic),
        ('wrong-zero-control', luhn, b'return (10 - self::sum($payload.\'0\') % 10) % 10;',
         b'return 10 - self::sum($payload.\'0\') % 10;', arithmetic),
        ('all-zero-placeholder-accepted', native, b"if ($normalized === '000000000')",
         b"if (false && $normalized === '000000000')", grammar),
        ('unsupported-universal-prefix-ban', native, b"if ($normalized === '000000000')",
         b"if (in_array($normalized[0], ['0', '8'], true) || $normalized === '000000000')",
         'accepts broad structural prefixes'),
        ('missing-required-checksum', native, b'if (! Luhn::isValid($normalized))',
         b'if (false && ! Luhn::isValid($normalized))', grammar),
        ('arbitrary-separator-normalization', native, b'$normalized = trim($value, " \\t\\n\\r\\v\\f");',
         b'$normalized = str_replace([\'-\', \' \'], \'\', trim($value, " \\t\\n\\r\\v\\f"));', grammar),
        ('lost-leading-zero', native, b'$this->value = $normalized;',
         b'$this->value = (string) (int) $normalized;', presentation),
        ('wrong-checksum-reason', native, b'throw InvalidSinException::invalidChecksum($normalized);',
         b'throw InvalidSinException::invalidComponent($normalized);', grammar),
        ('original-input-bound-bypassed', native, b'if (InputBound::exceeds($value))',
         b'if (false && InputBound::exceeds($value))', 'refuses more than 128 original bytes'),
        ('native-mask-raw-leak', native, b'Mask::window($this->value, 1, 7)', b'$this->value', presentation),
        ('modified-deterministic-seed', native, b'Fake::rng($seed)',
         b'Fake::rng($seed === null ? null : ($seed ^ 1))', faker_seeds),
        ('extra-Faker-PRNG-draw', faker, b'$body = (string) $rng->nextInt(1, 7)',
         b'$rng->nextInt(0, 9);\n        $body = (string) $rng->nextInt(1, 7)', faker_seeds),
        ('extra-global-RNG-draw', native, b'return new static(SinFaker::build',
         b'mt_rand();\n        return new static(SinFaker::build', 'preserves global RNG state'),
        ('ignored-clock-inspected', native, b'return new static(SinFaker::build',
         b'$now?->getTimestamp();\n        return new static(SinFaker::build', 'ignores omitted explicit and extreme SIN clocks'),
        ('unsafe-native-input-trace', native, br'public static function parse(#[\SensitiveParameter] string $value)',
         b'public static function parse(string $value)', 'keeps invalid SIN inputs out of captured library exception trace'),
        ('unsafe-TypeError-selector-argument', native, br'public function format(#[\SensitiveParameter] SinFormat $format',
         b'public function format(SinFormat $format', 'protects wrongly typed native selectors'),
        ('unsafe-helper-selector', faker, br'public static function build(#[\SensitiveParameter] Random $rng)',
         b'public static function build(Random $rng)', 'protects the structural SIN Faker helper selector'),
        ('unsafe-exception-message', exception, b"'Canadian Social Insurance Number has an invalid Luhn check digit.'",
         b"'Canadian Social Insurance Number has an invalid Luhn check digit.'.$value", grammar),
        ('invented-status-getter', native, b'public function value(): string',
         b"public function isTemporary(): bool { return $this->value[0] === '9'; }\n\n    public function value(): string",
         'declares an immutable structural Canadian SIN'),
    ]
    originals = {p: (tree / p).read_bytes() for p in paths}
    control, all_names = run('control')
    results = []
    for label, relative, before, after, selection in faults:
        original = originals[relative]
        require(original.count(before) == 1, label + ': exact source anchor changed')
        changed = original.replace(before, after, 1)
        require(changed != original, label + ': fault not applied')
        target = tree / relative
        expected = sorted(name for name in all_names if selection in name)
        require(expected, label + ': selected tests absent')
        try:
            target.write_bytes(changed)
            require(target.read_bytes() == changed, label + ': readback differs')
            require(subprocess.run([str(php), '-l', str(target)], capture_output=True).returncode == 0,
                    label + ': syntax failure is not behavioral RED')
            failed, _ = run(label + '-red', selection, red=True, expected_names=expected)
        finally:
            target.write_bytes(original)
        require(target.read_bytes() == original, label + ': exact restoration failed')
        restored, _ = run(label + '-restored', expected_names=all_names)
        require(restored == control, label + ': the restored run differs from the control run: ' + repr(restored))
        row = dict(fault=label, file=relative, applied_sha256=hashlib.sha256(changed).hexdigest(),
                   restored_sha256=hashlib.sha256(original).hexdigest(), applied_readback=True,
                   restored_exactly=True, failed=failed, restored=restored)
        results.append(row)
        print(json.dumps(row), flush=True)
    require(all((tree / p).read_bytes() == b for p, b in originals.items()), 'Final source differs')
    (out / 'results.json').write_text(json.dumps(dict(php=str(php), own_source_paths=own,
                                                   control=control, faults=results), indent=2) + '\n')


if __name__ == '__main__':
    main()
