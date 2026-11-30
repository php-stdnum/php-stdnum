<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\TR\Vkn;

it('recognizes sourced Turkish ten-digit VKN representations and retains canonical text', function (): void {
    foreach (['1230005284', '3900383669', '0010000000', '9990000009', '1230005289'] as $value) {
        expect(Vkn::check($value))->toBeNull()->and(Outcome::of(fn () => Vkn::parse($value)->value()))->toBe($value);
    }
    expect(Vkn::corroboration())->toBe([]);
    expect(is_subclass_of(Vkn::class, Fakeable::class))->toBeTrue();
});

it('distinguishes Turkish ten-digit VKN grammar, width and qualified component failures', function (): void {
    foreach (['', '１２３０００５２８４', 'TR1230005284', '123-0005284', '123000528A', ' 1230005284'] as $value) {
        expect(Vkn::check($value))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (['123000528', '12300052840'] as $value) {
        expect(Vkn::check($value))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['0000005284', '0009999999'] as $value) {
        expect(Vkn::check($value))->toBe(GenericInvalidReason::InvalidComponent);
    }
});

it('protects all native Turkish ten-digit VKN disclosure surfaces', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Vkn::class, '1230005284', '1230005284', '123000528A', GenericInvalidReason::InvalidFormat)))->toBeNull();
});
