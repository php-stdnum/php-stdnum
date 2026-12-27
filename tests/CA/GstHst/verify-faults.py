#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove complete GST/HST native assertions against read-back faults in physical own-source copies.

Use OUTPUT outside the repository and a runtime-compatible --vendor directory.
Every selected population must fail with positive assertions and no errors/skips.
Restoration is exact and reruns the complete frozen native test population.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import xml.etree.ElementTree as ET


def require(condition, message):
    if not condition:
        raise AssertionError(message)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('output', type=Path)
    parser.add_argument('--php', default='php8.5')
    parser.add_argument('--vendor', type=Path)
    args = parser.parse_args()
    repo = Path(__file__).resolve().parents[3]
    out = args.output.resolve()
    require(out != repo and repo not in out.parents, 'Output must be outside the repository')
    out.mkdir(parents=True, exist_ok=False)
    tree = out / 'physical'
    shutil.copytree(repo, tree, ignore=shutil.ignore_patterns(
        '.git', 'vendor', 'build', 'var', '.phpunit.cache', '.pest', '__pycache__'))
    shutil.copytree((args.vendor or repo / 'vendor').resolve(), tree / 'vendor',
                    symlinks=False, copy_function=os.link)
    php = Path(shutil.which(args.php) or args.php).resolve()
    runtime = out / 'runtime'
    runtime.mkdir()
    (runtime / 'php').symlink_to(php)
    env = os.environ.copy()
    env['PATH'] = str(runtime) + os.pathsep + env['PATH']
    paths = ['src/CA/GstHst.php', 'src/CA/GstHstFormat.php',
             'src/CA/InvalidGstHstException.php', 'src/Support/Mask.php',
             'resources/registry/manifest.generated.php']
    classes = ['Stdnum\\CA\\GstHst', 'Stdnum\\CA\\GstHstFormat',
               'Stdnum\\CA\\InvalidGstHstException', 'Stdnum\\Support\\Mask']
    probe = ('require "vendor/autoload.php"; echo json_encode(array_map('
             'fn($c)=>(new ReflectionClass($c))->getFileName(),' + repr(classes) + '));')
    own = json.loads(subprocess.check_output([str(php), '-r', probe], cwd=tree, env=env))
    require(own == [str(tree / p) for p in paths[:4]], 'Faults must execute own physical sources')
    originals = {p: (tree / p).read_bytes() for p in paths}

    def run(label, selection=None, red=False, expected_names=None):
        junit = out / (label + '.xml')
        test_file = 'tests/CA/GstHst/NativeTest.php'
        command = [str(php), 'vendor/bin/pest', test_file, '--parallel', '--processes=28',
                   '--compact', '--log-junit=' + str(junit)]
        if selection:
            command.append('--filter=' + selection)
        with (out / (label + '.log')).open('wb') as log:
            child = subprocess.run(command, cwd=tree, env=env, stdout=log, stderr=subprocess.STDOUT, timeout=120)
        require(junit.is_file(), label + ': missing JUnit completion')
        cases = ET.parse(junit).getroot().findall('.//testcase')
        names = sorted(case.get('name') for case in cases)
        counts = dict(tests=len(cases), assertions=sum(int(c.get('assertions', 0)) for c in cases),
                      failures=sum(len(c.findall('failure')) for c in cases),
                      errors=sum(len(c.findall('error')) for c in cases),
                      skipped=sum(len(c.findall('skipped')) for c in cases))
        require(counts['tests'] > 0 and counts['assertions'] > 0, label + ': empty population')
        require(counts['errors'] == counts['skipped'] == 0, label + ': errors/skips are not behavioral RED: ' + repr(counts))
        require(all(f.get('type') == 'PHPUnit\\Framework\\ExpectationFailedException'
                    for c in cases for f in c.findall('failure')), label + ': failure is not an assertion')
        if expected_names is not None:
            require(names == expected_names, label + ': changed or truncated selected population')
        if red:
            require(child.returncode != 0 and counts['failures'] > 0, label + ': defect escaped')
        else:
            require(child.returncode == 0 and counts['failures'] == 0, label + ': GREEN run failed: ' + repr(counts))
        return dict(exit=child.returncode, command=command, **counts), names

    native, _, exception, mask, manifest = paths
    grammar = 'reports independent GST HST envelope-before-width reasons'
    positive = 'preserves independent complete GST HST lexical examples'
    capability = 'declares the exact complete Canadian GST HST format-only capability'
    privacy = 'protects actual GST HST exceptions and TypeError traces'
    assign = b"            $this->value = $parts[1].'RT'.$parts[2];"
    envelope = br"(?:[rR][tT]| [rR][tT] )"
    faults = [
        ('wrong-RT-program-accepted', native, envelope, br'(?:[rR][tTpP]| [rR][tTpP] )', grammar),
        ('valid-RT9999-rejected', native, assign,
         b"            if ($parts[2] === '9999') { throw InvalidGstHstException::invalidFormat($normalized); }\n" + assign, positive),
        ('wrong-BN-width-accepted', native, b'strlen($parts[1]) !== 9',
         b'! in_array(strlen($parts[1]), [8, 9, 10], true)', grammar),
        ('wrong-reference-width-accepted', native, b'strlen($parts[2]) !== 4',
         b'! in_array(strlen($parts[2]), [3, 4, 5], true)', grammar),
        ('lost-BN-leading-zeros', native, assign,
         b"            $this->value = ((string) (int) $parts[1]).'RT'.$parts[2];", positive),
        ('lost-reference-leading-zeros', native, assign,
         b"            $this->value = $parts[1].'RT'.((string) (int) $parts[2]);", positive),
        ('accidental-BN-checksum', native, assign,
         b'            if (! \\Stdnum\\Algorithm\\Luhn::isValid($parts[1])) { throw InvalidGstHstException::invalidFormat($normalized); }\n' + assign,
         'keeps every GST HST numeric position lexical'),
        ('missing-lexical-Fakeable', native,
         b'final readonly class GstHst implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable',
         b'final readonly class GstHst implements Detectable, Formattable, JsonSerializable, Stringable', capability),
        ('wrong-length-reason', native, b'throw InvalidGstHstException::invalidLength($normalized);',
         b'throw InvalidGstHstException::invalidFormat($normalized);', grammar),
        ('bound-bypassed', native, b'if (InputBound::exceeds($value))',
         b'if (false && InputBound::exceeds($value))', 'enforces the original GST HST byte bound'),
        ('partial-grouping-accepted', native, envelope, br' ?[rR][tT] ?', grammar),
        ('arbitrary-internal-whitespace-removed', native, b'$normalized = trim($value, " \\t\\n\\r\\v\\f");',
         b'$normalized = str_replace([" ", "\\t", "\\n", "\\r", "\\v", "\\f"], \'\', trim($value, " \\t\\n\\r\\v\\f"));', grammar),
        ('zero-reference-rejected', native, assign,
         b"            if ($parts[2] === '0000') { throw InvalidGstHstException::invalidFormat($normalized); }\n" + assign, positive),
        ('native-mask-raw-disclosure', native, b'Mask::window(Mask::window($this->value, 1, 8), 11, 3)', b'$this->value', positive),
        ('reference-digits-exposed-in-mask', native, b'Mask::window(Mask::window($this->value, 1, 8), 11, 3)',
         b'Mask::window($this->value, 1, 8)', positive),
        ('shared-mask-primitive-bypassed', mask,
         b'return substr($value, 0, $offset)\n            .str_repeat(self::MASK_CHARACTER, $length)\n            .substr($value, $offset + $length);',
         b'return $value;', positive),
        ('unsafe-native-input-trace', native, br'public static function parse(#[\SensitiveParameter] string $value)',
         b'public static function parse(string $value)', privacy),
        ('unsafe-TypeError-selector', native, br'public function format(#[\SensitiveParameter] GstHstFormat $format',
         b'public function format(GstHstFormat $format', privacy),
        ('unsafe-TypeError-factory', exception, br'public static function invalidFormat(#[\SensitiveParameter] string $value)',
         b'public static function invalidFormat(string $value)', privacy),
        ('unsafe-identifier-message', exception,
         b"'Canadian GST/HST program account has an invalid format: use decimal BN digits, RT and decimal reference digits in a complete compact or spaced account.'",
         b"'Canadian GST/HST program account has an invalid format: use decimal BN digits, RT and decimal reference digits in a complete compact or spaced account.'.$value", privacy),
        ('invented-checksum-corroboration', native, b'        return [];',
         b'        return [Corroboration::Checksum];', capability),
        ('invented-Company-facet', native, b'kind: Kind::Vat,', b'kind: Kind::Company,', capability),
        ('original-input-lost', native, b'throw $exception->forInput($value);', b'throw $exception;',
         'retains original malformed GST HST presentation'),
        ('invented-status-getter', native, b'    public function value(): string',
         b'    public function getStatus(): string { return "active"; }\n\n    public function value(): string', capability),
    ]
    control, all_names = run('control')
    results = []
    for label, relative, before, after, selection in faults:
        original = originals[relative]
        require(original.count(before) == 1, label + ': source fault anchor is not unique')
        changed = original.replace(before, after, 1)
        require(changed != original, label + ': source fault was not applied')
        target = tree / relative
        expected = sorted(name for name in all_names if selection in name)
        require(expected, label + ': selected test assertions are absent')
        try:
            target.write_bytes(changed)
            require(target.read_bytes() == changed, label + ': applied bytes not read back')
            require(subprocess.run([str(php), '-l', str(target)], capture_output=True).returncode == 0,
                    label + ': syntax errors are not behavioral RED')
            red, _ = run(label + '-red', selection, red=True, expected_names=expected)
        finally:
            target.write_bytes(original)
        require(target.read_bytes() == original, label + ': exact restoration failed')
        restored, _ = run(label + '-restored', expected_names=all_names)
        require((restored['tests'], restored['assertions']) == (control['tests'], control['assertions']),
                label + ': the restored run differs from the control run: ' + repr(restored))
        row = dict(fault=label, file=relative, original_sha256=hashlib.sha256(original).hexdigest(),
                   applied_sha256=hashlib.sha256(changed).hexdigest(), applied_readback=True,
                   restored_exactly=True, red=red, restored=restored)
        results.append(row)
        print(label, red['failures'], 'positive assertion failures; exact-restored GREEN', flush=True)
    require(all((tree / p).read_bytes() == data for p, data in originals.items()), 'Final source differs')
    (out / 'results.json').write_text(json.dumps(dict(php=str(php), own_source_paths=own,
                                                   control=control,
                                                   faults=results), indent=2) + '\n')


if __name__ == '__main__':
    main()
