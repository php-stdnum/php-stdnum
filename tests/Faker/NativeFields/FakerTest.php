<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AR\Dni;
use Stdnum\AZ\Fin;
use Stdnum\BO\Ci;
use Stdnum\CK\Rmd;
use Stdnum\Contract\Fakeable;
use Stdnum\GD\Tin;
use Stdnum\HK\Hkid;
use Stdnum\IN\Din;
use Stdnum\NG\JtbTin;
use Stdnum\NG\Nin;
use Stdnum\OM\Vatin;
use Stdnum\PE\Ce;
use Stdnum\PE\Cui;
use Stdnum\PK\Cnic;
use Stdnum\PK\Ntn;
use Stdnum\PY\Cedula;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\US\Ptin;

dataset('native structural fields', [
    'ar.dni' => ['ar.dni', Dni::class, '/\A70[0-9]{6}\z/D'],
    'az.fin' => ['az.fin', Fin::class, '/\A[0-9A-HJ-NP-Z]{7}\z/D'],
    'bo.ci' => ['bo.ci', Ci::class, '/\A[1-9][0-9]{5}\z/D'],
    'ck.rmd' => ['ck.rmd', Rmd::class, '/\A[0-9]{5}\z/D'],
    'gd.tin' => ['gd.tin', Tin::class, '/\A[0-9]{6}\z/D'],
    'hk.hkid' => ['hk.hkid', Hkid::class, '/\A[A-Z][0-9]{6}\z/D'],
    'in.din' => ['in.din', Din::class, '/\A[0-9]{8}\z/D'],
    'ng.jtb_tin' => ['ng.jtb_tin', JtbTin::class, '/\A[0-9]{10}\z/D'],
    'ng.nin' => ['ng.nin', Nin::class, '/\A[0-9]{11}\z/D'],
    'om.vatin' => ['om.vatin', Vatin::class, '/\AOM[0-9]{10}\z/D'],
    'pe.ce' => ['pe.ce', Ce::class, '/\A[0-9]{9}\z/D'],
    'pe.cui' => ['pe.cui', Cui::class, '/\A[0-9]{8}\z/D'],
    'pk.cnic' => ['pk.cnic', Cnic::class, '/\A12345[0-9]{7}[1-9]\z/D'],
    'pk.ntn' => ['pk.ntn', Ntn::class, '/\A[0-9]{7}\z/D'],
    'py.cedula' => ['py.cedula', Cedula::class, '/\A[1-9][0-9]{6}\z/D'],
    'us.ptin' => ['us.ptin', Ptin::class, '/\AP(?!00000000|99999999)[0-9]{8}\z/D'],
]);

it('reproduces independent field endpoints, interior values and seed sweeps', function (string $id, string $class, string $grammar): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $expected = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR)['profiles'][$id];
    foreach ($expected['anchors'] as [$seed, $value]) {
        expect($class::check($value))->toBeNull();
        expect(Outcome::of(fn () => $class::fake(seed: $seed)->compact() === $value))->toBeTrue();
    }

    $digest = hash_init('sha256');
    for ($seed = 0; $seed < 2000; $seed++) {
        $number = Outcome::of(fn () => $class::fake(seed: $seed));
        expect($number)->toBeInstanceOf($class);
        $value = $number->compact();
        expect(preg_match($grammar, $value))->toBe(1)
            ->and($class::check($value))->toBeNull();
        hash_update($digest, $value."\n");
    }
    expect(hash_final($digest))->toBe($expected['sweep_sha256']);
})->with('native structural fields');
