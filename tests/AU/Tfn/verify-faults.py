#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove TFN assertions against applied defects in disposable physical copies.

Every selected defect must produce positive assertion failures, no errors/skips,
and the same selected test names. Exact restoration runs all frozen native tests.
Usage: python3 tests/AU/Tfn/verify-faults.py OUTPUT --php=php8.3 --vendor=VENDOR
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
    paths = ['src/AU/Tfn.php', 'src/AU/TfnFormat.php', 'src/AU/InvalidTfnException.php',
             'src/AU/Internal/TfnFaker.php', 'src/AU/Internal/TfnChecksum.php']
    classes = ['Stdnum\\AU\\Tfn', 'Stdnum\\AU\\TfnFormat', 'Stdnum\\AU\\InvalidTfnException',
               'Stdnum\\AU\\Internal\\TfnFaker', 'Stdnum\\AU\\Internal\\TfnChecksum']
    probe = ('require "vendor/autoload.php"; echo json_encode(array_map('
             'fn($c)=>(new ReflectionClass($c))->getFileName(),' + repr(classes) + '));')
    own = json.loads(subprocess.check_output([str(php), '-r', probe], cwd=tree, env=env))
    require(own == [str(tree / p) for p in paths], 'Faults must execute their own physical sources')
    frozen_tests = ['tests/AU/Tfn/TfnTest.php', 'tests/AU/Tfn/TfnFakerTest.php',
                    'tests/AU/Tfn/TfnFormatTest.php', 'tests/AU/Tfn/SourceArithmeticTest.php']
    configuration = ET.parse(tree / 'phpunit.xml')
    suites = configuration.getroot().find('testsuites')
    suites.clear()
    suite = ET.SubElement(suites, 'testsuite', name='tfn-faults')
    for test in frozen_tests:
        ET.SubElement(suite, 'file').text = test
    configuration.write(tree / 'phpunit.tfn-faults.xml', encoding='utf-8', xml_declaration=True)

    def run(label, selection=None, red=False, expected_names=None):
        junit = out / (label + '.xml')
        command = [str(php), 'vendor/bin/pest', '--configuration=phpunit.tfn-faults.xml', '--parallel', '--processes=28',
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

    native, _, exception, faker, checksum = paths
    arithmetic = 'accepts independently frozen nine-digit controls'
    grammar = 'returns frozen grammar width placeholder and checksum reasons'
    presentation = 'preserves all eight- or nine-digit presentation bytes'
    faker_seeds = 'constructs a one-draw finite nine-digit structural TFN'
    faults = [
        ('reversed-positional-weights', checksum, b'[1, 4, 3, 7, 5, 8, 6, 9, 10]',
         b'[10, 9, 6, 8, 5, 7, 3, 4, 1]', arithmetic),
        ('wrong-mod11-control-orientation', checksum, b'null : $candidate;',
         b'null : (11 - $candidate) % 11;', faker_seeds),
        ('unusable-control-ten-accepted-as-zero', checksum, b'$candidate === 10 ? null : $candidate',
         b'$candidate === 10 ? 0 : $candidate', faker_seeds),
        ('eight-digit-implicit-zero-padding', checksum,
         b'Weighted::sum($value, array_slice(self::WEIGHTS, 0, strlen($value)))',
         b"Weighted::sum(str_pad($value, 9, '0', STR_PAD_LEFT), self::WEIGHTS)",
         'does not equate historical strings'),
        ('lost-legitimate-leading-zero', native, b'$this->value = $normalized;',
         b'$this->value = (string) (int) $normalized;', presentation),
        ('administrative-all-zero-code-accepted', native,
         b'if (in_array($normalized, self::REPORTING_CODES, true))',
         b'if (false && in_array($normalized, self::REPORTING_CODES, true))', grammar),
        ('wrong-native-separated-grouping', native,
         b"substr($this->value, 0, 3).' '.substr($this->value, 3, 3).' '.substr($this->value, 6)",
         b"substr($this->value, 0, 2).' '.substr($this->value, 2, 3).' '.substr($this->value, 5)", presentation),
        ('arbitrary-punctuation-normalized', native,
         b'$normalized = trim($value, " \\t\\n\\r\\v\\f");',
         b'$normalized = str_replace([\'-\', \'.\'], \'\', trim($value, " \\t\\n\\r\\v\\f"));', grammar),
        ('missing-required-checksum', native, b'if (! TfnChecksum::passes($normalized))',
         b'if (false && ! TfnChecksum::passes($normalized))', grammar),
        ('wrong-checksum-reason', native, b'throw InvalidTfnException::invalidChecksum($normalized);',
         b'throw InvalidTfnException::invalidComponent($normalized);', grammar),
        ('original-input-bound-bypassed', native, b'if (InputBound::exceeds($value))',
         b'if (false && InputBound::exceeds($value))', 'refuses original input above128 bytes'),
        ('native-mask-raw-leak', native, b'Mask::window($this->value, 1, strlen($this->value) - 2)',
         b'$this->value', presentation),
        ('modified-deterministic-seed', native, b'Fake::rng($seed)',
         b'Fake::rng($seed === null ? null : ($seed ^ 1))', faker_seeds),
        ('extra-Faker-local-RNG-draw', faker,
         b'$body = (string) $rng->nextInt(10_000_000, 99_999_999);',
         b'$rng->nextInt(0, 9);\n        $body = (string) $rng->nextInt(10_000_000, 99_999_999);', faker_seeds),
        ('extra-Faker-global-RNG-draw', native, b'return new static(TfnFaker::build',
         b'mt_rand();\n        return new static(TfnFaker::build', 'preserves seeded global MT state'),
        ('clock-dependent-Faker', native, b'return new static(TfnFaker::build',
         b'$seed = ($seed ?? 0) ^ ($now?->getTimestamp() ?? 0);\n        return new static(TfnFaker::build',
         'ignores omitted explicit and extreme reference clocks'),
        ('unsafe-native-input-trace', native, br'public static function parse(#[\SensitiveParameter] string $value)',
         b'public static function parse(string $value)', 'protects captured exception'),
        ('unsafe-TypeError-selector-trace', native, br'public function format(#[\SensitiveParameter] TfnFormat $format',
         b'public function format(TfnFormat $format', 'protects captured exception'),
        ('unsafe-helper-selector-trace', faker, br'public static function build(#[\SensitiveParameter] Random $rng)',
         b'public static function build(Random $rng)', 'protects the Faker helper RNG selector'),
        ('unsafe-exception-message', exception,
         b"'Australian Tax File Number has an invalid weighted modulo-eleven checksum.'",
         b"'Australian Tax File Number has an invalid weighted modulo-eleven checksum.'.$value", grammar),
        ('invented-holder-status-getter', native, b'public function value(): string',
         b'public function isRegistered(): bool { return true; }\n\n    public function value(): string',
         'declares readonly structural TFN'),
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
