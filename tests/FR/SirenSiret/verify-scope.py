#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Enumerate La Poste's finite structural control domain, independent of PHP arithmetic.

No network or issuer lookup occurs. Two independent full-number Luhn sums agree
before comparing all100000 suffixes and600 unrelated-prefix controls with native
SIRET. The observations describe structure, never issuance or allocation.
"""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[3]
DOUBLE = (0, 2, 4, 6, 8, 1, 3, 5, 7, 9)


def luhn_reverse(value):
    return sum(sum(map(int, str(int(digit) * (1 + (position % 2)))))
               for position, digit in enumerate(reversed(value))) % 10 == 0


def luhn_forward(value):
    return sum(DOUBLE[int(digit)] if index % 2 == len(value) % 2 else int(digit)
               for index, digit in enumerate(value)) % 10 == 0


def control(body):
    controls = [str(digit) for digit in range(10) if luhn_reverse(body + str(digit))]
    assert len(controls) == 1
    return controls[0]


def expectations():
    values = ['356000000' + f'{nic:05d}' for nic in range(100000)]
    ordinary = [luhn_reverse(value) for value in values]
    assert ordinary == [luhn_forward(value) for value in values]
    alternate = [sum(map(int, value)) % 5 == 0 for value in values]
    union = [a or b for a, b in zip(ordinary, alternate, strict=True)]
    counts = {'suffixes': 100000, 'ordinary_luhn': sum(ordinary), 'digit_sum_mod5': sum(alternate),
              'intersection': sum(a and b for a, b in zip(ordinary, alternate, strict=True)),
              'union': sum(union), 'extra_over_mod5_plus_observed_head_office': sum(union) - sum(alternate) - 1}
    assert counts == {'suffixes': 100000, 'ordinary_luhn': 10000, 'digit_sum_mod5': 20000,
                      'intersection': 2000, 'union': 28000, 'extra_over_mod5_plus_observed_head_office': 7999}
    outside = []
    for body in ['00000000', '00000001', '00123456', '01234567', '11111111',
                 '12345678', '35600001', '87654321', '88888888', '99999999']:
        siren = body + control(body)
        assert siren != '356000000' and luhn_forward(siren)
        for sequence in (0, 1, 10, 999, 1000, 9999):
            outside.extend(siren + f'{sequence:04d}' + str(digit) for digit in range(10))
    outside_expected = [luhn_reverse(value) for value in outside]
    assert outside_expected == [luhn_forward(value) for value in outside]
    assert len(outside) == len(set(outside)) == 600 and sum(outside_expected) == 60
    assert any(not accepted and sum(map(int, value)) % 5 == 0
               for value, accepted in zip(outside, outside_expected, strict=True))
    return counts, values, union, outside, outside_expected


PHP = r'''
$root=realpath($argv[1]);
if ($root===false) throw new RuntimeException('Missing physical source root.');
spl_autoload_register(static function(string $class)use($root):void{
    if(str_starts_with($class,'Stdnum\\')){
        $path=$root.'/src/'.str_replace('\\','/',substr($class,7)).'.php';
        if(is_file($path))require $path;
    }
});
$outside=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);
$prefix='';
for($nic=0;$nic<100000;$nic++)$prefix.=Stdnum\FR\Siret::isValid('356000000'.sprintf('%05d',$nic))?'1':'0';
$other='';
foreach($outside as $value)$other.=Stdnum\FR\Siret::isValid($value)?'1':'0';
$sources=[];
foreach([Stdnum\FR\Siren::class,Stdnum\FR\Siret::class,Stdnum\FR\Internal\SiretChecksum::class,Stdnum\Algorithm\Luhn::class]as$class){
    $file=realpath((new ReflectionClass($class))->getFileName());
    if(!str_starts_with($file,$root.'/src/'))throw new RuntimeException('Source escaped selected tree.');
    $sources[$class]=['path'=>$file,'sha256'=>hash_file('sha256',$file)];
}
$registry=Stdnum\Registry\Registry::all();
$fakeable=count(array_filter($registry,static fn(array $entry):bool=>is_a($entry['class'],Stdnum\Contract\Fakeable::class,true)));
echo json_encode(['php'=>PHP_VERSION,'root'=>$root,'registry_count'=>count($registry),'faker_count'=>$fakeable,
    'sources'=>$sources,'prefix'=>$prefix,'outside'=>$other],JSON_THROW_ON_ERROR);
'''


def observe(package, php):
    counts, values, expected, outside, expected_outside = expectations()
    child = subprocess.run([php, '-r', PHP, str(package.resolve())], input=json.dumps(outside),
                           text=True, capture_output=True, timeout=120, check=True)
    actual = json.loads(child.stdout)
    assert set(actual) == {'php', 'root', 'registry_count', 'faker_count', 'sources', 'prefix', 'outside'}
    assert actual['root'] == str(package.resolve())
    assert (actual['registry_count'], actual['faker_count']) == (110, 106)
    differences = []
    for name, inputs, verdicts in [('prefix', values, expected), ('outside', outside, expected_outside)]:
        bits = actual[name]
        assert isinstance(bits, str) and len(bits) == len(inputs) and set(bits) <= {'0', '1'}, 'Truncated or malformed native child'
        for value, wanted, observed in zip(inputs, verdicts, bits, strict=True):
            if (observed == '1') != wanted:
                differences.append({'input': value, 'expected': wanted, 'actual': observed == '1'})
    return {'php': actual['php'], 'scope_counts': counts, 'observations': 100600,
            'differences': len(differences), 'first_differences': differences[:10],
            'sources': actual['sources'], 'native_child_sha256': hashlib.sha256(child.stdout.encode()).hexdigest()}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--package', type=Path, default=ROOT)
    parser.add_argument('--php', default='php')
    parser.add_argument('--output', type=Path)
    args = parser.parse_args()
    report = observe(args.package, args.php)
    if args.output:
        args.output.parent.mkdir(parents=True, exist_ok=True)
        args.output.write_text(json.dumps(report, indent=2) + '\n')
    print(json.dumps(report))
    raise SystemExit(2 if report['differences'] else 0)
