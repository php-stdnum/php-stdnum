#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove exact Faker RNG, supplied-clock and typed reasons with source faults.

python3 tests/Differential/CommonSet/verify-faker-observations.py \
    --base=/path/to/baseline --out=/tmp/faker-observation-controls
The selected 107 generators and all 245,637 case keys execute in every arm. Only
this physical copy is damaged; source readback, direct runtime controls, exact
restoration and restored observations are mandatory. No live service is used.
"""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--base', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', default='php8.4')
    parser.add_argument('--producer', type=Path,
                        help='Optional historical producer for reproducing a failing observation schema.')
    parser.add_argument('--head', type=Path,
                        help='Expanded physical tree for proving actual full-registry Faker context.')
    args = parser.parse_args()
    php = shutil.which(args.php)
    if php is None:
        raise RuntimeError('Requested PHP binary is unavailable: ' + args.php)
    script = Path(__file__).resolve().parent
    producer = args.producer.resolve() if args.producer else script / 'faker-arm.php'
    repo = script.parents[2]
    output = args.out.resolve()
    if output.exists() or output == repo or repo in output.parents:
        raise RuntimeError('Use a fresh output directory outside the repository.')
    output.mkdir(parents=True)
    tree = output / 'physical-original'
    shutil.copytree(args.base.resolve(), tree)
    if any(path.is_symlink() for path in (tree / 'src').rglob('*')):
        raise RuntimeError('The source control must be physical.')
    query = r'''require 'vendor/autoload.php'; $classes=[];$fakers=[];
foreach(Stdnum\Registry\Registry::all() as $entry){$classes[]=$entry['class'];
if(is_a($entry['class'],Stdnum\Contract\Fakeable::class,true))$fakers[]=$entry['class'];}
sort($classes);sort($fakers);echo json_encode([$classes,$fakers],JSON_THROW_ON_ERROR);'''
    common, fakers = json.loads(subprocess.check_output([php, '-r', query], cwd=tree))
    selection = json.loads((script / 'original-population.json').read_bytes())
    common = [value for value in common if value in selection['classes']]
    fakers = [value for value in fakers if value in selection['fakers']]
    if common != selection['classes'] or fakers != selection['fakers']:
        raise RuntimeError('The control requires the complete 111-class and 107-generator fixture selection.')
    common_file, population = output / 'common.json', output / 'fakers.json'
    common_file.write_text(json.dumps(common) + '\n')
    population.write_text(json.dumps(fakers) + '\n')
    environment = os.environ.copy()
    environment['STDNUM_COMMON_CLASSES'] = str(common_file)

    def arm(label):
        rows_path = output / (label + '.jsonl')
        child = subprocess.run([php, str(producer), str(tree),
                                str(population), str(rows_path)], env=environment, capture_output=True)
        (output / (label + '.stderr')).write_bytes(child.stderr)
        (output / (label + '-paths.json')).write_bytes(child.stdout)
        if child.returncode or child.stderr:
            raise RuntimeError('Faker observation child failed: ' + label)
        paths = json.loads(child.stdout)
        data = [json.loads(row) for row in rows_path.read_bytes().splitlines()]
        keys = [tuple(row[:2]) for row in data]
        if len(data) != 245637 or len(set(keys)) != len(data) or set(paths) != set(fakers):
            raise RuntimeError('The actual Faker observation population is incomplete.')
        if any(not Path(row['path']).resolve().is_relative_to(tree / 'src') for row in paths.values()):
            raise RuntimeError('The observation child loaded another source tree.')
        if any(sum(klass == value and case.startswith('seed:') for klass, case in keys) != 2000 for value in fakers):
            raise RuntimeError('An original Faker lost a seed case.')
        return {tuple(row[:2]): row[2] for row in data}, paths

    def direct_rng():
        code = r'''require 'vendor/autoload.php';mt_srand(1453);
$v=Stdnum\AT\Vat::fake(now:new DateTimeImmutable('2026-06-15',new DateTimeZone('UTC')));
echo json_encode([$v->value(),mt_rand()],JSON_THROW_ON_ERROR);'''
        return json.loads(subprocess.check_output([php, '-r', code], cwd=tree))

    def direct_clock():
        code = r'''require 'vendor/autoload.php';$now=new DateTimeImmutable('2150-06-15',new DateTimeZone('UTC'));
$v=Stdnum\PL\Pesel\Pesel::fake(seed:-1,now:$now);
$r=Stdnum\PL\Pesel\Pesel::check($v->value(),now:$now);
echo json_encode([$v->value(),$r?->name],JSON_THROW_ON_ERROR);'''
        return json.loads(subprocess.check_output([php, '-r', code], cwd=tree))

    def apply(relative, old, new):
        path = tree / relative
        original = path.read_bytes()
        if original.count(old) != 1:
            raise RuntimeError('The source fault anchor is not unique: ' + relative)
        changed = original.replace(old, new, 1)
        path.write_bytes(changed)
        if path.read_bytes() != changed or changed == original:
            raise RuntimeError('The source fault was not actually applied.')
        subprocess.run([php, '-l', str(path)], check=True, stdout=subprocess.DEVNULL)
        return path, original, {'file': relative, 'before_sha256': hashlib.sha256(original).hexdigest(),
                                'applied_sha256': hashlib.sha256(path.read_bytes()).hexdigest(), 'read_back': True}

    baseline, paths = arm('control')
    rng_before, clock_before = direct_rng(), direct_clock()
    if clock_before[1] is not None:
        raise RuntimeError('The independent future-clock control is not valid at its supplied now.')
    results = []
    path, original, evidence = apply('src/AT/Vat.php', b'$rng = Fake::rng($seed);',
        b'$rng = Fake::rng($seed);\n        if ($seed === null) { mt_rand(); }')
    try:
        damaged, observed_paths = arm('rng-fault')
        rng_after = direct_rng()
        if rng_before[0] != rng_after[0] or rng_before[1] == rng_after[1]:
            raise RuntimeError('The RNG fault did not preserve the value while changing actual global state.')
        key = ('Stdnum\\AT\\Vat', 'unseeded-controlled')
        a, b = baseline[key], damaged[key]
        metadata_a = a[-1] if isinstance(a[-1], dict) else {}
        metadata_b = b[-1] if isinstance(b[-1], dict) else {}
        exact = (type(metadata_a.get('mt_rand_next')) is int and type(metadata_b.get('mt_rand_next')) is int
                 and metadata_a['mt_rand_next'] == rng_before[1] and metadata_b['mt_rand_next'] == rng_after[1])
        results.append({'control': 'exact-post-call-rng', 'passed': exact and a != b,
                        'source': evidence, 'actual_before': rng_before, 'actual_after': rng_after,
                        'observation_before': a, 'observation_after': b,
                        'changed_rows': sum(baseline[key] != value for key, value in damaged.items())})
        if observed_paths['Stdnum\\AT\\Vat']['sha256'] != evidence['applied_sha256']:
            raise RuntimeError('The runtime did not read the damaged RNG source.')
    finally:
        path.write_bytes(original)
        if path.read_bytes() != original:
            raise RuntimeError('RNG source restoration was not exact.')
    restored, _ = arm('rng-restored')
    if restored != baseline:
        raise RuntimeError('Restored RNG observations do not equal the control.')

    path, original, evidence = apply('src/PL/Pesel/Pesel.php',
        b'public static function check(#[\\SensitiveParameter] string $value, ?DateTimeImmutable $now = null): ?InvalidReason\n    {',
        b'public static function check(#[\\SensitiveParameter] string $value, ?DateTimeImmutable $now = null): ?InvalidReason\n    {\n        if ($now?->format(\'Y\') === \'2150\') { return \\Stdnum\\GenericInvalidReason::InvalidDate; }')
    try:
        damaged, observed_paths = arm('clock-fault')
        clock_after = direct_clock()
        if clock_before[0] != clock_after[0] or clock_before[1] == clock_after[1]:
            raise RuntimeError('The supplied-clock fault did not change actual validation alone.')
        key = ('Stdnum\\PL\\Pesel\\Pesel', 'edge:-1:2150-06-15')
        a, b = baseline[key], damaged[key]
        metadata = a[-1] if isinstance(a[-1], dict) else {}
        reference = metadata.get('reference_now', '')
        exact = a[0] == 'value' and a[2] is None and reference.startswith('+2150-06-15')
        results.append({'control': 'actual-supplied-clock', 'passed': exact and a != b,
                        'source': evidence, 'actual_before': clock_before, 'actual_after': clock_after,
                        'observation_before': a, 'observation_after': b,
                        'changed_rows': sum(baseline[key] != value for key, value in damaged.items())})
        if observed_paths['Stdnum\\PL\\Pesel\\Pesel']['sha256'] != evidence['applied_sha256']:
            raise RuntimeError('The runtime did not read the damaged clock source.')
    finally:
        path.write_bytes(original)
        if path.read_bytes() != original:
            raise RuntimeError('Clock source restoration was not exact.')
    restored, _ = arm('clock-restored')
    if restored != baseline:
        raise RuntimeError('Restored clock observations do not equal the control.')

    # The same case name and backed value in two enums must remain distinguishable
    # for both successful-generation validation and refused fake() calls.
    for kind in ['check', 'exception']:
        key = ('Stdnum\\AT\\Vat', 'seed:42')
        old = (b'public static function check(#[\\SensitiveParameter] string $value): ?InvalidReason\n    {'
               if kind == 'check' else b'$rng = Fake::rng($seed);')
        reason_observations, actual_reasons, sources = [], [], []
        for label, reason in [('generic', r'\Stdnum\GenericInvalidReason::InvalidFormat'),
                              ('specific', r'\Stdnum\RO\Cnp\Enum\InvalidCnpReason::InvalidFormat')]:
            statement = ('\n        return ' + reason + ';' if kind == 'check' else
                         '\n        if ($seed === 42) { throw new \\Stdnum\\AT\\InvalidVatException("#", '
                         + reason + ', "synthetic refusal control"); }')
            path, original, evidence = apply('src/AT/Vat.php', old, old + statement.encode())
            try:
                damaged, observed_paths = arm('reason-' + kind + '-' + label)
                query = r'''require 'vendor/autoload.php';
try {$v=Stdnum\AT\Vat::fake(seed:42);$r=Stdnum\AT\Vat::check($v->value());}
catch(Stdnum\AT\InvalidVatException $e){$r=$e->reason;}
echo json_encode([$r::class,$r->name,$r->value],JSON_THROW_ON_ERROR);'''
                actual_reasons.append(json.loads(subprocess.check_output([php, '-r', query], cwd=tree)))
                reason_observations.append(damaged[key])
                sources.append(evidence)
                if observed_paths['Stdnum\\AT\\Vat']['sha256'] != evidence['applied_sha256']:
                    raise RuntimeError('The runtime did not read the typed-reason source fault.')
            finally:
                path.write_bytes(original)
                if path.read_bytes() != original:
                    raise RuntimeError('Typed-reason source restoration was not exact.')
        if actual_reasons[0][0] == actual_reasons[1][0] or actual_reasons[0][1:] != actual_reasons[1][1:]:
            raise RuntimeError('The actual same-backed typed-reason control is invalid.')
        field = 2 if kind == 'check' else 3
        exact = all(row[field] == actual for row, actual in zip(reason_observations, actual_reasons))
        results.append({'control': 'typed-' + kind + '-reason',
                        'passed': exact and reason_observations[0] != reason_observations[1],
                        'sources': sources, 'actual_reasons': actual_reasons,
                        'observations': reason_observations})
        restored, _ = arm('reason-' + kind + '-restored')
        if restored != baseline:
            raise RuntimeError('Restored typed-reason observations do not equal the control.')
    # Observe the explicit DE and RO banking options on both generators.
    for component in ['Iban', 'Bic']:
        path, original, evidence = apply('src/Global/Internal/' + component + 'Faker.php',
            b'$random = Fake::rng($seed);',
            b'$random = Fake::rng($seed === null ? null : $seed + 1);')
        try:
            damaged, _ = arm('bank-' + component.lower() + '-fault')
            klass = 'Stdnum\\Global\\' + component
            altered = [key for key in baseline if baseline[key] != damaged[key]]
            for country in ['DE', 'RO']:
                selected = [key for key in altered if key[0] == klass and key[1].startswith('bank:' + country + ':')]
                if len(selected) != 2000:
                    raise RuntimeError('An original banking country sweep did not discriminate: ' + component + '/' + country)
            results.append({'control': 'original-' + component.lower() + '-DE-RO', 'passed': True,
                            'source': evidence, 'changed_rows': len(altered),
                            'supported_country_cases_changed': {'DE': 2000, 'RO': 2000}})
        finally:
            path.write_bytes(original)
            if path.read_bytes() != original:
                raise RuntimeError('Banking source restoration was not exact.')
        restored, _ = arm('bank-' + component.lower() + '-restored')
        if restored != baseline:
            raise RuntimeError('Restored banking observations do not equal the control.')

    path, original, evidence = apply('src/Global/Internal/LeiFaker.php',
        b'$random = Fake::rng($seed);',
        b'$random = Fake::rng($seed === null ? null : $seed + 1);')
    try:
        damaged, observed_paths = arm('original-lei-fault')
        klass = r'Stdnum\Global\Lei'
        altered = [key for key in baseline if baseline[key] != damaged[key]]
        if len([key for key in altered if key[0] == klass and key[1].startswith('seed:')]) != 2000:
            raise RuntimeError('The original LEI seed sweep did not discriminate.')
        results.append({'control': 'original-lei-Faker', 'passed': True,
                        'source': evidence, 'changed_rows': len(altered), 'seed_cases_changed': 2000})
    finally:
        path.write_bytes(original)
        if path.read_bytes() != original:
            raise RuntimeError('LEI source restoration was not exact.')
    restored, _ = arm('original-lei-restored')
    if restored != baseline:
        raise RuntimeError('Restored LEI observations do not equal the control.')

    for relative, klass, label, old, new in [
        ('src/Global/Isni.php', r'Stdnum\Global\Isni', 'original-isni',
         b'IsniFaker::build(Fake::rng($seed))', b'IsniFaker::build(Fake::rng($seed === null ? null : $seed + 1))'),
        ('src/Global/Iswc.php', r'Stdnum\Global\Iswc', 'original-iswc',
         b'IswcFaker::build(Fake::rng($seed))', b'IswcFaker::build(Fake::rng($seed === null ? null : $seed + 1))'),
        ('src/Global/Isrc.php', r'Stdnum\Global\Isrc', 'original-isrc',
         b'IsrcFaker::build(Fake::rng($seed))', b'IsrcFaker::build(Fake::rng($seed === null ? null : $seed + 1))'),
        ('src/Global/Internal/IsinFaker.php', r'Stdnum\Global\Isin', 'original-isin',
         b'$random = Fake::rng($seed);', b'$random = Fake::rng($seed === null ? null : $seed + 1);'),
        ('src/Global/Gtin8.php', r'Stdnum\Global\Gtin8', 'original-gtin8',
         b'GtinFaker::build(8, Fake::rng($seed))', b'GtinFaker::build(8, Fake::rng($seed === null ? null : $seed + 1))'),
        ('src/Global/Gtin12.php', r'Stdnum\Global\Gtin12', 'original-gtin12',
         b'GtinFaker::build(12, Fake::rng($seed))', b'GtinFaker::build(12, Fake::rng($seed === null ? null : $seed + 1))'),
        ('src/Global/Gtin13.php', r'Stdnum\Global\Gtin13', 'original-gtin13',
         b'GtinFaker::build(13, Fake::rng($seed))', b'GtinFaker::build(13, Fake::rng($seed === null ? null : $seed + 1))'),
        ('src/Global/Gtin14.php', r'Stdnum\Global\Gtin14', 'original-gtin14',
         b'GtinFaker::build(14, Fake::rng($seed))', b'GtinFaker::build(14, Fake::rng($seed === null ? null : $seed + 1))'),
        ('src/Global/Isbn10.php', r'Stdnum\Global\Isbn10', 'original-isbn10',
         b'IsbnFaker::build10(Fake::rng($seed))', b'IsbnFaker::build10(Fake::rng($seed === null ? null : $seed + 1))'),
        ('src/Global/Ismn.php', r'Stdnum\Global\Ismn', 'original-ismn',
         b'IsmnFaker::build(Fake::rng($seed))', b'IsmnFaker::build(Fake::rng($seed === null ? null : $seed + 1))'),
        ('src/Global/Issn.php', r'Stdnum\Global\Issn', 'original-issn',
         b'IssnFaker::build(Fake::rng($seed))', b'IssnFaker::build(Fake::rng($seed === null ? null : $seed + 1))'),
        ('src/Global/Isbn13.php', r'Stdnum\Global\Isbn13', 'original-isbn13',
         b'IsbnFaker::build13(Fake::rng($seed))', b'IsbnFaker::build13(Fake::rng($seed === null ? null : $seed + 1))'),
        ('src/FR/Vat.php', r'Stdnum\FR\Vat', 'original-fr-vat',
         b'VatFaker::build(Fake::rng($seed))', b'VatFaker::build(Fake::rng($seed === null ? null : $seed + 1))'),
        ('src/FR/Siren.php', r'Stdnum\FR\Siren', 'original-siren',
         b'SirenFaker::build(Fake::rng($seed))', b'SirenFaker::build(Fake::rng($seed === null ? null : $seed + 1))'),
        ('src/FR/Siret.php', r'Stdnum\FR\Siret', 'original-siret',
         b'SiretFaker::build(Fake::rng($seed))', b'SiretFaker::build(Fake::rng($seed === null ? null : $seed + 1))'),
    ]:
        path, original, evidence = apply(relative, old, new)
        try:
            damaged, _ = arm(label + '-fault')
            altered = [key for key in baseline if baseline[key] != damaged[key]]
            seeds = sum(key[0] == klass and key[1].startswith('seed:') for key in altered)
            if seeds < 1990:
                raise RuntimeError('The original structural Faker seed fault did not discriminate: ' + label)
            results.append({'control': label + '-Faker', 'passed': True,
                            'source': evidence, 'changed_rows': len(altered), 'seed_cases_changed': seeds})
        finally:
            path.write_bytes(original)
            if path.read_bytes() != original:
                raise RuntimeError('Original Faker restoration was not exact: ' + label)
        restored, _ = arm(label + '-restored')
        if restored != baseline:
            raise RuntimeError('Restored original Faker observations do not equal the control: ' + label)

    path, original, evidence = apply('src/EU/Vat.php',
        b"$resolved = self::countryFor($country ?? 'DE');",
        b"$resolved = self::countryFor(in_array($country, ['FR', 'GR', 'EL'], true) ? 'DE' : ($country ?? 'DE'));")
    try:
        damaged, _ = arm('EU-FR-GR-EL-fault')
        altered = [key for key in baseline if baseline[key] != damaged[key]]
        per_country = {}
        for country in ['FR', 'GR', 'EL']:
            selected = [key for key in altered if key[0] == r'Stdnum\EU\Vat'
                        and key[1].startswith('country:') and key[1].split(':')[2] == country]
            if len(selected) < 4:
                raise RuntimeError('An original EU delegation branch did not discriminate: ' + country)
            per_country[country] = len(selected)
        results.append({'control': 'original-EU-FR-GR-EL-delegation', 'passed': True,
                        'source': evidence, 'changed_rows': len(altered), 'country_case_changes': per_country})
    finally:
        path.write_bytes(original)
        if path.read_bytes() != original:
            raise RuntimeError('EU delegation restoration was not exact.')
    restored, _ = arm('EU-FR-GR-EL-restored')
    if restored != baseline:
        raise RuntimeError('Restored EU observations do not equal the control.')

    path, original, evidence = apply('src/CA/Sin.php',
        b'Detectable, Fakeable, Formattable', b'Detectable, Formattable')
    try:
        query = r'''require 'vendor/autoload.php';$f=[];
foreach(Stdnum\Registry\Registry::all()as$e)if(is_a($e['class'],Stdnum\Contract\Fakeable::class,true))$f[]=$e['class'];
echo json_encode($f,JSON_THROW_ON_ERROR);'''
        actual = json.loads(subprocess.check_output([php, '-r', query], cwd=tree))
        actual = [klass for klass in actual if klass in fakers]
        if len(actual) != len(fakers) - 1 or r'Stdnum\CA\Sin' in actual:
            raise RuntimeError('The missing-original capability fault did not execute.')
        target = output / 'missing-original-faker.jsonl'
        child = subprocess.run([php, str(producer), str(tree), str(population), str(target)],
                               env=environment, capture_output=True)
        (output / 'missing-original-faker.stderr').write_bytes(child.stderr)
        if child.returncode == 0 or b'The complete original Faker classes were not preserved.' not in child.stderr:
            raise RuntimeError('A physically missing original generator escaped the complete population guard.')
        results.append({'control': 'missing-original-Faker-capability', 'passed': True,
                        'source': evidence, 'actual_fakers': len(actual), 'strict_population_rejection': True})
    finally:
        path.write_bytes(original)
        if path.read_bytes() != original:
            raise RuntimeError('Original capability restoration was not exact.')
    restored, _ = arm('missing-original-faker-restored')
    if restored != baseline:
        raise RuntimeError('Restored original-capability observations do not equal the control.')

    if args.head is not None:
        context_tree = output / 'physical-expanded'
        context_tree.mkdir()
        for component in ['src', 'resources', 'tests']:
            shutil.copytree(args.head.resolve() / component, context_tree / component,
                            ignore=shutil.ignore_patterns('__pycache__', '*.pyc', '.phpunit.result.cache'))
        (context_tree / 'vendor').mkdir()
        shutil.copy2(tree / 'vendor/autoload.php', context_tree / 'vendor/autoload.php')
        context_counts = r"""require 'vendor/autoload.php';$entries=Stdnum\Registry\Registry::all();
