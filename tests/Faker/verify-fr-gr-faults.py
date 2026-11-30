#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove bounded FR/GR Faker instruments with physical, restored source faults.

No authority endpoint is queried. Select a compatible physical vendor and an
external fresh output path. Credited RED requires positive assertion failures,
zero errors/skips and every expected selected test. Each defect is read back,
syntax checked, restored exactly, and followed by the entire 33-test GREEN.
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
    parser.add_argument('--source', type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument('--only', action='append')
    args = parser.parse_args()
    repo, out = args.source.resolve(), args.output.resolve()
    require(out != repo and repo not in out.parents, 'Output must be outside source')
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
    env = dict(os.environ, PATH=str(runtime) + os.pathsep + os.environ['PATH'])
    tests = ['tests/FR/Vat/FakerTest.php', 'tests/GR/Vat/FakerTest.php',
             'tests/Faker/FrGrEuVatFakerTest.php']
    config = (tree / 'phpunit.xml').read_text()
    require(config.count('<directory>tests</directory>') == 1, 'Suite anchor must be unique')
    config = config.replace('<directory>tests</directory>',
                            '\n'.join('<file>' + path + '</file>' for path in tests))
    configuration = tree / 'phpunit-fr-gr.xml'
    configuration.write_text(config)
    paths = ['src/FR/Vat.php', 'src/GR/Vat.php', 'src/FR/Internal/VatFaker.php',
             'src/GR/Internal/VatFaker.php', 'src/EU/Vat.php',
             'resources/registry/faker-quality.generated.json',
             'tests/FR/Vat/faker-vectors.generated.json',
             'tests/GR/Vat/faker-expectations.generated.json']
    classes = ['Stdnum\\FR\\Vat', 'Stdnum\\GR\\Vat', 'Stdnum\\FR\\Internal\\VatFaker',
               'Stdnum\\GR\\Internal\\VatFaker', 'Stdnum\\EU\\Vat']
    probe = ('require "vendor/autoload.php"; echo json_encode(array_map('
             'fn($c)=>(new ReflectionClass($c))->getFileName(),' + repr(classes) + '));')
    identity = subprocess.run([str(php), '-r', probe], cwd=tree, env=env,
                              capture_output=True, text=True)
    require(identity.returncode == 0, 'Own source probe failed: ' + identity.stderr)
    own = json.loads(identity.stdout)
    require(own == [str(tree / path) for path in paths[:5]], 'Must execute own physical sources')
    originals = {p: (tree / p).read_bytes() for p in paths}

    def run(label, selection=None, red=False, expected_names=None, expected_assertions=None):
        junit = out / (label + '.xml')
        command = [str(php), 'vendor/bin/pest', '--configuration=' + str(configuration),
                   '--parallel', '--processes=28', '--compact', '--log-junit=' + str(junit)]
        if selection:
            command.append('--filter=' + selection)
        with (out / (label + '.log')).open('wb') as log:
            result = subprocess.run(command, cwd=tree, env=env, stdout=log,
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
                label + ': bootstrap/errors/skips do not prove behavior: ' + repr(counts))
        require(all(f.get('type') in ['PHPUnit\\Framework\\ExpectationFailedException',
                                     'PHPUnit\\Framework\\AssertionFailedError']
                    for c in cases for f in c.findall('failure')), label + ': non-assertion failure')
        if expected_names is not None:
            require(names == expected_names, label + ': missing, additional or truncated tests')
        if red:
            require(result.returncode != 0 and counts['failures'] > 0, label + ': defect escaped')
        else:
            require(result.returncode == 0 and counts['failures'] == 0 and counts['tests'] == 33,
                    label + ': incomplete GREEN: ' + repr(counts))
            if expected_assertions is not None:
                require(counts['assertions'] == expected_assertions, label + ': changed GREEN assertions')
        return dict(exit=result.returncode, command=command, **counts), names

    fr, gr, fr_helper, gr_helper, eu, quality, fr_fixture, gr_fixture = paths
    fr_seed = 'matches independent French forward arithmetic'
    gr_seed = 'matches independent Greek prefix tail and control arithmetic'
    eu_activation = 'activates exactly the French and Greek national delegation paths'
    eu_rng = 'adds no dispatcher draw'
    control, all_names = run('control')
    results = []

    def replace(relative, before, after):
        original = originals[relative]
        require(original.count(before) == 1, relative + ': source fault anchor is not unique')
        return original.replace(before, after, 1)

    def execute(label, changes, selection):
        expected = sorted(n for n in all_names if selection in n)
        require(expected, label + ': no selected assertions')
        receipt = []
        for relative, changed in changes.items():
            require(changed != originals[relative], label + ': fault not applied')
        try:
            for relative, changed in changes.items():
                path = tree / relative
                path.write_bytes(changed)
                require(path.read_bytes() == changed, label + ': applied bytes not read back')
                if path.suffix == '.php':
                    require(subprocess.run([str(php), '-l', str(path)], capture_output=True).returncode == 0,
                            label + ': syntax error is not behavioral discrimination')
                receipt.append(dict(path=relative, original_sha256=digest(originals[relative]),
                                    applied_sha256=digest(changed), applied_readback=True))
            red, _ = run(label + '-red', selection, red=True, expected_names=expected)
        finally:
            for relative in changes:
                (tree / relative).write_bytes(originals[relative])
        require(all((tree / p).read_bytes() == originals[p] for p in changes), label + ': restore differs')
        restored, _ = run(label + '-restored', expected_names=all_names,
                          expected_assertions=control['assertions'])
        results.append(dict(fault=label, changes=receipt, restored_exactly=True, red=red, restored=restored))
        print(label, red['failures'], 'positive assertion failures; exact-restored GREEN', flush=True)

    # These mutations test constructor closure and independent arithmetic separately.
    faults = [
        ('FR-wrong-numeric-key-offset', fr_helper, b'(12 + 3 *', b'(13 + 3 *', fr_seed),
        ('FR-wrong-numeric-key-factor', fr_helper, b'(12 + 3 *', b'(12 + 4 *', fr_seed),
        ('FR-unpadded-numeric-key', fr_helper, b"sprintf('%02d', $key)", b"sprintf('%d', $key)", fr_seed),
        ('FR-wrong-SIREN-Luhn-control', fr_helper, b'$body.Luhn::checkDigit($body)', b"$body.'0'", fr_seed),
        ('FR-outside-nonzero-leading-subset', fr_helper, b'nextInt(10_000_000, 99_999_999)', b'nextInt(0, 99_999_999)', fr_seed),
        ('GR-wrong-entity-series', gr_helper, b'nextInt(7, 9)', b'nextInt(6, 8)', gr_seed),
        ('GR-lost-tail-zero-width', gr_helper, b"sprintf('%07d'", b"sprintf('%d'", gr_seed),
        ('GR-wrong-weight-recurrence', gr_helper, b'$sum = 2 *', b'$sum = 3 *', gr_seed),
        ('GR-missing-eighth-body-contribution', gr_helper, b'$index < 8', b'$index < 7', gr_seed),
        ('GR-wrong-modulus', gr_helper, b'$sum % 11 % 10', b'$sum % 7 % 10', gr_seed),
        ('GR-missing-ten-to-zero-residue-map', gr_helper, b'$sum % 11 % 10', b'$sum % 11', gr_seed),
        ('GR-extra-local-draw', gr_helper, b'        $body = ', b'        $rng->nextInt(0, 1);\n        $body = ', gr_seed),
        ('FR-damaged-seed-forwarding', fr, b'VatFaker::build(Fake::rng($seed))', b'VatFaker::build(Fake::rng(null))', fr_seed),
        ('GR-damaged-seed-forwarding', gr, b'VatFaker::build(Fake::rng($seed))', b'VatFaker::build(Fake::rng(null))', gr_seed),
        ('FR-extra-global-RNG-draw', fr, b'        return new static(VatFaker::build', b'        mt_rand();\n        return new static(VatFaker::build', 'preserves exact French global MT effects'),
        ('GR-extra-global-RNG-draw', gr, b'        return new static(VatFaker::build', b'        mt_rand();\n        return new static(VatFaker::build', 'preserves exact global MT effects'),
        ('FR-inspected-ignored-clock', fr, b'        return new static(VatFaker::build', b"        $now?->format('Y');\n        return new static(VatFaker::build", 'ignores supplied null omitted ordinary and extreme French clocks'),
        ('GR-inspected-ignored-clock', gr, b'        return new static(VatFaker::build', b"        $now?->format('Y');\n        return new static(VatFaker::build", 'ignores every supplied Greek clock'),
        ('FR-leaked-seed-trace', fr, br'public static function fake(#[\SensitiveParameter] ?int $seed', b'public static function fake(?int $seed', 'protects French typed Faker argument traces'),
        ('GR-leaked-seed-trace', gr, br'public static function fake(#[\SensitiveParameter] ?int $seed', b'public static function fake(?int $seed', 'protects actual Greek Faker TypeError arguments'),
        ('EU-refused-new-FR-delegate', eu, b"        $resolved = self::countryFor($country ?? 'DE');", b"        if (strtoupper($country ?? '') === 'FR') { throw new InvalidArgumentException('Faulted FR delegation.'); }\n        $resolved = self::countryFor($country ?? 'DE');", eu_activation),
        ('EU-refused-new-GR-EL-delegate', eu, b"        $resolved = self::countryFor($country ?? 'DE');", b"        if (in_array(strtoupper($country ?? ''), ['GR', 'EL'], true)) { throw new InvalidArgumentException('Faulted GR delegation.'); }\n        $resolved = self::countryFor($country ?? 'DE');", eu_activation),
        ('EU-extra-global-RNG-draw', eu, b"        $resolved = self::countryFor($country ?? 'DE');", b"        mt_rand();\n        $resolved = self::countryFor($country ?? 'DE');", eu_rng),
        ('EU-wrong-Greek-canonical-prefix', eu, b"return $prefix === 'GR' ? 'EL' : $prefix;", b'return $prefix;', eu_activation),
    ]
    for label, relative, before, after, selection in faults:
        if args.only and label not in args.only:
            continue
        execute(label, {relative: replace(relative, before, after)}, selection)

    # Coupled validator/generator faults defeat parse-closure-only checks. These
    # independent expected controls still have to reject the common wrong equation.
    coupled = [
        ('FR-coupled-wrong-control', {
            fr_helper: replace(fr_helper, b'(12 + 3 *', b'(13 + 3 *'),
            fr: replace(fr, b"modDecimalString($siren.'12', 97)", b"modDecimalString($siren.'13', 97)")}, fr_seed),
        ('GR-coupled-wrong-control', {
            gr_helper: replace(gr_helper, b'$sum % 11 % 10', b'$sum % 7 % 10'),
            gr: replace(gr, b'self::WEIGHTS) % 11 % 10', b'self::WEIGHTS) % 7 % 10')}, gr_seed),
    ]
    for label, changes, selection in coupled:
        if not args.only or label in args.only:
            execute(label, changes, selection)

    for country, identifier, fixture, selection in [('FR', 'fr.vat', fr_fixture, fr_seed),
                                                      ('GR', 'gr.vat', gr_fixture, gr_seed)]:
        for suffix in ['wrong-quality', 'promoted-control-grade', 'corrupted-seed-fixture']:
            label = country + '-' + suffix
            if args.only and label not in args.only:
                continue
            if suffix == 'corrupted-seed-fixture':
                data = json.loads(originals[fixture])
                require(data['rows'][42][0] == 42, 'Fixture seed42 target changed')
                data['rows'][42][1] = '00000000000' if country == 'FR' else '000000000'
                execute(label, {fixture: (json.dumps(data, indent=2) + '\n').encode()}, selection)
            else:
                data = json.loads(originals[quality])
                rows = [r for r in data['rows'] if r['id'] == identifier]
                require(len(rows) == 1, 'Metadata target must be exactly one row')
                if suffix == 'wrong-quality':
                    rows[0]['quality_levels'] = ['LEXICAL_ONLY']
                else:
                    for rule in rows[0]['control_rules']:
                        rule['evidence_grade'] = 'SOURCED'
                metadata_selection = 'records French source constraints' if country == 'FR' else 'reports sourced Greek prefix construction'
                execute(label, {quality: (json.dumps(data, indent=4) + '\n').encode()}, metadata_selection)
    require(len(results) == (len(args.only) if args.only else 32), 'Incomplete physical campaign')
    require(all((tree / p).read_bytes() == data for p, data in originals.items()), 'Final bytes differ')
    (out / 'results.json').write_text(json.dumps(dict(php=str(php), own_source_paths=own,
                                                   control=control, faults=results), indent=2) + '\n')


if __name__ == '__main__':
    main()
