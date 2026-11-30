<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\Registry\Registry;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

dataset('bounded native Faker contracts', [
    'af.tin',
    'ao.nif',
    'ar.dni',
    'at.businessid',
    'at.tin',
    'aw.persoonsnummer',
    'az.fin',
    'az.voen',
    'bb.tin',
    'bg.pnf',
    'bh.vat',
    'bo.ci',
    'by.unp',
    'bz.tin',
    'ca.bc_phn',
    'ca.qst',
    'ck.rmd',
    'cl.rut',
    'cn.ric',
    'co.nit',
    'cr.cpf',
    'cr.cpj',
    'cr.dimex',
    'cr.passport',
    'cw.crib',
    'de.personalausweis',
    'do.ncf',
    'dz.nif',
    'ec.ruc',
    'ee.isikukood',
    'eg.tn',
    'es.cups',
    'eu.ecnumber',
    'fi.associationid',
    'fj.tin',
    'fo.vn',
    'fr.nif',
    'gb.upn',
    'gd.tin',
    'ge.nid',
    'gh.organisational_tin',
    'global.isil',
    'hk.hkid',
    'id.nik',
    'il.hp',
    'il.idnr',
    'in.din',
    'is.vsk',
    'jm.trn',
    'ke.pin',
    'li.peid',
    'me.jmbg',
    'me.pib',
    'mk.jmbg',
    'my.nric',
    'ng.jtb_tin',
    'ng.nin',
    'nl.onderwijsnummer',
    'no.kontonummer',
    'nz.bank_account',
    'om.vatin',
    'pe.ce',
    'pe.cui',
    'pk.cnic',
    'pk.ntn',
    'py.cedula',
    'py.ruc',
    'ro.onrc',
    'rs.jmbg',
    'ru.inn',
    'th.moa',
    'tt.bir',
    'tw.tax_code',
    'us.ptin',
    'uy.cedula',
    'za.idnr',
    'za.tin',
    'za.vat',
]);

it('preserves local seeds, the global seed draw, the reference clock and disclosure', function (string $id): void {
    $class = Registry::resolve($id)['class'];
    expect(is_a($class, Fakeable::class, true))->toBeTrue();
    $fixedClock = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    $clock = in_array($id, ['cn.ric', 'ee.isikukood', 'za.idnr'], true) ? $fixedClock : new class () extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('Dateless construction inspected its clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('Dateless construction inspected its clock.');
        }
    };
    foreach ([-42, 0, 42, 4294967338, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(4253);
        $untouched = [mt_rand(), mt_rand()];
        mt_srand(4253);
        $number = Outcome::of(fn () => $class::fake($seed, $clock));
        $wrapped = Outcome::of(fn () => $class::fake(seed: $seed & 0xFFFFFFFF, now: $clock));
        expect($number)->toBeInstanceOf($class)
            ->and($wrapped)->toBeInstanceOf($class)
            ->and($number->compact() === $wrapped->compact())->toBeTrue()
            ->and([mt_rand(), mt_rand()])->toBe($untouched);
    }

    foreach ([[], ['seed' => null], ['now' => $clock], [null, $clock]] as $arguments) {
        mt_srand(8701);
        $selected = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand()];
        mt_srand(8701);
        $number = Outcome::of(fn () => $class::fake(...$arguments));
        expect($number)->toBeInstanceOf($class)
            ->and([mt_rand(), mt_rand()])->toBe($expected);
        $replay = Outcome::of(fn () => $class::fake(seed: $selected, now: $arguments['now'] ?? $arguments[1] ?? null));
        expect($replay)->toBeInstanceOf($class)
            ->and($number->compact() === $replay->compact())->toBeTrue();
    }

    $raw = $number->compact();
    $protected = ! in_array($id, ['ee.isikukood', 'eu.ecnumber', 'fi.associationid', 'global.isil'], true);

    expect($number instanceof SensitiveIdentifier)->toBe($protected)
        ->and($class::check($raw))->toBeNull()
        ->and($number->format() === $raw)->toBeTrue()
        ->and((string) $number === $raw)->toBeTrue()
        ->and(json_decode(json_encode($number, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR) === $raw)->toBeTrue();
    if ($protected) {
        expect($number->__debugInfo())->toBe([])
            ->and(unserialize(serialize($number))->compact())->toBe($number->compact());
    }
})->with('bounded native Faker contracts');
