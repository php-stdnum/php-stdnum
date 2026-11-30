#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Exercise declared Faker capabilities in independent baseline and candidate trees.

Remove individual Fakeable declarations in physical copies while preserving the
fake() methods. Every loss must fail capture, and every exact restoration must
reproduce the complete requested profile and seed population.
"""
from pathlib import Path
import argparse, hashlib, json, shutil, subprocess

from controls import assert_restored, capture, declared, physical_copy, profile_count


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ['base', 'head', 'out']:
        parser.add_argument('--' + name, type=Path, required=True)
    parser.add_argument('--php', default='php8.4')
    parser.add_argument('--seeds', type=int, default=32)
    parser.add_argument('--workers', type=int, default=4)
    args = parser.parse_args()
    if args.workers < 1 or args.seeds < args.workers:
        parser.error('Each worker needs at least one seed.')
    script = Path(__file__).resolve().parent
    base_source, head_source, out = args.base.resolve(), args.head.resolve(), args.out.resolve()
    if out.exists() or base_source == head_source or any(out == p or p in out.parents for p in [base_source, head_source, script.parents[2]]):
        raise RuntimeError('Use distinct physical source trees and a fresh external output.')
    out.mkdir(parents=True)
    php = shutil.which(args.php)
    if php is None:
        raise RuntimeError('Requested PHP is unavailable.')
    seeds, workers = args.seeds, args.workers
    inventories, trees, hashes = {}, {}, {}
    for label, source in [('base', base_source), ('head', head_source)]:
        tree = out / ('physical-' + label)
        hashes[label] = physical_copy(source, tree)
        trees[label] = tree
        inventories[label] = declared(tree)
    profiles = profile_count(php, inventories['base']['fakers'])
    expected_rows = seeds * profiles
    query = r'''require 'vendor/autoload.php';$r=Stdnum\Registry\Registry::all();$f=[];$p=[];
foreach($r as$e){$c=$e['class'];$p[$c]=realpath((new ReflectionClass($c))->getFileName());if(is_a($c,Stdnum\Contract\Fakeable::class,true))$f[]=$c;}
sort($f);echo json_encode(['registered'=>count($r),'fakers'=>$f,'paths'=>$p],JSON_THROW_ON_ERROR);'''

    def population(label):
        tree = trees[label]
        child = subprocess.run([php, '-r', query], cwd=tree, capture_output=True)
        if child.returncode or child.stderr:
            raise RuntimeError('Actual source population did not execute.')
        data = json.loads(child.stdout)
        types = len(inventories[label]['classes'])
        if data['registered'] != types or sorted(data['paths']) != inventories[label]['classes'] or any(not Path(p).is_relative_to(tree / 'src') for p in data['paths'].values()):
            raise RuntimeError('Wrong actual Registry or source paths.')
        return data

    before = {label: population(label) for label in trees}
    if any(before[arm]['fakers'] != inventories[arm]['fakers'] for arm in trees):
        raise RuntimeError('Actual Faker capabilities differ from the public inventory.')

    def run(label, red_role=None):
        directory = out / label
        child = capture(['bash', str(script / 'run.sh'), str(trees['base']), str(trees['head']),
                         str(directory), str(seeds), str(workers)], out, php, out / (label + '.stdout'))
        if red_role:
            guard = b'The actual arm requires its complete declared Faker population.'
            if child.returncode == 0 or guard not in child.stderr or b'A Faker sweep child failed' not in child.stderr:
                raise RuntimeError('A wrong actual arm population escaped its strict role guard.')
            if list(directory.glob(red_role + '.*.complete.json')):
                raise RuntimeError('An incomplete arm emitted a qualifying completion receipt.')
            return {'exit': child.returncode, 'strict_role_rejection': True, 'failed_role': red_role}
        if child.returncode or child.stderr:
            raise RuntimeError('The restored complete sweep failed.')
        compared = capture([php, str(script / 'identical.php'), '--dir=' + str(directory),
                            '--workers=' + str(workers), '--seeds=' + str(seeds)], out, php, out / (label + '-compare.stdout'))
        if compared.returncode or compared.stderr or f'{profiles} combinations, {expected_rows} lines'.encode() not in compared.stdout or f'{expected_rows} identical, 0 different'.encode() not in compared.stdout:
            raise RuntimeError('The restored exact positive comparison did not pass.')
        return {'exit': 0, 'profiles': profiles, 'seeds': seeds, 'observations': expected_rows, 'same': expected_rows}

    healthy = run('healthy')
    specifications = [
        ('missing-RTN', 'head', [(r'Stdnum\US\Rtn', 'src/US/Rtn.php')]),
        ('missing-CLABE', 'head', [(r'Stdnum\MX\Clabe', 'src/MX/Clabe.php')]),
        *[('missing-RF-' + arm, arm, [(r'Stdnum\Global\RfCreditorReference', 'src/Global/RfCreditorReference.php')]) for arm in ['base', 'head']],
        *[('missing-PAN-' + arm, arm, [(r'Stdnum\Global\PaymentCardPan', 'src/Global/PaymentCardPan.php')]) for arm in ['base', 'head']],
        *[('missing-IMO-' + arm, arm, [(r'Stdnum\Global\Imo', 'src/Global/Imo.php')]) for arm in ['base', 'head']],
        ('missing-IMEI', 'head', [(r'Stdnum\Global\Imei', 'src/Global/Imei.php')]),
        ('missing-IMEISV', 'head', [(r'Stdnum\Global\Imeisv', 'src/Global/Imeisv.php')]),
        ('missing-EORI', 'head', [(r'Stdnum\EU\Eori', 'src/EU/Eori.php')]),
        ('missing-GLN', 'head', [(r'Stdnum\Global\Gln', 'src/Global/Gln.php')]),
        ('missing-SSCC', 'head', [(r'Stdnum\Global\Sscc', 'src/Global/Sscc.php')]),
        *[('missing-DOI-' + arm, arm, [(r'Stdnum\Global\Doi', 'src/Global/Doi.php')]) for arm in ['base', 'head']],
        ('missing-ISAN', 'head', [(r'Stdnum\Global\Isan', 'src/Global/Isan.php')]),
        ('missing-VISAN', 'head', [(r'Stdnum\Global\Visan', 'src/Global/Visan.php')]),
        ('missing-ORCID', 'base', [(r'Stdnum\Global\Orcid', 'src/Global/Orcid.php')]),
        *[('missing-ISBN' + str(width) + '-' + arm, arm,
           [('Stdnum\\Global\\Isbn' + str(width), 'src/Global/Isbn' + str(width) + '.php')])
          for width in [10, 13] for arm in ['base', 'head']],
        *[('missing-ISWC-' + arm, arm, [(r'Stdnum\Global\Iswc', 'src/Global/Iswc.php')]) for arm in ['base', 'head']],
        *[('missing-ISRC-' + arm, arm, [(r'Stdnum\Global\Isrc', 'src/Global/Isrc.php')]) for arm in ['base', 'head']],
        *[('missing-ISMN-' + arm, arm, [(r'Stdnum\Global\Ismn', 'src/Global/Ismn.php')]) for arm in ['base', 'head']],
        *[('missing-ISSN-' + arm, arm, [(r'Stdnum\Global\Issn', 'src/Global/Issn.php')]) for arm in ['base', 'head']],
        ('missing-ISIN-head', 'head', [(r'Stdnum\Global\Isin', 'src/Global/Isin.php')]),
        ('missing-ISIN-base', 'base', [(r'Stdnum\Global\Isin', 'src/Global/Isin.php')]),
    ]
    results = []
    for label, arm, classes in specifications:
        changes = []
        for klass, relative in classes:
            path = trees[arm] / relative
            original = path.read_bytes()
            old = b'Fakeable, '
            if original.count(old) != 1:
                raise RuntimeError('The capability source anchor is not unique.')
            changes.append((path, original, original.replace(old, b'', 1)))
        try:
            for path, original, damaged in changes:
                path.write_bytes(damaged)
                if path.read_bytes() != damaged or damaged == original:
                    raise RuntimeError('The actual capability fault did not apply.')
            actual = population(arm)
            removed = {klass for klass, _ in classes}
            if set(actual['fakers']) != set(before[arm]['fakers']) - removed:
                raise RuntimeError('The actual capability loss differs from the physical fault.')
            red = run(label + '-applied', 'base' if arm == 'base' else 'fix')
        finally:
            for path, original, _ in changes:
                path.write_bytes(original)
                if path.read_bytes() != original:
                    raise RuntimeError('Capability restoration was not exact.')
        if population(arm) != before[arm]:
            raise RuntimeError('Restored actual population differs.')
        green = run(label + '-restored')
        results.append({'control': label, 'arm': arm, 'actual_damaged_fakers': len(actual['fakers']), 'removed': sorted(removed), 'red': red, 'restored': green, 'exact_restored': True,
                        'sources': [{'file': str(p.relative_to(trees[arm])), 'before_sha256': hashlib.sha256(a).hexdigest(), 'applied_sha256': hashlib.sha256(b).hexdigest(), 'readback': True} for p, a, b in changes]})
    for arm, tree in trees.items():
        if population(arm) != before[arm]:
            raise RuntimeError('The final restored Faker population differs.')
        assert_restored(tree, hashes[arm])
    result = {'actual_initial_fakers': len(before['base']['fakers']), 'actual_final_fakers': len(before['head']['fakers']), 'registered_in_each_arm': {arm: row['registered'] for arm, row in before.items()}, 'healthy': healthy, 'controls': results, 'sources_restored_exactly': True, 'php_binary': php,
              'php_version': subprocess.check_output([php, '-r', 'echo PHP_VERSION;'], text=True), 'own_source_paths': {key: row['paths'] for key, row in before.items()}}
    (out / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({'php': result['php_version'], 'strict_actual_capability_controls': len(results), 'restored_profiles': profiles, 'restored_observations_each': expected_rows, 'all_exact_restored_green': True}))


if __name__ == '__main__':
    main()
