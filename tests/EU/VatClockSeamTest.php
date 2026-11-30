<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BG\Vat as BgVat;
use Stdnum\CZ\Vat as CzVat;
use Stdnum\EU\Vat as EuVat;
use Stdnum\LV\Vat as LvVat;

/*
 * The reference-instant seam of the EU VAT dispatcher and of the BG/CZ/LV
 * fromNationalNumber entries.
 *
 * The dispatcher routed BG/CZ/LV VAT to national validators whose personal-code
 * branches validate a birth date, but EU\Vat accepted no reference instant and
 * fromNationalNumber dropped the `$now` its own constructor accepts — so an EU
 * VAT of those forms could not be pinned and read the wall clock instead. EU\Vat
 * now accepts `?DateTimeImmutable $now` on every entry point and forwards it to
 * the date-bearing delegates (TemporalNationalVatNumber); date-free delegates
 * take the plain entry.
 */

it('EU\Vat and its date-bearing delegates expose the reference-instant seam', function (): void {
    expect((new ReflectionMethod(EuVat::class, '__construct'))->getNumberOfParameters())->toBe(2)
        ->and((string) (new ReflectionMethod(EuVat::class, '__construct'))->getParameters()[1]->getType())->toBe('?DateTimeImmutable')
        ->and((new ReflectionMethod(EuVat::class, 'check'))->getNumberOfParameters())->toBe(2)
        ->and((new ReflectionMethod(BgVat::class, 'fromNationalNumber'))->getNumberOfParameters())->toBe(2)
        ->and((new ReflectionMethod(CzVat::class, 'fromNationalNumber'))->getNumberOfParameters())->toBe(2)
        ->and((new ReflectionMethod(LvVat::class, 'fromNationalNumber'))->getNumberOfParameters())->toBe(2);
});

it('the dispatcher forwards the instant to a delegate whose date it validates', function (string $vat): void {
    // Each embeds a personal code with a birth date after 1970 and before 2026, so
    // the delegate's future-birth-date rule check flips the whole EU VAT valid/invalid on the
    // injected instant — proof the dispatcher threaded it rather than the clock.
    $before = new DateTimeImmutable('1970-01-01', new DateTimeZone('UTC'));
    $after = new DateTimeImmutable('2026-01-01', new DateTimeZone('UTC'));

    expect(EuVat::isValid($vat, $before))->toBeFalse()
        ->and(EuVat::isValid($vat, $after))->toBeTrue()
        // Deterministic per instant — the reason is the delegate's future-date one.
        ->and(EuVat::check($vat, $before))->not->toBeNull()
        ->and(EuVat::check($vat, $after))->toBeNull();
})->with([
    'CZ personal-code VAT' => ['CZ7103194175'],
    'LV personal-code VAT' => ['LV16117512867'],
]);

it('a date-free delegate is unaffected by the injected instant', function (): void {
    // A German VAT carries no date: valid regardless of the reference.
    $de = 'DE891132456';

    expect(EuVat::isValid($de, new DateTimeImmutable('1900-01-01', new DateTimeZone('UTC'))))->toBeTrue()
        ->and(EuVat::isValid($de, new DateTimeImmutable('2200-01-01', new DateTimeZone('UTC'))))->toBeTrue();
});
