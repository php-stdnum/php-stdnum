<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CN\Uscc;
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

it('recognizes sourced Chinese USCC representations and retains canonical text', function (): void {
    foreach (['91350100M000100Y43', '913501000000001660', '91350100000000465X', '91350100000000043Y', '91350100000000000H', '9135010000000006XH', '91350100A9T0XU7Y3A', '9A350100123456788W', '91350100123456788Q', '12100000444885399T'] as $value) {
        expect(Uscc::check($value))->toBeNull()->and(Outcome::of(fn () => Uscc::parse($value)->value()))->toBe($value);
    }
    expect(Uscc::corroboration())->toBe([Corroboration::Checksum]);
});

it('distinguishes Chinese USCC grammar, width and qualified component failures', function (): void {
    foreach (['', '91350A00M000100Y43', '91A50100M000100Y43', '9135010AM000100Y43', '91350100M00010OY43', '91350100m000100Y43', '91350100M000100Y4-', ' 91350100M000100Y43', '91350100M000100Y4Ｗ'] as $value) {
        expect(Uscc::check($value))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (['91350100M000100Y4', '91350100M000100Y430'] as $value) {
        expect(Uscc::check($value))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['91350100M000100Y44', '91350100M000100Y56'] as $value) {
        expect(Uscc::check($value))->toBe(GenericInvalidReason::InvalidChecksum);
    }
});

it('protects all native Chinese USCC disclosure surfaces', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Uscc::class, '91350100M000100Y43', '91350100M000100Y43', '91350100M000100Y44', GenericInvalidReason::InvalidChecksum)))->toBeNull();
});

it('reproduces independent Chinese USCC corporate-only generator anchors', function (): void {
    foreach ([0 => '91350100202145662Q', 1 => '91350100605992671C', 42 => '9135010064861526X6', -1 => '91350100817985641C'] as $seed => $canonical) {
        expect(Outcome::of(fn () => Uscc::fake(seed: $seed)->compact()))->toBe($canonical)
            ->and(Outcome::of(fn () => Uscc::fake(seed: $seed, now: new DateTimeImmutable('1888-08-08'))->value()))->toBe($canonical);
    }
    mt_srand(101);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(101);
    $random = Outcome::of(fn () => Uscc::fake()->value());
    expect($random)->toBeString()->toBe(Outcome::of(fn () => Uscc::fake(seed: $seed)->value()))->and(mt_rand())->toBe($next);
});