echo json_encode([count($entries),count(array_filter($entries,static fn(array $e):bool=>is_a($e['class'],Stdnum\Contract\Fakeable::class,true)))],JSON_THROW_ON_ERROR);"""
        current_types, current_fakers = json.loads(subprocess.check_output([php, '-r', context_counts], cwd=context_tree))

        def context_arm(label):
            target = output / (label + '.jsonl')
            child = subprocess.run([php, str(producer), str(context_tree), str(population), str(target)],
                                   env=environment, capture_output=True)
            (output / (label + '.stderr')).write_bytes(child.stderr)
            (output / (label + '-paths.json')).write_bytes(child.stdout)
            if child.returncode or child.stderr:
                raise RuntimeError('The full-registry observation producer did not execute.')
            rows = [json.loads(row) for row in target.read_bytes().splitlines()]
            if len(rows) != 245637 or len({tuple(row[:2]) for row in rows}) != len(rows):
                raise RuntimeError('The full-registry context observation population is incomplete.')
            paths = json.loads(child.stdout)
            if set(paths) != set(fakers) or any(not Path(row['path']).resolve().is_relative_to(context_tree / 'src') for row in paths.values()):
                raise RuntimeError('The full-registry control loaded the wrong physical Faker sources.')
            return {tuple(row[:2]): row[2] for row in rows}, paths

        def context_rng():
            query = r'''require 'vendor/autoload.php';mt_srand(1453);$v=Stdnum\AT\Vat::fake(seed:42);
echo json_encode([$v->value(),mt_rand()],JSON_THROW_ON_ERROR);'''
            return json.loads(subprocess.check_output([php, '-r', query], cwd=context_tree))

        before, _ = context_arm('registry-context-control')
        actual_before = context_rng()
        target = context_tree / 'src/AT/Vat.php'
        original = target.read_bytes()
        old = b'$rng = Fake::rng($seed);'
        new = old + br" if (count(array_filter(\Stdnum\Registry\Registry::all(), static fn (array $entry): bool => is_a($entry['class'], \Stdnum\Contract\Fakeable::class, true))) === "+str(current_fakers).encode()+b") { mt_rand(); }"
        if original.count(old) != 1:
            raise RuntimeError('The registry-context source anchor is not unique.')
        changed = original.replace(old, new, 1)
        try:
            target.write_bytes(changed)
            if target.read_bytes() != changed:
                raise RuntimeError('The registry-dependent Faker fault did not apply.')
            after, paths = context_arm('registry-context-fault')
            actual_after = context_rng()
            if actual_before[0] != actual_after[0] or actual_before[1] == actual_after[1]:
                raise RuntimeError('The direct full-registry Faker fault did not execute.')
            key = ('Stdnum\\AT\\Vat', 'seed:42')
            passed = (before[key] != after[key] and before[key][-1]['mt_rand_next'] == actual_before[1]
                      and after[key][-1]['mt_rand_next'] == actual_after[1]
                      and paths[key[0]]['sha256'] == hashlib.sha256(changed).hexdigest())
            results.append({'control': 'actual-full-registry-context', 'passed': passed,
                            'full_registry_types': current_types, 'selected_original_types': 111,
                            'actual_before': actual_before, 'actual_after': actual_after,
                            'observed_before': before[key], 'observed_after': after[key],
                            'source_applied_sha256': hashlib.sha256(changed).hexdigest(),
                            'applied_readback': True,
                            'changed_rows': sum(before[key] != value for key, value in after.items())})
        finally:
            target.write_bytes(original)
            if target.read_bytes() != original:
                raise RuntimeError('The registry-context source did not restore exactly.')
        restored, _ = context_arm('registry-context-restored')
        if restored != before:
            raise RuntimeError('The restored full-registry Faker observations changed.')

    path, original, evidence = apply('src/Global/Doi.php', b'Fake::rng($seed)',
        b'Fake::rng($seed === null ? null : ($seed ^ 1))')
    try:
        damaged, observed_paths = arm('original-doi-seed-fault')
        changed = [key for key, value in damaged.items() if baseline[key] != value]
        if not changed or not any(key[0] == r'Stdnum\Global\Doi' and key[1] == 'seed:42' for key in changed):
            raise RuntimeError('The old DOI seeded generation change escaped measurement.')
        if observed_paths[r'Stdnum\Global\Doi']['sha256'] != evidence['applied_sha256']:
            raise RuntimeError('The old DOI runtime did not load the applied body.')
        results.append({'control': 'old-doi-seed-output', 'passed': True, 'source': evidence,
                        'changed_rows': len(changed), 'actual_completed_producer_rows': len(damaged)})
    finally:
        path.write_bytes(original)
        if path.read_bytes() != original:
            raise RuntimeError('Old DOI restoration was not exact.')
    restored, _ = arm('original-doi-restored')
    if restored != baseline:
        raise RuntimeError('Old DOI exact-restored observations changed.')

    receipt = {'classes': fakers, 'observations_each': 245637, 'controls': results,
               'failures': sum(not row['passed'] for row in results), 'errors': 0, 'skips': 0,
               'sources_restored_exactly': True,
               'producer': str(producer),
               'producer_sha256': hashlib.sha256(producer.read_bytes()).hexdigest()}
    receipt['php_binary'] = php
    receipt['php_version'] = subprocess.check_output([php, '-r', 'echo PHP_VERSION;'], text=True)
    (output / 'result.json').write_text(json.dumps(receipt, indent=2) + '\n')
    print(json.dumps(receipt, indent=2))
    return 1 if receipt['failures'] else 0


if __name__ == '__main__':
    raise SystemExit(main())
