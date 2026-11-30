#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove Canadian lexical assertions against physical, read-back source faults.

Use an external output directory and a PHP-compatible vendor. The sources and
fixture are physical copies. Every credited RED is an assertion failure with
zero errors/skips and the exact selected population; restoration is byte-exact
and reruns the complete independent suite. No authority endpoint is contacted.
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


def digest(value):
    return hashlib.sha256(value).hexdigest()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('output', type=Path)
    parser.add_argument('--php', default='php8.5')
    parser.add_argument('--vendor', type=Path)
    parser.add_argument('--source', type=Path, default=Path(__file__).resolve().parents[3])
    parser.add_argument('--only', action='append')
    args = parser.parse_args()
    repo = args.source.resolve()
    out = args.output.resolve()
    require(out != repo and repo not in out.parents, 'Output must be outside the source tree')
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
    paths = ['src/CA/BusinessNumber.php', 'src/CA/GstHst.php', 'src/CA/Itn.php',
             'src/CA/TrustAccountNumber.php', 'src/CA/Ttn.php',
             'src/Integration/IdentifierCodec.php', 'src/Integration/IdentifierPresenter.php',
             'resources/registry/faker-quality.generated.json',
             'tests/Faker/CaLexical/expected.generated.json']
    classes = ['Stdnum\\CA\\BusinessNumber', 'Stdnum\\CA\\GstHst', 'Stdnum\\CA\\Itn',
               'Stdnum\\CA\\TrustAccountNumber', 'Stdnum\\CA\\Ttn',
               'Stdnum\\Integration\\IdentifierCodec', 'Stdnum\\Integration\\IdentifierPresenter']
    probe = ('require "vendor/autoload.php"; echo json_encode(array_map('
             'fn($c)=>(new ReflectionClass($c))->getFileName(),' + repr(classes) + '));')
    child = subprocess.run([str(php), '-r', probe], cwd=tree, env=env, capture_output=True, text=True)
    require(child.returncode == 0, 'Own-source probe failed: ' + child.stderr)
    own = json.loads(child.stdout)
    require(own == [str(tree / p) for p in paths[:7]], 'Faults must execute own physical source paths')
    originals = {p: (tree / p).read_bytes() for p in paths}

    def run(label, selection=None, red=False, expected_names=None, expected_assertions=None):
        junit = out / (label + '.xml')
        command = [str(php), 'vendor/bin/pest', 'tests/Faker/CaLexical/FakerTest.php',
                   '--parallel', '--processes=28', '--compact', '--log-junit=' + str(junit)]
        if selection:
            command.append('--filter=' + selection)
        with (out / (label + '.log')).open('wb') as log:
            process = subprocess.run(command, cwd=tree, env=env, stdout=log,
                                     stderr=subprocess.STDOUT, timeout=180)
        require(junit.is_file(), label + ': missing completed JUnit')
        cases = ET.parse(junit).getroot().findall('.//testcase')
        names = sorted(case.get('name') for case in cases)
        counts = dict(tests=len(cases), assertions=sum(int(c.get('assertions', 0)) for c in cases),
                      failures=sum(len(c.findall('failure')) for c in cases),
                      errors=sum(len(c.findall('error')) for c in cases),
                      skipped=sum(len(c.findall('skipped')) for c in cases))
        require(counts['tests'] > 0 and counts['assertions'] > 0, label + ': empty population')
        require(counts['errors'] == counts['skipped'] == 0,
                label + ': errors/skips do not discriminate behavior: ' + repr(counts))
        require(all(f.get('type') in ['PHPUnit\\Framework\\ExpectationFailedException',
                                       'PHPUnit\\Framework\\AssertionFailedError']
                    for c in cases for f in c.findall('failure')), label + ': non-assertion failure')
        if expected_names is not None:
            require(names == expected_names, label + ': missing, added or truncated tests')
        if red:
            require(process.returncode != 0 and counts['failures'] > 0, label + ': defect escaped')
        else:
            require(process.returncode == 0 and counts['failures'] == 0 and counts['tests'] == 45,
                    label + ': incomplete GREEN: ' + repr(counts))
            if expected_assertions is not None:
                require(counts['assertions'] == expected_assertions, label + ': changed GREEN assertions')
        return dict(exit=process.returncode, command=command, **counts), names

    bn, gst, itn, trust, ttn, codec, presenter, quality, fixture = paths
    seed_test = 'matches independent integer arithmetic'
    rng_test = 'preserves exact lexical global MT state'
    clock_test = 'ignores omitted null ordinary and extreme clocks'
    selected_test = 'keeps generated lexical objects selected and masked'
    metadata_test = 'retains explicit lexical quality'
    faults = [
        ('changed-ITN-prefix', itn, b"'0'.[8, 9]", b"'0'.[8, 7]", seed_test),
        ('changed-TTN-prefix', ttn, b"'0'.[1, 3]", b"'0'.[1, 2]", seed_test),
        ('wrong-BN-grammar-width', bn, b"sprintf('%09d'", b"sprintf('%010d'", seed_test),
        ('wrong-trust-grammar-width', trust, b"sprintf('%08d'", b"sprintf('%07d'", seed_test),
        ('changed-GST-program', gst, b"->compact().'RT0001'", b"->compact().'RP0001'", seed_test),
        ('invented-BN-checksum', bn, b'            $this->value = $normalized;',
         b'            if (! \\Stdnum\\Algorithm\\Luhn::isValid($normalized)) { throw InvalidBusinessNumberException::invalidFormat($normalized); }\n'
         b'            $this->value = $normalized;', 'preserves lexical parser endpoints'),
        ('damaged-seed-determinism', bn, b'Fake::rng($seed)', b'Fake::rng(null)', seed_test),
        ('extra-local-RNG-draw', itn, b'        $rng = Fake::rng($seed);',
         b'        $rng = Fake::rng($seed);\n        $rng->nextInt(0, 1);', seed_test),
        ('extra-global-RNG-draw', bn, b"        return new static(sprintf('%09d'",
         b"        mt_rand();\n\n        return new static(sprintf('%09d'", rng_test),
        ('clock-dependent-Faker', bn, b"        return new static(sprintf('%09d'",
         b"        if ($now !== null) { $now->format('Y'); }\n\n        return new static(sprintf('%09d'", clock_test),
        ('wrong-Fakeable-capability', bn, b'implements Detectable, Fakeable, Formattable',
         b'implements Detectable, Formattable', 'declares a minimal typed lexical Faker'),
        ('wrong-selected-native-object', codec,
         b"                throw new InputTypeException($registered ? 'wrong_identifier_type' : 'invalid_type');",
         b'                return $value;', selected_test),
        ('ignored-explicit-mask', presenter, b"if ($representation === 'canonical')",
         b"if ($representation === 'canonical' || $representation === 'masked')", selected_test),
        ('leaked-seed-argument', bn,
         br'public static function fake(#[\SensitiveParameter] ?int $seed',
         b'public static function fake(?int $seed', 'protects actual lexical Faker typed failures'),
    ]
    control, all_names = run('control')
    results = []

    def execute(label, relative, changed, selection):
        original = originals[relative]
        require(changed != original, label + ': mutation not applied')
        expected = sorted(name for name in all_names if selection in name)
        require(expected, label + ': no selected assertions')
        path = tree / relative
        try:
            path.write_bytes(changed)
            require(path.read_bytes() == changed, label + ': applied bytes not read back')
            if path.suffix == '.php':
                require(subprocess.run([str(php), '-l', str(path)], capture_output=True).returncode == 0,
                        label + ': syntax error is not behavioral discrimination')
            red, _ = run(label + '-red', selection, red=True, expected_names=expected)
        finally:
            path.write_bytes(original)
        require(path.read_bytes() == original, label + ': restoration differs')
        restored, _ = run(label + '-restored', expected_names=all_names,
                          expected_assertions=control['assertions'])
        result = dict(fault=label, file=relative, original_sha256=digest(original),
                      applied_sha256=digest(changed), applied_readback=True,
                      restored_exactly=True, red=red, restored=restored)
        results.append(result)
        print(label, red['failures'], 'positive assertion failures; exact-restored GREEN', flush=True)

    for label, relative, before, after, selection in faults:
        if args.only and label not in args.only:
            continue
        original = originals[relative]
        require(original.count(before) == 1, label + ': source fault anchor is not unique')
        execute(label, relative, original.replace(before, after, 1), selection)
    for label in ['incorrect-quality-classification', 'missing-quality-metadata-row', 'stale-generated-artifact']:
        if args.only and label not in args.only:
            continue
        if label == 'stale-generated-artifact':
            data = json.loads(originals[fixture])
            require(data['rows'][42][0] == 42, 'Fixture target seed changed')
            data['rows'][42][1] = '000000001'
            changed = (json.dumps(data, indent=2) + '\n').encode()
            execute(label, fixture, changed, seed_test)
        else:
            data = json.loads(originals[quality])
            rows = [r for r in data['rows'] if r['id'] == 'ca.business_number']
            require(len(rows) == 1, 'BN metadata target is not exactly one row')
            if label == 'incorrect-quality-classification':
                rows[0]['quality_levels'] = ['CONTROL_CONSTRAINED']
            else:
                data['rows'].remove(rows[0])
            changed = (json.dumps(data, indent=2) + '\n').encode()
            execute(label, quality, changed, metadata_test)
    require(len(results) == (len(args.only) if args.only else 17), 'Incomplete physical campaign')
    require(all((tree / p).read_bytes() == data for p, data in originals.items()), 'Final bytes differ')
    (out / 'results.json').write_text(json.dumps(dict(php=str(php), own_source_paths=own,
                                                   control=control, faults=results), indent=2) + '\n')


if __name__ == '__main__':
    main()
