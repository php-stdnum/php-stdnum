<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BY\Unp;
use Stdnum\CO\Nit;
use Stdnum\Contract\BranchCorroborated;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Fakeable;
use Stdnum\ES\Cups;
use Stdnum\ES\CupsProfile;
use Stdnum\EU\EcNumber;
use Stdnum\IL\Hp;
use Stdnum\ME\Pib;
use Stdnum\NZ\BankAccount;
use Stdnum\PY\Ruc;
use Stdnum\PY\RucFormat;
use Stdnum\RU\Inn;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\ZA\Tin;

dataset('bounded arithmetic generator', [
    'by.unp' => ['by.unp', Unp::class],
    'co.nit' => ['co.nit', Nit::class],
    'es.cups' => ['es.cups', Cups::class],
    'eu.ecnumber' => ['eu.ecnumber', EcNumber::class],
    'il.hp' => ['il.hp', Hp::class],
    'me.pib' => ['me.pib', Pib::class],
    'nz.bank_account' => ['nz.bank_account', BankAccount::class],
    'py.ruc' => ['py.ruc', Ruc::class],
    'ru.inn' => ['ru.inn', Inn::class],
    'za.tin' => ['za.tin', Tin::class],
]);

function boundedArithmeticWire(object $number): string
{
    $body = $number->compact();
    if ($number instanceof Ruc) {
        return $number->format(RucFormat::Separated);
    }
    if ($number instanceof Nit) {
        // Only the body is stored. Recover the unique accepted detached DIAN verifier.
        $accepted = [];
        foreach (range(0, 9) as $digit) {
            $candidate = $body.'-'.$digit;
            if (Nit::check($candidate) === null) {
                $accepted[] = $candidate;
            }
        }
        expect(count($accepted))->toBe(1);

        return $accepted[0];
    }

    return $body;
}

it('constructs the independent arithmetic boundaries with the specified control and class', function (string $id, string $class): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $fixture = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($fixture['rows'][$id]['anchors'] as [$seed, $expected]) {
        $number = Outcome::of(fn () => $class::fake(seed: $seed));
        expect($number)->toBeInstanceOf($class);
        $wire = boundedArithmeticWire($number);
        expect($wire === $expected)->toBeTrue()
            ->and($class::check($wire))->toBeNull()
            ->and($class::tryParse($wire)?->compact() === $number->compact())->toBeTrue();
        if ($number instanceof Cups) {
            expect(Cups::check($wire, CupsProfile::Electricity))->toBeNull();
        }
        if ($number instanceof BranchCorroborated) {
            expect($number->corroborations())->toBe([Corroboration::Checksum]);
        }
    }
})->with('bounded arithmetic generator');

it('matches the independently constructed stream across the arithmetic generation domain', function (string $id, string $class): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $fixture = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $seeds = [...range(0, 1999), ...$fixture['additional_seeds']];
    expect(count($seeds))->toBe($fixture['seed_count']);
    $stream = hash_init('sha256');
    foreach ($seeds as $seed) {
        $number = Outcome::of(fn () => $class::fake(seed: $seed));
        expect($number)->toBeInstanceOf($class);
        $wire = boundedArithmeticWire($number);
        expect($class::check($wire))->toBeNull();
        hash_update($stream, $wire."\n");
    }
    expect(hash_final($stream))->toBe($fixture['rows'][$id]['sha256']);
})->with('bounded arithmetic generator');
