<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\KR\Rrn;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

beforeEach(function (): void {
    expect(class_exists(Rrn::class))->toBeTrue();
});

it('reads the official illustrative RRN and modern random suffixes without a legacy check digit', function (): void {
    // The Gangwon 2024 civil-service manual, printed page 191, illustrates the old suffix.
    foreach (['140615-3001434', '140615-3001435', '140615-3000000', '140615-3999999'] as $input) {
        expect(Rrn::check($input))->toBeNull()
            ->and(Outcome::of(fn () => Rrn::parse($input)->compact()))->toBe(str_replace('-', '', $input));
    }
    expect(Rrn::corroboration())->toBe([Corroboration::EmbeddedDate])
        ->and(method_exists(Rrn::class, 'fake'))->toBeFalse();
});

it('resolves the six citizen century indicators and checks the encoded civil day', function (): void {
    // Page 192 gives all six century codes. Each synthetic boundary distinguishes a century change.
    foreach (['0' => 1800, '9' => 1800, '1' => 1900, '2' => 1900, '3' => 2000, '4' => 2000] as $code => $year) {
        $value = '010102'.$code.'012345';
        $day = new DateTimeImmutable(($year + 1).'-01-02T00:00:00+14:00');
        $before = $day->modify('-1 day');
        expect(Rrn::check($value, now: $before))->toBe(Reason::InvalidDate)
            ->and(Rrn::tryParse($value, now: $before))->toBeNull()
            ->and(Rrn::isValid($value, now: $before))->toBeFalse()
            ->and(Rrn::isValid($value, now: $day))->toBeTrue()
            ->and(Outcome::of(fn () => Rrn::parse($value, now: $day)->value()))->toBe($value);
    }

    foreach (['0002291000000', '0002299000000', '0102293000000', '2413003000000', '2404313000000', '2401003000000'] as $value) {
        expect(Rrn::check($value))->toBe(Reason::InvalidDate);
    }
    expect(Rrn::check('0002294000000'))->toBeNull();
    foreach (['5', '6', '7', '8'] as $code) {
        expect(Rrn::check('000229'.$code.'000000'))->toBe(Reason::InvalidComponent);
    }
});

it('bounds both Korean RRN presentations and protects stored and raw value surfaces', function (): void {
    foreach (['', '140615—3001434', '140615 3001434', '14-06153001434', '140615--3001434', '140615-300143', '140615-30014344', '140615-300143A', '140615300143A', '１４０６１５３００１４３４', "1406153001434\n"] as $bad) {
        expect(Rrn::check($bad))->toBe(Reason::InvalidFormat);
    }
    foreach (['140615300143', '14061530014344', str_repeat('0', 128)] as $bad) {
        expect(Rrn::check($bad))->toBe(Reason::InvalidLength);
    }
    expect(Rrn::check(str_repeat('!', 129)))->toBe(InputRejection::TooLarge);
    expect(Outcome::of(fn () => Disclosure::verify(Rrn::class, '1406153001434', '140615-3001434', '140615-300143A', Reason::InvalidFormat)))->toBeNull();
});
