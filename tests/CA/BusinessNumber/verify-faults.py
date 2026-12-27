#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove BN native assertions against read-back faults in physical own-source copies.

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
    paths = ['src/CA/BusinessNumber.php', 'src/CA/BusinessNumberFormat.php',
             'src/CA/InvalidBusinessNumberException.php', 'src/Support/Mask.php',
             'resources/registry/manifest.generated.php']
    classes = ['Stdnum\\CA\\BusinessNumber', 'Stdnum\\CA\\BusinessNumberFormat',
               'Stdnum\\CA\\InvalidBusinessNumberException', 'Stdnum\\Support\\Mask']
    probe = ('require "vendor/autoload.php"; echo json_encode(array_map('
             'fn($c)=>(new ReflectionClass($c))->getFileName(),' + repr(classes) + '));')
    own = json.loads(subprocess.check_output([str(php), '-r', probe], cwd=tree, env=env))
    require(own == [str(tree / p) for p in paths[:4]], 'Faults must execute own physical sources')
    originals = {p: (tree / p).read_bytes() for p in paths}

    def run(label, selection=None, red=False, expected_names=None, detection=False):
        junit = out / (label + '.xml')
        test_file = 'tests/CA/BusinessNumberDetectionTest.php' if detection else 'tests/CA/BusinessNumberTest.php'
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
    grammar = 'reports independent BN character-before-width reasons'
    positive = 'preserves the independent BN lexical examples'
    capability = 'declares the exact format-only Canadian Business Number capability'
    privacy = 'protects actual BN exception and TypeError arguments'
    assign = b'            $this->value = $normalized;'
    faults = [
        ('wrong-width-accepted', native, b'strlen($normalized) !== 9',
         b'! in_array(strlen($normalized), [8, 9, 10], true)', grammar, False),
        ('valid-leading-zero-rejected', native, assign,
         b"            if ($normalized[0] === '0') { throw InvalidBusinessNumberException::invalidLength($normalized); }\n" + assign,
         positive, False),
        ('lexical-all-zero-rejected', native, assign,
         b"            if ($normalized === '000000000') { throw InvalidBusinessNumberException::invalidLength($normalized); }\n" + assign,
         positive, False),
        ('accidental-Luhn-restriction', native, assign,
         b'            if (! \\Stdnum\\Algorithm\\Luhn::isValid($normalized)) { throw InvalidBusinessNumberException::invalidFormat($normalized); }\n' + assign,
         'keeps every digit position lexical', False),
        ('missing-lexical-Fakeable', native,
         b'final readonly class BusinessNumber implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable',
         b'final readonly class BusinessNumber implements Detectable, Formattable, JsonSerializable, Stringable', capability, False),
        ('lost-leading-zero-text', native, b'$this->value = $normalized;',
         b'$this->value = (string) (int) $normalized;', positive, False),
        ('wrong-length-reason', native, b'throw InvalidBusinessNumberException::invalidLength($normalized);',
         b'throw InvalidBusinessNumberException::invalidFormat($normalized);', grammar, False),
        ('bound-bypassed', native, b'if (InputBound::exceeds($value))',
         b'if (false && InputBound::exceeds($value))', 'enforces the original BN byte bound', False),
        ('punctuation-normalized', native, b'$normalized = trim($value, " \\t\\n\\r\\v\\f");',
         b'$normalized = str_replace(\'-\', \'\', trim($value, " \\t\\n\\r\\v\\f"));', grammar, False),
        ('native-mask-raw-output', native, b'Mask::window($this->value, 1, 7)', b'$this->value', positive, False),
        ('shared-mask-primitive-dependency', mask,
         b'return substr($value, 0, $offset)\n            .str_repeat(self::MASK_CHARACTER, $length)\n            .substr($value, $offset + $length);',
         b'return $value;', positive, False),
        ('unsafe-native-input-trace', native, br'public static function parse(#[\SensitiveParameter] string $value)',
         b'public static function parse(string $value)', privacy, False),
        ('unsafe-TypeError-selector', native, br'public function format(#[\SensitiveParameter] BusinessNumberFormat $format',
         b'public function format(BusinessNumberFormat $format', privacy, False),
        ('unsafe-TypeError-factory', exception, br'public static function invalidFormat(#[\SensitiveParameter] string $value)',
         b'public static function invalidFormat(string $value)', privacy, False),
        ('unsafe-identifier-message', exception,
         b"'Canadian Business Number has an invalid format: use ASCII digits without internal separators.'",
         b"'Canadian Business Number has an invalid format: use ASCII digits without internal separators.'.$value", privacy, False),
        ('invented-checksum-corroboration', native, b'        return [];',
         b'        return [Corroboration::Checksum];', capability, False),
        ('invented-Company-facet', native, b'kind: Kind::Tax,', b'kind: Kind::Company,', capability, False),
        ('original-input-lost', native, b'throw $exception->forInput($value);', b'throw $exception;',
         'retains original BN presentation', False),
        ('invented-status-getter', native, b'    public function value(): string',
         b'    public function getStatus(): string { return "active"; }\n\n    public function value(): string', capability, False),
    ]
    entry = re.search(rb'  \d+ => \n  array \(\n    \'class\' => \'Stdnum\\\\CA\\\\BusinessNumber\',.*?\n  \),\n', originals[manifest], re.S)
    require(entry is not None, 'Exact generated BN manifest entry is absent')
    faults.append(('missing-Registry-entry', manifest, entry[0], b'', None, True))
    control, all_names = run('control')
    detection_control, detection_names = run('detection-control', detection=True)
    results = []
    for label, relative, before, after, selection, detection in faults:
        original = originals[relative]
        require(original.count(before) == 1, label + ': source fault anchor is not unique')
        changed = original.replace(before, after, 1)
        require(changed != original, label + ': source fault was not applied')
        target = tree / relative
        expected = detection_names if detection else sorted(name for name in all_names if selection in name)
        require(expected, label + ': selected test assertions are absent')
        try:
            target.write_bytes(changed)
            require(target.read_bytes() == changed, label + ': applied bytes not read back')
            require(subprocess.run([str(php), '-l', str(target)], capture_output=True).returncode == 0,
                    label + ': syntax errors are not behavioral RED')
            red, _ = run(label + '-red', selection, red=True, expected_names=expected, detection=detection)
        finally:
            target.write_bytes(original)
        require(target.read_bytes() == original, label + ': exact restoration failed')
        after = [(control, run(label + '-restored', expected_names=all_names)[0])]
        if detection:
            after.append((detection_control, run(label + '-detection-restored', expected_names=detection_names, detection=True)[0]))
        for first, restored in after:
            require((restored['tests'], restored['assertions']) == (first['tests'], first['assertions']),
                    label + ': the restored run differs from the control run: ' + repr(restored))
        row = dict(fault=label, file=relative, original_sha256=hashlib.sha256(original).hexdigest(),
                   applied_sha256=hashlib.sha256(changed).hexdigest(), applied_readback=True,
                   restored_exactly=True, red=red, restored=after[0][1])
        results.append(row)
        print(label, red['failures'], 'positive assertion failures; exact-restored GREEN', flush=True)
    require(all((tree / p).read_bytes() == data for p, data in originals.items()), 'Final source differs')
    (out / 'results.json').write_text(json.dumps(dict(php=str(php), own_source_paths=own,
                                                   control=control, detection_control=detection_control,
                                                   faults=results), indent=2) + '\n')


if __name__ == '__main__':
    main()
