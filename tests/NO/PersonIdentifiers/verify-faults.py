#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove Norwegian native/Faker assertions in disposable physical source copies.

All faults are read back, must cause positive assertion failures without errors or
skips, restore exact source bytes and pass the complete2405-test native population.
No full mutation campaign or mutation score is produced.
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
        raise RuntimeError(message)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('output', type=Path)
    parser.add_argument('--php', default=shutil.which('php8.4') or 'php')
    parser.add_argument('--vendor', type=Path)
    args = parser.parse_args()
    repo = Path(__file__).resolve().parents[3]
    out = args.output.resolve()
    require(out != repo and repo not in out.parents, 'Output must be outside the repository')
    out.mkdir(parents=True, exist_ok=False)
    tree = out / 'physical'
    shutil.copytree(repo, tree, ignore=shutil.ignore_patterns('.git', 'vendor', 'build', 'var', '.phpunit.cache', '.pest', '__pycache__'))
    shutil.copytree((args.vendor or repo / 'vendor').resolve(), tree / 'vendor', symlinks=False, copy_function=os.link)
    env = os.environ.copy()
    runtime = out / 'runtime'
    runtime.mkdir()
    php = Path(shutil.which(args.php) or args.php).resolve()
    (runtime / 'php').symlink_to(php)
    env['PATH'] = str(runtime) + os.pathsep + env['PATH']
    paths = ['src/NO/Fodselsnummer.php', 'src/NO/DNummer.php', 'src/NO/InvalidFodselsnummerException.php', 'src/NO/Internal/PersonalNumberChecksum.php', 'src/NO/Internal/PersonalNumberComponents.php', 'src/NO/Internal/PersonalNumberFaker.php']
    classes = ['Stdnum\\NO\\Fodselsnummer', 'Stdnum\\NO\\DNummer', 'Stdnum\\NO\\InvalidFodselsnummerException', 'Stdnum\\NO\\Internal\\PersonalNumberChecksum', 'Stdnum\\NO\\Internal\\PersonalNumberComponents', 'Stdnum\\NO\\Internal\\PersonalNumberFaker']
    php_code = 'require "vendor/autoload.php"; echo json_encode(array_map(fn($c)=>(new ReflectionClass($c))->getFileName(),' + repr(classes) + '));'
    # PHP accepts the ordinary single-quoted class strings emitted by repr here.
    own = json.loads(subprocess.check_output([str(php), '-r', php_code], cwd=tree, env=env, text=True))
    require(own == [str(tree / path) for path in paths], 'Each fault arm must load its own physical source')

    def run(label, *, red=False, selection=None, expected_names=None):
        junit = out / (label + '.xml')
        command = [str(php), 'vendor/bin/pest', 'tests/NO/PersonIdentifiers', '--parallel', '--processes=28', '--compact', '--log-junit=' + str(junit)]
        if selection:
            command.append('--filter=' + selection)
        with (out / (label + '.log')).open('wb') as log:
            child = subprocess.run(command, cwd=tree, env=env, stdout=log, stderr=subprocess.STDOUT)
        require(junit.is_file(), label + ': complete JUnit output required')
        cases = ET.parse(junit).getroot().findall('.//testcase')
        names = sorted(case.get('name') for case in cases)
        counts = dict(tests=len(cases), assertions=sum(int(case.get('assertions', 0)) for case in cases), failures=sum(len(case.findall('failure')) for case in cases), errors=sum(len(case.findall('error')) for case in cases), skipped=sum(len(case.findall('skipped')) for case in cases))
        require(counts['tests'] > 0 and counts['assertions'] > 0, label + ': empty test population')
        require(counts['errors'] == counts['skipped'] == 0, label + ': bootstrap/error/skip is not behavioral discrimination ' + repr(counts))
        if selection is None:
            require(counts['tests'] == 2405, label + ': incomplete native population ' + repr(counts))
        if expected_names is not None:
            require(names == expected_names, label + ': changed/truncated test population')
        if red:
            require(child.returncode != 0 and counts['failures'] > 0, label + ': source fault did not discriminate')
        else:
            require(child.returncode == 0 and counts['failures'] == 0 and counts['assertions'] == 67849, label + ': complete restored population failed ' + repr(counts))
        return dict(exit=child.returncode, **counts), names

    fnr, dnr, exception, checksum, components, faker = paths
    vectors = 'applies the frozen source outcomes'
    first = 'enumerates decimal first controls'
    second = 'calculates the definite second control'
    contract = 'declares separate readonly Norwegian person types'
    canonical = 'keeps the two native markers separate'
    boundary = 'pins ASCII lexical width component checksum'
    faults = [
        ('wrong-k1-weights', checksum, b'[3, 7, 6, 1, 8, 9, 4, 5, 2]', b'[2, 5, 4, 9, 8, 1, 6, 7, 3]', first),
        ('wrong-k2-weights', checksum, b'[5, 4, 3, 2, 7, 6, 5, 4, 3, 2]', b'[2, 3, 4, 5, 6, 7, 2, 3, 4, 5]', second),
        ('swapped-control-positions', checksum, b'return in_array((int) $value[9], self::firstControls(substr($value, 0, 9), $checksumPolicy), true)\n            && self::secondControl(substr($value, 0, 10)) === (int) $value[10];', b'return in_array((int) $value[10], self::firstControls(substr($value, 0, 9), $checksumPolicy), true)\n            && self::secondControl(substr($value, 0, 9).$value[10]) === (int) $value[9];', vectors),
        ('first-zero-not-normalized', checksum, b'if ($control > 10)', b'if ($control > 11)', first),
        ('second-zero-refused', checksum, b'0 => 0,', b'0 => null,', second),
        ('unusable-first-ten-accepted', checksum, b'if ($control !== 10)', b'if (true)', first),
        ('unusable-second-ten-accepted', checksum, b'1 => null,', b'1 => 0,', second),
        ('drop-fourth-expanded-variant', checksum, b'PersonalChecksumPolicy::Legacy ? 11 : 14', b'PersonalChecksumPolicy::Legacy ? 11 : 13', first),
        ('old-only-default-equation', checksum, b'PersonalChecksumPolicy::Legacy ? 11 : 14', b'PersonalChecksumPolicy::Legacy ? 11 : 11', first),
        ('policy-inferred-from-year-digits', checksum, b'return in_array((int) $value[9]', b'$checksumPolicy = (int) substr($value, 4, 2) < 32 ? PersonalChecksumPolicy::Legacy : $checksumPolicy;\n        return in_array((int) $value[9]', vectors),
        ('second-ignores-chosen-first', checksum, b'Weighted::sum($firstTen, self::SECOND_WEIGHTS)', b"Weighted::sum(substr($firstTen, 0, 9).'0', self::SECOND_WEIGHTS)", second),
        ('reject-expanded-D-individual-series', components, b'return checkdate($month, $day, $projectedYear);', b'return ! ($dNumber && (int) substr($value, 4, 2) >= 40 && (int) substr($value, 6, 3) >= 600) && checkdate($month, $day, $projectedYear);', vectors),
        ('wrong-D-day-transformation', components, b'($dNumber ? 40 : 0)', b'($dNumber ? 4 : 0)', vectors),
        ('synthetic-month-silently-decoded', components, b'$month = (int) substr($value, 2, 2);', b'$month = (int) substr($value, 2, 2); if ($month >= 81) { $month -= 80; }', vectors),
        ('false-gender-getter', fnr, b'public function value(): string', b"public function getGender(): string { return 'male'; }\n\n    public function value(): string", contract),
        ('false-century-getter', dnr, b'public function value(): string', b'public function getBirthCentury(): int { return 1900; }\n\n    public function value(): string', contract),
        ('leading-zero-lost', fnr, b'$this->value = $value;', b'$this->value = (string) (int) $value;', canonical),
        ('D-canonicalized-to-ordinary-day', dnr, b'$this->value = $value;', b"$this->value = sprintf('%02d', (int) substr($value, 0, 2) - 40).substr($value, 2);", canonical),
        ('wrong-checksum-reason', fnr, b'throw InvalidFodselsnummerException::invalidChecksum($value);', b'throw InvalidFodselsnummerException::invalidComponent($value);', boundary),
        ('original-bound-bypassed', fnr, b'if (InputBound::exceeds($value))', b'if (false && InputBound::exceeds($value))', boundary),
        ('native-mask-raw-leak', fnr, b'Mask::window($this->value, 1, 9)', b'$this->value', canonical),
        ('Faker-seed-altered', fnr, b'Fake::rng($seed)', b'Fake::rng($seed === null ? null : ($seed ^ 1))', 'constructs two thousand deterministic source-qualified'),
        ('Faker-extra-global-RNG-draw', fnr, b'return new static(PersonalNumberFaker::build', b'mt_rand();\n        return new static(PersonalNumberFaker::build', 'preserves exact global RNG effects'),
        ('Faker-clock-inspected', fnr, b'return new static(PersonalNumberFaker::build', b'$now?->format("Y");\n        return new static(PersonalNumberFaker::build', 'ignores all supplied clocks'),
        ('native-input-unprotected', fnr, br'#[\SensitiveParameter] string $value,', b'string $value,', 'protects every native input entry point'),
        ('wrong-typed-format-selector-unprotected', fnr, br'public function format(#[\SensitiveParameter] FodselsnummerFormat $format', b'public function format(FodselsnummerFormat $format', 'redacts a personal-number object passed to every Norwegian native and helper selector'),
        ('helper-input-unprotected', checksum, br'public static function secondControl(#[\SensitiveParameter] string $firstTen)', b'public static function secondControl(string $firstTen)', 'protects every Norwegian internal identifier'),
        ('unsafe-diagnostic-message', exception, b"'Norwegian national identity number has invalid control digits under the selected checksum policy.'", b"'Norwegian national identity number has invalid control digits under the selected checksum policy.'.$value", boundary),
    ]
    originals = {path: (tree / path).read_bytes() for path in paths}
    control, names = run('control')
    results = []
    for label, relative, before, after, selection in faults:
        original = originals[relative]
        occurrence_count = original.count(before)
        require(occurrence_count == (5 if label == 'native-input-unprotected' else 1), label + ': exact source anchor changed')
        expected_names = sorted(name for name in names if selection in name)
        require(expected_names, label + ': selected frozen/source-derived tests absent')
        changed = original.replace(before, after)
        require(changed != original, label + ': no source change')
        target = tree / relative
        try:
            target.write_bytes(changed)
            require(target.read_bytes() == changed, label + ': applied bytes differ on readback')
            require(subprocess.run([str(php), '-l', str(target)], capture_output=True).returncode == 0, label + ': invalid syntax is not a source fault test')
            failed, _ = run(label + '-red', red=True, selection=selection, expected_names=expected_names)
        finally:
            target.write_bytes(original)
        require(target.read_bytes() == original, label + ': restoration differs')
        restored, _ = run(label + '-restored', expected_names=names)
        row = {'fault': label, 'file': relative, 'applied_sha256': hashlib.sha256(changed).hexdigest(), 'restored_sha256': hashlib.sha256(original).hexdigest(), 'applied_readback': True, 'restored_exactly': True, 'failed': failed, 'restored': restored}
        results.append(row)
        print(json.dumps(row), flush=True)
    require(all((tree / path).read_bytes() == original for path, original in originals.items()), 'Final physical source restoration differs')
    (out / 'results.json').write_text(json.dumps({'php': str(php), 'own_source_paths': own, 'control': control, 'faults': results}, indent=2) + '\n')


if __name__ == '__main__':
    main()
