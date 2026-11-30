<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Registry\Registry;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

dataset('source-scoped native controls', [
    'at.tin' => ['at.tin'],
    'bg.pnf' => ['bg.pnf'],
    'ca.bc_phn' => ['ca.bc_phn'],
    'cl.rut' => ['cl.rut'],
    'cr.dimex' => ['cr.dimex'],
    'cw.crib' => ['cw.crib'],
    'fr.nif' => ['fr.nif'],
    'gb.upn' => ['gb.upn'],
    'il.idnr' => ['il.idnr'],
    'nl.onderwijsnummer' => ['nl.onderwijsnummer'],
    'uy.cedula' => ['uy.cedula'],
    'az.voen' => ['az.voen'],
    'cr.cpf' => ['cr.cpf'],
    'cr.passport' => ['cr.passport'],
    'ec.ruc' => ['ec.ruc'],
    'ge.nid' => ['ge.nid'],
]);

it('constructs the independent source-scoped anchors and complete seed stream', function (string $id): void {
    $class = Registry::resolve($id)['class'];
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $fixture = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $row = $fixture['rows'][$id];
    foreach ($row['anchors'] as [$seed, $expected]) {
        $number = Outcome::of(fn () => $class::fake(seed: $seed));
        expect($number)->toBeInstanceOf($class)
            ->and($number->compact() === $expected)->toBeTrue()
            ->and($class::check($expected))->toBeNull()
            ->and($class::tryParse($expected)?->compact() === $expected)->toBeTrue();
    }
    $stream = hash_init('sha256');
    foreach ([...range(0, 1999), ...$fixture['additional_seeds']] as $seed) {
        $number = Outcome::of(fn () => $class::fake(seed: $seed));
        expect($number)->toBeInstanceOf($class);
        hash_update($stream, $number->compact()."\n");
    }
    expect(hash_final($stream))->toBe($row['sha256']);
})->with('source-scoped native controls');
