<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BA\InvalidPostanskiBrojException;
use Stdnum\BA\PostanskiBroj;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('reads the Bosnian and Herzegovinian postcode and retains its canonical text', function (): void {
    expect(class_exists(PostanskiBroj::class))->toBeTrue();
    foreach (['71000', '71 000'] as $input) {
        $code = PostanskiBroj::parse($input);
        expect($code->value())->toBe('71000')
            ->and($code->compact())->toBe('71000')
            ->and($code->format())->toBe('71000')
            ->and($code->format(PostalFormat::Separated))->toBe('71000')
            ->and($code->format(PostalFormat::Masked))->toBe('*****')
            ->and((string) $code)->toBe('71000')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('71000');
    }
    // Source specimens and unallocated lexical boundaries are documented in Bosnian and Herzegovinian postcode.
    foreach (['75411', '75101', '71122', '78000', '88125', '00000', '99999'] as $value) {
        expect(PostanskiBroj::check($value))->toBeNull();
    }
    expect(PostanskiBroj::corroboration())->toBe([]);
});

it('reports the Bosnian and Herzegovinian postcode rejection reasons', function (): void {
    expect(class_exists(PostanskiBroj::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['BA-71000', '71-000', '7 1000', '71O00', '', '１２３４', "71000\n"]],
        [GenericInvalidReason::InvalidLength, ['7100', '710000']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(PostanskiBroj::check($input))->toBe($reason)
                ->and(PostanskiBroj::isValid($input))->toBeFalse()
                ->and(PostanskiBroj::tryParse($input))->toBeNull();
            expect(fn () => PostanskiBroj::parse($input))->toThrow(InvalidPostanskiBrojException::class);
        }
    }
});

it('reproduces the Bosnian and Herzegovinian postcode generation boundaries and seeds', function (): void {
    expect(class_exists(PostanskiBroj::class))->toBeTrue();
    foreach ([0 => '71121', 42 => '71123', -42 => '71120', 7 => '71120', 4 => '71125'] as $seed => $expected) {
        expect(PostanskiBroj::fake(seed: $seed)->compact())->toBe($expected)
            ->and(PostanskiBroj::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(PostanskiBroj::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
