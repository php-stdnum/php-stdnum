<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AF\Tin as AfTin;
use Stdnum\AO\Nif as AoNif;
use Stdnum\AW\Persoonsnummer;
use Stdnum\BB\Tin as BbTin;
use Stdnum\BH\Vat as BhVat;
use Stdnum\BZ\Tin as BzTin;
use Stdnum\Contract\Fakeable;
use Stdnum\CR\Cpj;
use Stdnum\DO\Ncf;
use Stdnum\DZ\Nif as DzNif;
use Stdnum\EG\Tn;
use Stdnum\FJ\Tin as FjTin;
use Stdnum\FO\Vn;
use Stdnum\Global\Isil;
use Stdnum\JM\Trn;
use Stdnum\LI\Peid;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

dataset('bounded lexical profiles', [
    'af.tin' => ['af.tin', AfTin::class, '/\A[0-9]{10}\z/D'],
    'ao.nif' => ['ao.nif', AoNif::class, '/\A5[0-9]{9}\z/D'],
    'aw.persoonsnummer' => ['aw.persoonsnummer', Persoonsnummer::class, '/\A[0-9]{7}\z/D'],
    'bb.tin' => ['bb.tin', BbTin::class, '/\A1[0-9]{12}\z/D'],
    'bh.vat' => ['bh.vat', BhVat::class, '/\A20[0-9]{13}\z/D'],
    'bz.tin' => ['bz.tin', BzTin::class, '/\A[0-9]{6}\z/D'],
    'cr.cpj' => ['cr.cpj', Cpj::class, '/\A3101[0-9]{6}\z/D'],
    'do.ncf' => ['do.ncf', Ncf::class, '/\AB01(?!00000000)[0-9]{8}\z/D'],
    'dz.nif' => ['dz.nif', DzNif::class, '/\A[0-9]{15}\z/D'],
    'eg.tn' => ['eg.tn', Tn::class, '/\A[0-9]{9}\z/D'],
    'fj.tin' => ['fj.tin', FjTin::class, '/\A29[0-9]{8}\z/D'],
    'fo.vn' => ['fo.vn', Vn::class, '/\A[0-9]{6}\z/D'],
    'global.isil' => ['global.isil', Isil::class, '/\AKR-01011000000(?!000)[0-9]{3}\z/D'],
    'jm.trn' => ['jm.trn', Trn::class, '/\A0[0-9]{8}\z/D'],
    'li.peid' => ['li.peid', Peid::class, '/\A[1-9][0-9]{6}\z/D'],
]);

it('reproduces independent bounded lexical endpoints, interior values and seed sweep', function (string $id, string $class, string $grammar): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $expected = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR)[$id];
    foreach ($expected['vectors'] as [$seed, $value]) {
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
})->with('bounded lexical profiles');
