<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\NL\InvalidPostcodeException;
use Stdnum\NL\Postcode;
use Stdnum\Postal\PostalFormat;

it('parses European Dutch postal field with their source-backed presentation', function (): void {
    // Operator examples and synthetic boundaries from PostNL postcode in the European Netherlands.
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([
        ['6832AM', '6832 AM'],
        ['1052MA', '1052 MA'],
        ['6880AC', '6880 AC'],
        ['1020BC', '1020 BC'],
        ['1000AA', '1000 AA'],
        ['9999ZZ', '9999 ZZ'],
        ['9001SB', '9001 SB'],
        ['9999SQ', '9999 SQ'],
        ['1001ST', '1001 ST'],
        ['2600FI', '2600 FI'],
    ] as [$canonical, $printed]) {
        foreach ([$canonical, $printed] as $input) {
            $postal = Postcode::parse($input);
            expect($postal->value())->toBe($canonical)
                ->and($postal->compact())->toBe($canonical)
                ->and((string) $postal)->toBe($canonical)
                ->and($postal->format())->toBe($canonical)
                ->and($postal->format(PostalFormat::Separated))->toBe($printed)
                ->and($postal->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
                ->and(json_decode(json_encode($postal, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR))->toBe($canonical)
                ->and(Postcode::isValid($input))->toBeTrue()
                ->and(Postcode::tryParse($input)?->compact())->toBe($canonical)
                ->and(Postcode::check($input))->toBeNull();
        }
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('reports exact European Dutch postal field input and rejection boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([
        ['6832 am', GenericInvalidReason::InvalidFormat],
        ['6832aM', GenericInvalidReason::InvalidFormat],
        ['6832  AM', GenericInvalidReason::InvalidFormat],
        ['6832-AM', GenericInvalidReason::InvalidFormat],
        ['6832A M', GenericInvalidReason::InvalidFormat],
        ['A832AM', GenericInvalidReason::InvalidFormat],
        ['6832A2', GenericInvalidReason::InvalidFormat],
        ['６８３２AM', GenericInvalidReason::InvalidFormat],
        ['', GenericInvalidReason::InvalidFormat],
        ['683AM', GenericInvalidReason::InvalidLength],
        ['68321AM', GenericInvalidReason::InvalidLength],
        ['0123AA', GenericInvalidReason::InvalidComponent],
        ['0001 AB', GenericInvalidReason::InvalidComponent],
        ['1234 SA', GenericInvalidReason::InvalidComponent],
        ['1234SD', GenericInvalidReason::InvalidComponent],
        ['1234 SS', GenericInvalidReason::InvalidComponent],
        [str_repeat('!', 129), InputRejection::TooLarge],
    ] as [$input, $reason]) {
        expect(Postcode::check($input))->toBe($reason)
            ->and(Postcode::tryParse($input))->toBeNull()
            ->and(Postcode::isValid($input))->toBeFalse();
        try {
            Postcode::parse($input);
            $this->fail('Expected a typed postal-code exception.');
        } catch (InvalidPostcodeException $exception) {
            expect($exception->reason)->toBe($reason);
            if (strlen($input) <= 16) {
                expect($exception->value)->toBe($input);
            }
        }
    }
});

it('reproduces the synthetic European Dutch postal field independent seeded vectors', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '3397AF', 42 => '6409LW', -42 => '1797GF', 28 => '4856ST', 74 => '2320SZ', 45196 => '9999DQ'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected);
    }
});
