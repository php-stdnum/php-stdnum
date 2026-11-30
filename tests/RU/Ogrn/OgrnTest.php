<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\RU\Ogrn;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

it('accepts source-qualified EGRUL OGRN controls and preserves the exact field', function (): void {
    expect(class_exists(Ogrn::class))->toBeTrue();
    foreach (['1037700000030', '1037700000040', '1037700000029', '1037700000051', '1037700000106', '5037700000036', '5999900000039', '1000000000032', '1037700013020'] as $number) {
        expect(Ogrn::check($number))->toBeNull()
            ->and(Outcome::of(fn () => Ogrn::parse($number)->compact()))->toBe($number);
    }
    expect(Ogrn::corroboration())->toBe([Corroboration::Checksum]);
});

it('distinguishes EGRUL OGRN syntax, width and control failures', function (): void {
    expect(class_exists(Ogrn::class))->toBeTrue();
    foreach (['', '10377-00000030', ' 1037700000030', "1037700000030\n", '10377000000A0', '１０３７７００００００３０'] as $number) {
        expect(Ogrn::check($number))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (['103770000003', '10377000000300', '303770000000002'] as $number) {
        expect(Ogrn::check($number))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['0000000000033', '2000000000031', '3037700000038', '4037700000037', '6037700000035', '7037700000034', '8037700000033', '9037700000032'] as $number) {
        expect(Ogrn::check($number))->toBe(GenericInvalidReason::InvalidComponent);
    }
    foreach (['1037700000031', '1037700000041', '5037700000037'] as $number) {
        expect(Ogrn::check($number))->toBe(GenericInvalidReason::InvalidChecksum);
    }
});

it('protects all native EGRUL OGRN disclosure surfaces', function (): void {
    expect(class_exists(Ogrn::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Ogrn::class, '1037700000030', '1037700000030', '1037700000031', GenericInvalidReason::InvalidChecksum)))->toBeNull();
});

it('matches the independently calculated EGRUL OGRN generator anchors', function (): void {
    expect(class_exists(Ogrn::class))->toBeTrue();
    foreach ([0 => '1037726642920', 1 => '1037762707399', 42 => '1037760110376', -1 => '1037789642263', 23 => '1037709272270', 14056 => '1037700007168'] as $seed => $canonical) {
        expect(Outcome::of(fn () => Ogrn::fake(seed: $seed)->compact()))->toBe($canonical)
            ->and(Outcome::of(fn () => Ogrn::fake(seed: $seed, now: new DateTimeImmutable('1888-08-08'))->value()))->toBe($canonical);
    }
    mt_srand(101);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(101);
    $random = Outcome::of(fn () => Ogrn::fake()->value());
    expect($random)->toBeString()->toBe(Outcome::of(fn () => Ogrn::fake(seed: $seed)->value()))->and(mt_rand())->toBe($next);
});
