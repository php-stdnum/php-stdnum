#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Exercise complete native comparison runs with typed-reason and added-ID faults.

python3 tests/Differential/CommonSet/verify-observation-faults.py \
    --base=/path/to/baseline --head=/path/to/candidate --out=/tmp/native-controls
The typed-reason fault depends on the actual expanded Faker capability registry, so a producer
that silently projects the runtime registry cannot detect it. All source copies
and receipts are physical and outside the input trees. The
unchanged comparison producer must pass, reject an applied/read-back production
fault, then pass again after exact restoration. This is an explicit control
runner, not a test added to the ordinary suite. No network is used.
"""

import argparse
from concurrent.futures import ThreadPoolExecutor
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess


AUTOLOAD = r'''<?php
spl_autoload_register(static function (string $class): void {
    $root = dirname(__DIR__);
    $prefix = str_starts_with($class, 'Stdnum\\Tests\\') ? 'Stdnum\\Tests\\' : 'Stdnum\\';
    if (!str_starts_with($class, $prefix)) return;
    $base = $prefix === 'Stdnum\\Tests\\' ? '/tests/' : '/src/';
    $path = $root.$base.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($path)) require $path;
});
require_once dirname(__DIR__).'/src/Support/functions.php';
require_once dirname(__DIR__).'/src/RO/Cnp/Functions.php';
'''


def sha(data):
    return hashlib.sha256(data).hexdigest()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--base', type=Path, required=True)
    parser.add_argument('--head', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', default='php8.4')
    parser.add_argument('--workers', type=int, default=2)
    parser.add_argument('--case', action='append', default=[],
                        help='Run only the named control; repeat for distinct cases. By default all cases run.')
    parser.add_argument('--additional-inputs', type=Path, help='Optional independently qualified bounded control corpus; default is the bounded qualified control corpus.')
    args = parser.parse_args()
    script = Path(__file__).resolve().parent
    additional = args.additional_inputs.resolve() if args.additional_inputs else script / 'native-fault-inputs.generated.json'
    php = shutil.which(args.php)
    if php is None or args.workers < 1:
        raise RuntimeError('A PHP binary and positive worker count are required.')

    original_base, original_head, output = args.base.resolve(), args.head.resolve(), args.out.resolve()
    if output.exists() or original_base == original_head or any(
        output == root or root in output.parents for root in [original_base, original_head, script.parents[2]]
    ):
        raise RuntimeError('Use distinct source trees and a fresh outside-tree output directory.')
    instrument_paths = [script / name for name in ['run.php', 'probe.php', 'exception-probe.php', 'Projection.php', 'Population.php']]
    instrument_paths += [script.parent / name for name in ['Probe.php', 'Arm.php', 'Runner.php']]
    instrument_hashes = {str(path): sha(path.read_bytes()) for path in instrument_paths}

    def clone(source, target):
        target.mkdir()
        hashes = {}
        for directory in ['src', 'resources', 'tests']:
            for path in (source / directory).rglob('*'):
                if path.is_symlink():
                    raise RuntimeError('Source symlinks cannot establish an independent tree.')
            shutil.copytree(source / directory, target / directory, ignore=shutil.ignore_patterns('__pycache__', '*.pyc', '.phpunit.result.cache'))
            for path in (target / directory).rglob('*'):
                if path.is_file():
                    relative = str(path.relative_to(target))
                    if path.read_bytes() != (source / relative).read_bytes():
                        raise RuntimeError('The physical source copy differs.')
                    hashes[relative] = sha(path.read_bytes())
        (target / 'vendor').mkdir()
        (target / 'vendor/autoload.php').write_text(AUTOLOAD)
        return hashes

    def population(tree, expected=None):
        code = r'''require 'vendor/autoload.php';$out=[];
foreach(Stdnum\Registry\Registry::all() as $entry){
$out[$entry['class']]=realpath((new ReflectionClass($entry['class']))->getFileName());}
echo json_encode($out,JSON_THROW_ON_ERROR);'''
        paths = json.loads(subprocess.check_output([php, '-r', code], cwd=tree))
        if not paths or (expected is not None and len(paths) != expected) or any(not Path(path).is_relative_to(tree / 'src') for path in paths.values()):
            raise RuntimeError('The actual arm population or source resolution is wrong.')
        return paths

    def control(spec):
        name, mode, relative, old, new = spec
        directory = output / name
        directory.mkdir()
        base, head = directory / 'base', directory / 'head'
        base_hashes, head_hashes = clone(original_base, base), clone(original_head, head)
        base_paths, head_paths = population(base), population(head)
        if not set(base_paths).issubset(head_paths):
            raise RuntimeError('The expanded tree omits an original class.')

        def run(label, failing):
            work = directory / label
            child = subprocess.run([php, str(script / 'run.php'), str(base), str(head), str(work), mode, '--additional-inputs=' + str(additional)], capture_output=True)
            (directory / (label + '.stdout')).write_bytes(child.stdout)
            (directory / (label + '.stderr')).write_bytes(child.stderr)
            if not failing:
                if child.returncode or child.stderr or not (work / 'result.json').is_file():
                    raise RuntimeError('A clean complete native comparison did not pass: ' + name + '/' + label)
                result = json.loads((work / 'result.json').read_text())
                if result['changed'] != 0 or len(result['common_classes']) != 111 or result['observations'] <= 0:
                    raise RuntimeError('The clean native observation population is incomplete.')
                return {'exit': child.returncode, 'result': result}
            if child.returncode == 0 or (work / 'result.json').exists():
                raise RuntimeError('The native measuring instrument accepted an actual observation fault: ' + name)
            if name == 'missing-original-registry-member':
                if b'The complete original class set was not preserved.' not in child.stderr:
                    raise RuntimeError('The actual Registry omission missed its complete-population guard.')
                return {'exit': child.returncode, 'changed_rows': 0,
                        'strict_population_rejection': True, 'before_observation_children': True}
            artifact = work / ('full-detection-changes.txt' if name in ['unregistered-added-ID'] else 'changes.txt')
            if not artifact.is_file():
                raise RuntimeError('The failing run has no completed observation dump; bootstrap failure is not detection.')
            lines = artifact.read_bytes().splitlines()
            if not lines or len(lines) % 2:
                raise RuntimeError('The applied fault produced no complete changed observations.')
            for index in range(0, len(lines), 2):
                a, b = lines[index], lines[index + 1]
                if not a.startswith(b'-') or not b.startswith(b'+') or a[1:].split(b'\t')[:2] != b[1:].split(b'\t')[:2]:
                    raise RuntimeError('Changed observation alignment was lost.')
            expected_message = (b'Detection returned an unregistered or duplicate candidate ID.' if name in ['unregistered-added-ID']
                                else b'comparison changed or produced an incomplete population')
            if expected_message not in child.stderr:
                raise RuntimeError('The failing child did not reject the measured observation fault.')
            return {'exit': child.returncode, 'changed_rows': len(lines) // 2,
                    'observation_dump': str(artifact), 'positive_measurement_failure': True}

        before = run('control', False)
        target = head / relative
        original = target.read_bytes()
        if original.count(old) != 1:
            raise RuntimeError('The production fault anchor is not unique: ' + name)
        damaged = original.replace(old, new, 1)
        target.write_bytes(damaged)
        if target.read_bytes() != damaged or damaged == original:
            raise RuntimeError('The production fault was not applied byte-for-byte.')
        subprocess.run([php, '-l', str(target)], check=True, stdout=subprocess.DEVNULL)
        applied = {'file': relative, 'before_sha256': sha(original), 'applied_sha256': sha(target.read_bytes()), 'read_back': True}
        try:
            if name == 'missing-original-registry-member':
                actual = population(head, len(head_paths) - 1)
                if r'Stdnum\FR\Siret' in actual or set(actual) != set(head_paths) - {r'Stdnum\FR\Siret'}:
                    raise RuntimeError('The runtime did not execute the original Registry omission.')
            elif mode == 'detection':
                query = r'''require 'vendor/autoload.php';$out=[];$d=new Stdnum\Detection\Detector();
foreach($d->detect('123456789RT0001',Stdnum\Detection\Scope::country(Stdnum\Iso::CA)) as $c){$out[]=$c->id;}
echo json_encode($out,JSON_THROW_ON_ERROR);'''
                if name in ['unregistered-added-ID', 'unregistered-original-RF-ID', 'unregistered-original-PAN-ID', 'unregistered-original-GLN-ID', 'unregistered-original-SSCC-ID', 'unregistered-original-DOI-ID']:
                    # Read actual attributed/frozen vectors; never hand-transcribe a probe.
                    fixture = 'tests/Global/Gs1Keys/native.generated.json'
                    expression = "$source['official_gln'][0]['value']"
                    if name == 'unregistered-original-SSCC-ID':
                        expression = "$source['official_sscc'][0]['value']"
                    elif name == 'unregistered-original-DOI-ID':
                        fixture = 'tests/Global/Doi/native.generated.json'
                        expression = "$source['rows'][0]['input']"
                    scope = r'Stdnum\Detection\Scope::global()'
                    if name == 'unregistered-original-PAN-ID':
                        fixture = 'tests/Global/PaymentCardPan/native.generated.json'
                        expression = "$source['official_examples'][0]"
                        scope = r'Stdnum\Detection\Scope::everything()'
                    elif name in ['unregistered-added-ID', 'unregistered-original-RF-ID']:
                        fixture = 'tests/US/Rtn/native.generated.json' if name == 'unregistered-added-ID' else 'tests/Global/RfCreditorReference/native.generated.json'
                        expression = "$source['official_examples'][0]['value']"
                        scope = r'Stdnum\Detection\Scope::everything()'
                    query = (r"require 'vendor/autoload.php';$out=[];$d=new Stdnum\Detection\Detector();"
                             + "$source=json_decode(file_get_contents('"+fixture+"'),true,flags:JSON_THROW_ON_ERROR);"
                             + "foreach($d->detect("+expression+","+scope+r")as$c){$out[]=$c->id;}"
                             + "echo json_encode($out,JSON_THROW_ON_ERROR);")
                if name == 'changed-original-evidence':
                    query = r'''require 'vendor/autoload.php';$out=[];$d=new Stdnum\Detection\Detector();
foreach($d->detect('135792460',Stdnum\Detection\Scope::everything()) as $c){$out[]=[$c->id,$c->confidence(),array_map(static fn($e)=>$e->value,$c->corroborations)];}
echo json_encode($out,JSON_THROW_ON_ERROR);'''
                    actual = {label: json.loads(subprocess.check_output([php, '-r', query], cwd=tree)) for label, tree in [('before', base), ('after', head)]}
                    if actual['before'] == actual['after']:
                        raise RuntimeError('The original candidate evidence/ranking fault did not execute.')
                else:
                    actual = json.loads(subprocess.check_output([php, '-r', query], cwd=head))
                    if not actual or not any(value.startswith('Unregistered\\') for value in actual):
                        raise RuntimeError('The runtime did not execute the unregistered-ID fault.')
            elif name in ['old-GTIN13-control', 'old-GTIN8-control']:
                width = 8 if name == 'old-GTIN8-control' else 13
                query = r'''require 'vendor/autoload.php';$source=json_decode(file_get_contents('tests/Global/Gtin/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);
$sample=array_values(array_filter($source['official_examples'],static fn($r)=>$r['width']===13))[0]['value'];
echo json_encode([$sample,Stdnum\Global\Gtin13::isValid($sample)],JSON_THROW_ON_ERROR);'''
                if width == 8:
                    query = query.replace('===13', '===8').replace('Gtin13', 'Gtin8')
                actual = {label: json.loads(subprocess.check_output([php, '-r', query], cwd=tree)) for label, tree in [('before', base), ('after', head)]}
                if actual['before'][0] != actual['after'][0] or actual['before'][1] is not True or actual['after'][1] is not False:
                    raise RuntimeError('The original GTIN13 control fault did not execute.')
            elif name == 'old-DOI-behavior':
                query = r"""require 'vendor/autoload.php';$source=json_decode(file_get_contents('tests/Global/Doi/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);echo json_encode(Stdnum\Global\Doi::isValid($source['rows'][0]['input']),JSON_THROW_ON_ERROR);"""
                actual = {label: json.loads(subprocess.check_output([php, '-r', query], cwd=tree)) for label, tree in [('before', base), ('after', head)]}
                if actual != {'before': True, 'after': False}:
                    raise RuntimeError('The original DOI behavior fault did not execute.')
            elif name == 'old-ISIN-behavior':
                query = r"""require 'vendor/autoload.php';$source=json_decode(file_get_contents('tests/Global/Isin/native.generated.json'),true,flags:JSON_THROW_ON_ERROR);echo json_encode(Stdnum\Global\Isin::isValid($source['synthetic_positives'][0]['value']),JSON_THROW_ON_ERROR);"""
                actual = {label: json.loads(subprocess.check_output([php, '-r', query], cwd=tree)) for label, tree in [('before', base), ('after', head)]}
                if actual != {'before': True, 'after': False}:
                    raise RuntimeError('The original ISIN behavior fault did not execute.')
            elif name == 'old-SIRET-control':
                query = r'''require 'vendor/autoload.php';echo json_encode(Stdnum\FR\Siret::isValid('12002701600357'),JSON_THROW_ON_ERROR);'''
                actual = {label: json.loads(subprocess.check_output([php, '-r', query], cwd=tree)) for label, tree in [('before', base), ('after', head)]}
                if actual != {'before': True, 'after': False}:
                    raise RuntimeError('The original SIRET control fault did not execute.')
            else:
                query = r'''require 'vendor/autoload.php';$r=Stdnum\RO\Cnp\Cnp::check('#');
echo json_encode([$r::class,$r->name,$r->value],JSON_THROW_ON_ERROR);'''
                a = json.loads(subprocess.check_output([php, '-r', query], cwd=base))
                b = json.loads(subprocess.check_output([php, '-r', query], cwd=head))
                if a[0] == b[0] or a[1:] != b[1:]:
                    raise RuntimeError('The runtime did not execute the same-backed typed-reason fault.')
                actual = {'before': a, 'after': b}
            rejected = run('applied', True)
        finally:
            target.write_bytes(original)
            if target.read_bytes() != original:
                raise RuntimeError('Exact production restoration failed.')
        restored = run('restored', False)
        for tree, hashes in [(base, base_hashes), (head, head_hashes)]:
            if any(sha((tree / path).read_bytes()) != digest for path, digest in hashes.items()):
                raise RuntimeError('Production or independent tests did not restore exactly.')
        result = {'control': name, 'mode': mode, 'source': applied, 'actual_runtime': actual, 'base_registry_types': len(base_paths), 'head_registry_types': len(head_paths),
                  'native_fault_requires_expanded_registry': name.startswith('typed-check-'),
                  'clean': before, 'rejected': rejected, 'restored': restored,
                  'base_source_paths': base_paths, 'head_source_paths': head_paths,
                  'base_source_sha256': base_hashes, 'head_source_sha256': head_hashes,
                  'sources_restored_exactly': True}
        (directory / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
        print(name, 'measured RED', rejected['changed_rows'], 'then restored GREEN', flush=True)
        return result

    count_query = r"""require 'vendor/autoload.php';echo count(array_filter(
        \Stdnum\Registry\Registry::all(),static fn(array $e):bool=>is_a($e["class"],\Stdnum\Contract\Fakeable::class,true)));"""
    current_fakers = int(subprocess.check_output([php, '-r', count_query], cwd=original_head))
    reason = ('src/RO/Cnp/Cnp.php', b'return $e->reason;',
              b"return count(array_filter(\\Stdnum\\Registry\\Registry::all(), static fn (array $entry): bool => is_a($entry['class'], \\Stdnum\\Contract\\Fakeable::class, true))) === "+str(current_fakers).encode()+b" && $e->reason === \\Stdnum\\RO\\Cnp\\Enum\\InvalidCnpReason::InvalidFormat ? \\Stdnum\\GenericInvalidReason::InvalidFormat : $e->reason;")
    specifications = [('typed-check-verdict', 'verdict', *reason), ('typed-check-exception', 'exception', *reason),
                      ('unregistered-original-ID', 'detection', 'src/Detection/Detector.php', b'id: $class,',
                       br"id: $class === \Stdnum\CA\GstHst::class ? 'Unregistered\\'.$class : $class,"),
                      ('unregistered-added-ID', 'detection', 'src/Detection/Detector.php', b'id: $class,',
                       br"id: $class === \Stdnum\US\Rtn::class ? 'Unregistered\\'.$class : $class,"),
                      ('unregistered-original-RF-ID', 'detection', 'src/Detection/Detector.php', b'id: $class,',
                       br"id: $class === \Stdnum\Global\RfCreditorReference::class ? 'Unregistered\\'.$class : $class,"),
                      ('unregistered-original-PAN-ID', 'detection', 'src/Detection/Detector.php', b'id: $class,',
                       br"id: $class === \Stdnum\Global\PaymentCardPan::class ? 'Unregistered\\'.$class : $class,"),
                      ('unregistered-original-GLN-ID', 'detection', 'src/Detection/Detector.php', b'id: $class,',
                       br"id: $class === \Stdnum\Global\Gln::class ? 'Unregistered\\'.$class : $class,"),
                      ('unregistered-original-SSCC-ID', 'detection', 'src/Detection/Detector.php', b'id: $class,',
                       br"id: $class === \Stdnum\Global\Sscc::class ? 'Unregistered\\'.$class : $class,"),
                      ('unregistered-original-DOI-ID', 'detection', 'src/Detection/Detector.php', b'id: $class,',
                       br"id: $class === \Stdnum\Global\Doi::class ? 'Unregistered\\'.$class : $class,"),
                      ('old-DOI-behavior', 'verdict', 'src/Global/Doi.php', b'DoiStructure::normalize($value)',
                       b"DoiStructure::normalize('invalid-doi')"),
                      ('changed-original-evidence', 'detection', 'src/DE/Vat.php', b'return [Corroboration::Checksum];',
                       b'return [Corroboration::CrossField, Corroboration::RegionTable];'),
                      ('old-ISIN-behavior', 'verdict', 'src/Global/Isin.php', b'if (! IsinChecksum::isValid($normalized)) {',
                       b'if (true || ! IsinChecksum::isValid($normalized)) {'),
                      ('old-SIRET-control', 'verdict', 'src/FR/Internal/SiretChecksum.php', b'if (Luhn::isValid($value)) {',
                       b'if (false && Luhn::isValid($value)) {'),
                      ('old-GTIN13-control', 'verdict', 'src/Global/Internal/GtinChecksum.php', b'return (10 - $sum % 10) % 10;',
                       b'return (11 - $sum % 10) % 10;'),
                      ('old-GTIN8-control', 'verdict', 'src/Global/Gtin8.php', b'if (! GtinChecksum::isValid($normalized)) {',
                       b'if (true || ! GtinChecksum::isValid($normalized)) {'),
                      ('missing-original-registry-member', 'verdict', 'src/Registry/Registry.php', b'return self::$entries ??= self::load();',
                       br"return array_values(array_filter(self::$entries ??= self::load(), static fn(array $e):bool => $e['class'] !== \Stdnum\FR\Siret::class));")]
    names = {spec[0] for spec in specifications}
    selected = set(args.case)
    if len(selected) != len(args.case) or not selected.issubset(names):
        parser.error('Control names must be known and unique.')
    if selected:
        specifications = [spec for spec in specifications if spec[0] in selected]
    output.mkdir(parents=True)
    with ThreadPoolExecutor(args.workers) as pool:
        results = list(pool.map(control, specifications))
    if any(sha(path.read_bytes()) != instrument_hashes[str(path)] for path in instrument_paths):
        raise RuntimeError('The native comparison instrument changed during verification.')
    (output / 'result.json').write_text(json.dumps({'php_binary': php,
        'php_version': subprocess.check_output([php, '-r', 'echo PHP_VERSION;'], text=True),
        'instrument_sha256': instrument_hashes, 'controls': results,
        'source_roots_unchanged': True, 'errors': 0, 'skips': 0}, indent=2) + '\n')


if __name__ == '__main__':
    main()
