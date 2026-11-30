<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\TW\Ubn;

it('accepts source-qualified Taiwan UBN controls and preserves the exact field', function (): void {
    expect(class_exists(Ubn::class))->toBeTrue();
    foreach (['04595257', '04595252', '10458574', '10458575', '10458570', '10458579', '03732303', '00000206', '00000000', '00000005'] as $number) {
        expect(Ubn::check($number))->toBeNull()
            ->and(Outcome::of(fn () => Ubn::parse($number)->compact()))->toBe($number);
    }
    expect(Ubn::corroboration())->toBe([Corroboration::Checksum]);
});

it('distinguishes Taiwan UBN syntax, width and control failures', function (): void {
    expect(class_exists(Ubn::class))->toBeTrue();
    foreach (['', '0459-5257', ' 04595257', "04595257\n", '04595A57', '０４５９５２５７'] as $number) {
        expect(Ubn::check($number))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (['4595257', '004595257'] as $number) {
        expect(Ubn::check($number))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['04595251', '10458571', '10458572', '06100268', '99999999', '12345678', '87654321'] as $number) {
        expect(Ubn::check($number))->toBe(GenericInvalidReason::InvalidChecksum);
    }
});

it('protects all native Taiwan UBN disclosure surfaces', function (): void {
    expect(class_exists(Ubn::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Ubn::class, '04595257', '04595257', '04595251', GenericInvalidReason::InvalidChecksum)))->toBeNull();
});

it('matches the independently calculated Taiwan UBN generator anchors', function (): void {
    expect(class_exists(Ubn::class))->toBeTrue();
    foreach ([0 => '27376492', 1 => '63080322', 3 => '72302454', 5 => '69287710', 42 => '60509271', -1 => '89745833', 23 => '10179541', 14056 => '01007071'] as $seed => $canonical) {
        expect(Outcome::of(fn () => Ubn::fake(seed: $seed)->compact()))->toBe($canonical)
            ->and(Outcome::of(fn () => Ubn::fake(seed: $seed, now: new DateTimeImmutable('1888-08-08'))->value()))->toBe($canonical);
    }
    mt_srand(101);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(101);
    $random = Outcome::of(fn () => Ubn::fake()->value());
    expect($random)->toBeString()->toBe(Outcome::of(fn () => Ubn::fake(seed: $seed)->value()))->and(mt_rand())->toBe($next);
});
