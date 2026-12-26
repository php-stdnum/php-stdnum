#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove ITN/TTN native assertions against physical source defects.

Usage: python3 tests/CA/verify-tax-number-faults.py OUTPUT --php=php8.3 --vendor=VENDOR
Only disposable production copies are edited. Every applied source is read back,
must fail a positive unchanged assertion population without bootstrap errors or
skips, and is restored byte-exactly before the complete frozen native GREEN.
No personal/generated identifier is sent to an authority.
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
    repo = Path(__file__).resolve().parents[2]
    out = args.output.resolve()
    require(out != repo and repo not in out.parents, 'Use a new output outside the repository')
    out.mkdir(parents=True, exist_ok=False)
    tree = out / 'physical'
    shutil.copytree(repo, tree, ignore=shutil.ignore_patterns(
        '.git', 'vendor', 'build', 'var', '.phpunit.cache', '.pest', '__pycache__'))
    # Dependency bytes are never edited. Hardlinks have own-tree paths; no source
    # or Composer-loader symlink can route the fault into the original tree.
    shutil.copytree((args.vendor or repo / 'vendor').resolve(), tree / 'vendor',
                    symlinks=False, copy_function=os.link)
    php = Path(shutil.which(args.php) or args.php).resolve()
    runtime = out / 'runtime'
    runtime.mkdir()
    (runtime / 'php').symlink_to(php)
    env = os.environ.copy()
    env['PATH'] = str(runtime) + os.pathsep + env['PATH']
    classes = ['Stdnum\\CA\\Itn', 'Stdnum\\CA\\Ttn',
               'Stdnum\\CA\\InvalidItnException', 'Stdnum\\CA\\InvalidTtnException',
               'Stdnum\\CA\\ItnFormat', 'Stdnum\\CA\\TtnFormat']
    paths = ['src/CA/Itn.php', 'src/CA/Ttn.php',
             'src/CA/InvalidItnException.php', 'src/CA/InvalidTtnException.php',
             'src/CA/ItnFormat.php', 'src/CA/TtnFormat.php']
    probe = ('require "vendor/autoload.php"; echo json_encode(array_map('
             'fn($c)=>(new ReflectionClass($c))->getFileName(),' + repr(classes) + '));')
    own = json.loads(subprocess.check_output([str(php), '-r', probe], cwd=tree, env=env))
    require(own == [str(tree / p) for p in paths], 'Faults must execute own physical sources')

    def run(label, selection=None, red=False, expected_names=None):
        junit = out / (label + '.xml')
        command = [str(php), 'vendor/bin/pest', 'tests/CA/TaxNumberFormatTest.php',
                   '--parallel', '--processes=28', '--compact', '--log-junit=' + str(junit)]
        if selection:
            command.append('--filter=' + selection)
        with (out / (label + '.log')).open('wb') as log:
            child = subprocess.run(command, cwd=tree, env=env, stdout=log, stderr=subprocess.STDOUT)
        require(junit.is_file(), label + ': missing JUnit completion')
        cases = ET.parse(junit).getroot().findall('.//testcase')
        names = sorted(case.get('name') for case in cases)
        counts = dict(tests=len(cases), assertions=sum(int(c.get('assertions', 0)) for c in cases),
                      failures=sum(len(c.findall('failure')) for c in cases),
                      errors=sum(len(c.findall('error')) for c in cases),
                      skipped=sum(len(c.findall('skipped')) for c in cases))
        require(counts['tests'] > 0 and counts['assertions'] > 0, label + ': empty population')
        require(counts['errors'] == counts['skipped'] == 0,
                label + ': errors/skips are not behavioral RED: ' + repr(counts))
        if expected_names is not None:
            require(names == expected_names, label + ': changed or truncated selected population')
        if red:
            require(child.returncode != 0 and counts['failures'] > 0, label + ': defect escaped')
        else:
            require(child.returncode == 0 and counts['failures'] == 0, label + ': GREEN run failed: ' + repr(counts))
        return dict(exit=child.returncode, **counts), names

    prefixes = 'examines every CRA two-digit personal tax prefix'
    grammar = 'reports exact personal tax reason precedence'
    capability = 'exposes the exact CRA format-only personal tax capability'
    presentation = 'preserves each source-qualified personal tax format'
    privacy = 'protects raw personal tax exception and TypeError traces'
    faults = []
    for number, permitted, wrong, specimen in [
        ('Itn', [b'08', b'09'], b'07', b'080000000'),
        ('Ttn', [b'01', b'03'], b'02', b'010000000'),
    ]:
        native = 'src/CA/' + number + '.php'
        exception = 'src/CA/Invalid' + number + 'Exception.php'
        choices = b"['" + permitted[0] + b"', '" + permitted[1] + b"']"
        faults.append((number + '-wrong-prefix-accepted', native, choices,
                       choices[:-1] + b", '" + wrong + b"']", prefixes))
        for index, prefix in enumerate(permitted):
            faults.append((number + '-valid-prefix-' + prefix.decode() + '-rejected', native,
                           choices, b"['" + permitted[1-index] + b"']", prefixes))
        faults.extend([
            (number + '-fabricated-SIN-checksum', native, b'            $this->value = $normalized;',
             b'            if (! \\Stdnum\\Algorithm\\Luhn::isValid($normalized)) {\n'
             b'                throw Invalid' + number.encode() + b'Exception::invalidComponent($normalized);\n'
             b'            }\n\n            $this->value = $normalized;',
             'accepts suffix digit changes throughout'),
            (number + '-missing-lexical-Fakeable', native,
             b'final readonly class ' + number.encode() + b' implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable',
             b'final readonly class ' + number.encode() + b' implements Detectable, Formattable, JsonSerializable, Stringable', capability),
            (number + '-lost-leading-zero', native, b'$this->value = $normalized;',
             b'$this->value = (string) (int) $normalized;', presentation),
            (number + '-wrong-width', native, b'strlen($normalized) !== 9',
             b'strlen($normalized) !== 8', grammar),
            (number + '-width-wrong-reason', native,
             b'throw Invalid' + number.encode() + b'Exception::invalidLength($normalized);',
             b'throw Invalid' + number.encode() + b'Exception::invalidComponent($normalized);', grammar),
            (number + '-forbidden-characters-wrong-reason', native,
             b'throw Invalid' + number.encode() + b'Exception::invalidFormat($normalized);',
             b'throw Invalid' + number.encode() + b'Exception::invalidLength($normalized);', grammar),
            (number + '-original-bound-bypassed', native, b'if (InputBound::exceeds($value))',
             b'if (false && InputBound::exceeds($value))', 'bounds original personal tax input'),
            (number + '-punctuation-normalized', native,
             b'$normalized = trim($value, " \\t\\n\\r\\v\\f");',
             b'$normalized = str_replace([\'-\', \'.\'], \'\', trim($value, " \\t\\n\\r\\v\\f"));', grammar),
            (number + '-native-mask-raw-leak', native, b'Mask::window($this->value, 1, 7)',
             b'$this->value', presentation),
            (number + '-unsafe-native-parse-trace', native,
             br'public static function parse(#[\SensitiveParameter] string $value)',
             b'public static function parse(string $value)', privacy),
            (number + '-unsafe-TypeError-selector-trace', native,
             br'public function format(#[\SensitiveParameter] ' + number.encode() + b'Format $format',
             b'public function format(' + number.encode() + b'Format $format', privacy),
            (number + '-unsafe-TypeError-factory-trace', exception,
             br'public static function invalidComponent(#[\SensitiveParameter] string $value)',
             b'public static function invalidComponent(string $value)', privacy),
            (number + '-unsafe-fixed-message', exception,
             b"'CRA " + number.upper().encode() + b" has an invalid format: use ASCII digits without internal separators.'",
             b"'CRA " + number.upper().encode() + b" has an invalid format: use ASCII digits without internal separators.'.$value", privacy),
            (number + '-invented-checksum-corroboration', native, b'corroboration(): array\n    {\n        return [];',
             b'corroboration(): array\n    {\n        return [Corroboration::Checksum];', capability),
        ])
    originals = {p: (tree / p).read_bytes() for p in paths}
    control, all_names = run('control')
    results = []
    for label, relative, before, after, selection in faults:
        original = originals[relative]
        require(original.count(before) == 1, label + ': source anchor is not unique')
        changed = original.replace(before, after, 1)
        require(changed != original, label + ': source fault was not applied')
        target = tree / relative
        expected = sorted(name for name in all_names if selection in name)
        require(expected, label + ': selected assertions are absent')
        try:
            target.write_bytes(changed)
            require(target.read_bytes() == changed, label + ': applied bytes differ')
            require(subprocess.run([str(php), '-l', str(target)], capture_output=True).returncode == 0,
                    label + ': syntax errors are not behavioral RED')
            failed, _ = run(label + '-red', selection, red=True, expected_names=expected)
        finally:
            target.write_bytes(original)
        require(target.read_bytes() == original, label + ': restoration differs')
        restored, _ = run(label + '-restored', expected_names=all_names)
        require(restored == control, label + ': the restored run differs from the control run: ' + repr(restored))
        row = dict(fault=label, file=relative, applied_sha256=hashlib.sha256(changed).hexdigest(),
                   restored_sha256=hashlib.sha256(original).hexdigest(), applied_readback=True,
                   restored_exactly=True, failed=failed, restored=restored)
        results.append(row)
        print(json.dumps(row), flush=True)
    require(all((tree / p).read_bytes() == data for p, data in originals.items()), 'Final source differs')
    (out / 'results.json').write_text(json.dumps(dict(php=str(php), own_source_paths=own,
                                                   control=control, faults=results), indent=2) + '\n')


if __name__ == '__main__':
    main()
