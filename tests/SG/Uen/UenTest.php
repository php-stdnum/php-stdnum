<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\SG\Uen;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;

it('recognizes sourced Singaporean UEN representations and retains canonical text', function (): void {
    foreach (['T09LL0001B', '12345678A', '199012345X', 'T18PF1111P', '53499999V', '201800800K', 'R00A00000Z', 'S99X90001A', '00000001B', 'T09LL0001Z'] as $value) {
        expect(Uen::check($value))->toBeNull()->and(Uen::parse($value)->value())->toBe($value);
    }
    expect(Uen::corroboration())->toBe([]);
    expect(is_subclass_of(Uen::class, Fakeable::class))->toBeTrue();
});

it('distinguishes Singaporean UEN grammar, width and qualified component failures', function (): void {
    foreach (['', 'T09LL00011', 'A09LL0001B', 'T0XLL0001B', 'T091L0001B', 'T09LL000AB', 't09ll0001b', 'T09-LL0001B', 'T09LL0001Ｂ', ' T09LL0001B', '1234567AQ'] as $value) {
        expect(Uen::check($value))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (['1234567A', 'T09LL00010B'] as $value) {
        expect(Uen::check($value))->toBe(GenericInvalidReason::InvalidLength);
    }
});

it('protects all native Singaporean UEN disclosure surfaces', function (): void {
    Disclosure::verify(Uen::class, 'T09LL0001B', 'T09LL0001B', 'T09LL00011', GenericInvalidReason::InvalidFormat);
});
