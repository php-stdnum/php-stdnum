<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\US\InvalidPassportException;
use Stdnum\US\Passport;

it('accepts published fictional US book examples and algorithmically constructed boundaries', function (): void {
    // E00007734: State Department NGP SPECIMEN; 123456789: 8 FAM 505.2-14;
    // B9876543: PA Guide for I-9 Verifiers, revised 2023-07-28, p5.
    foreach (['E00007734', '123456789', 'B9876543', '000000000', '999999999', 'A00000000', 'Z99999999', 'A0000000', 'Z9999999', 'C00000000', 'I00000000', 'O00000000'] as $raw) {
        expect(Passport::parse($raw)->value())->toBe($raw)->and(Passport::isValid($raw))->toBeTrue()
            ->and(Passport::check($raw))->toBeNull()->and(Passport::tryParse($raw)?->compact())->toBe($raw);
    }
});

it('accepts every alphabetic prefix and decimal position without inventing allocation or checksum restrictions', function (): void {
    foreach (str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ') as $prefix) {
        foreach ([7, 8] as $digits) {
            $raw = $prefix.str_repeat('0', $digits);
            expect(Passport::parse($raw)->compact())->toBe($raw);
        }
    }
    foreach (['000000000', 'A00000000', 'A0000000'] as $base) {
        for ($position = ctype_digit($base[0]) ? 0 : 1; $position < strlen($base); $position++) {
            foreach (str_split('0123456789') as $digit) {
                $raw = substr_replace($base, $digit, $position, 1);
                expect(Passport::isValid($raw))->toBeTrue()->and(Passport::parse($raw)->value())->toBe($raw);
            }
        }
    }
});

it('distinguishes unsupported widths from lexical errors and preserves the separate resource refusal', function (): void {
    foreach (['0', '123456', '1234567', 'A123456', 'A123456789', '1234567890', str_repeat('0', 128)] as $raw) {
        expect(Passport::check($raw))->toBe(GenericInvalidReason::InvalidLength)
            ->and(Passport::isValid($raw))->toBeFalse()->and(Passport::tryParse($raw))->toBeNull();
    }
    foreach ([str_repeat('0', 129), str_repeat(' ', 129), str_repeat('A', 4096)] as $raw) {
        expect(Passport::check($raw))->toBe(InputRejection::TooLarge)
            ->and(Passport::isValid($raw))->toBeFalse()->and(Passport::tryParse($raw))->toBeNull();
    }
});

it('reports malformed original alphabet before width under the shared reason taxonomy', function (): void {
    foreach (['', ' ', "\t", ' A12345678', "A12345678\n", 'A12-345678', 'A12/345678',
        'A12.345678', 'A12,345678', 'a123456789', 'Ａ12345678', 'A１２３４５６７８'] as $raw) {
        expect(Passport::check($raw))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Passport::isValid($raw))->toBeFalse()->and(Passport::tryParse($raw))->toBeNull();
    }
});

it('rejects ASCII and Unicode representation changes rather than normalizing a different supplied value', function (): void {
    foreach (['12345678', 'a12345678', 'a1234567', 'AA1234567', '12345678A', '1234567A',
        'A123456<', 'A123456*', 'A123456?', 'A123456-', 'A123456/', 'A123456.', 'A123456,',
        'A123456 ', "A123456\t", "A123456\0", "A123456\n", "A123456\r", "A123456\x80", "A123456\xff",
        'Ａ123456', 'A１２34', 'A١٢٣45', "A12345\u{00A0}"] as $raw) {
        // The malformed UTF-8/Unicode cases deliberately occupy 8 or 9 bytes.
        expect(in_array(strlen($raw), [8, 9], true))->toBeTrue()
            ->and(Passport::check($raw))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Passport::tryParse($raw))->toBeNull()->and(Passport::isValid($raw))->toBeFalse();
        foreach (['__construct', 'parse'] as $method) {
            try {
                $method === '__construct' ? new Passport($raw) : Passport::parse($raw);
                test()->fail('An unsupported national-number representation must be rejected.');
            } catch (InvalidPassportException $exception) {
                expect($exception->reason)->toBe(GenericInvalidReason::InvalidFormat)->and($exception->value)->toBe('[redacted]')
                    ->and($exception->getMessage())->not->toBeEmpty()->and($exception->getMessage())->not->toContain($raw);
            }
        }
    }
});

it('declares a sensitive document and person facet with no corroboration beyond format', function (): void {
    $class = new ReflectionClass(Passport::class);
    $metadata = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue()
        ->and(is_subclass_of(Passport::class, SensitiveIdentifier::class))->toBeTrue()
        ->and(is_subclass_of(Passport::class, Detectable::class))->toBeTrue()
        ->and(is_subclass_of(Passport::class, Fakeable::class))->toBeTrue()
        ->and($metadata->iso)->toBe(Iso::US)->and($metadata->kind)->toBe(Kind::Document)
        ->and($metadata->kinds())->toBe([Kind::Document, Kind::Person])
        ->and(Passport::corroboration())->toBe([]);
});
