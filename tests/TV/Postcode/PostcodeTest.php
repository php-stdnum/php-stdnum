<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Postal\PostalFormat;
use Stdnum\TV\InvalidPostcodeException;
use Stdnum\TV\Postcode;

it('identifies the Tuvaluan postcode and its detection evidence', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $attributes = (new ReflectionClass(Postcode::class))->getAttributes(NumberType::class);
    expect($attributes)->toHaveCount(1);
    $metadata = $attributes[0]->newInstance();
    expect($metadata->iso)->toBe(Iso::TV)
        ->and($metadata->kind)->toBe(Kind::PostalRouting)
        ->and($metadata->name)->toBe('Tuvaluan postcode')
        ->and($metadata->localName)->toBe('Postcode')
        ->and($metadata->id)->toBe('tv.postcode')
        ->and(Postcode::corroboration())->toBe([])
        ->and(is_subclass_of(InvalidPostcodeException::class, \Stdnum\InvalidNumberException::class))->toBeTrue();
});

it('parses official Tuvaluan postcode examples and structural boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach (['TUV150', 'TUV120', 'TUV710', 'tuv150', 'TuV001', 'TUV000', 'TUV999'] as $input) {
        $expected = strtoupper($input);
        $value = Postcode::parse($input);
        expect($value->compact())->toBe($expected)
            ->and($value->value())->toBe($expected)
            ->and($value->format())->toBe($expected)
            ->and($value->format(PostalFormat::Separated))->toBe($expected)
            ->and($value->format(PostalFormat::Masked))->toBe('******')
            ->and((string) $value)->toBe($expected)
            ->and(json_decode(json_encode($value, JSON_THROW_ON_ERROR)))->toBe($expected)
            ->and(Postcode::check($input))->toBeNull();
    }
});

it('distinguishes malformed Tuvaluan postcode inputs and their reasons', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidFormat, ['', 'TUV', '150', 'TU150', 'FUV150', 'TUV 150', 'TUV-150', 'TUV15A', 'TUV１５０', "TUV150\n"]],
        [GenericInvalidReason::InvalidLength, ['TUV15', 'TUV0150']],
        [InputRejection::TooLarge, [str_repeat('9', 129)]],
    ] as [$reason, $inputs]) {
        foreach ($inputs as $input) {
            expect(Postcode::check($input))->toBe($reason)
                ->and(Postcode::isValid($input))->toBeFalse()
                ->and(Postcode::tryParse($input))->toBeNull()
                ->and(fn () => Postcode::parse($input))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('generates the Tuvaluan postcode seed vectors including each endpoint', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    // Independently calculated from the first JavaScript mulberry32 draw.
    foreach ([0 => 'TUV126', 42 => 'TUV160', -42 => 'TUV108', 35 => 'TUV100', 43 => 'TUV199'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('@0'))->value())->toBe($expected);
    }
});
