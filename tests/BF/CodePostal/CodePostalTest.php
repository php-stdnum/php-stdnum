<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\BF\CodePostal;
use Stdnum\BF\InvalidCodePostalException;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Postal\PostalFormat;

it('identifies the Burkinabè postal code and its detection evidence', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    $attributes = (new ReflectionClass(CodePostal::class))->getAttributes(NumberType::class);
    expect($attributes)->toHaveCount(1);
    $metadata = $attributes[0]->newInstance();
    expect($metadata->iso)->toBe(Iso::BF)
        ->and($metadata->kind)->toBe(Kind::PostalRouting)
        ->and($metadata->name)->toBe('Burkinabè postal code')
        ->and($metadata->localName)->toBe('Code postal')
        ->and($metadata->id)->toBe('bf.code_postal')
        ->and(CodePostal::corroboration())->toBe([])
        ->and(is_subclass_of(InvalidCodePostalException::class, \Stdnum\InvalidNumberException::class))->toBeTrue();
});

it('parses official Burkinabè postal code examples and structural boundaries', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    foreach (['10000', '10010', '70000', '91001', '00000', '99999'] as $input) {
        $expected = $input;
        $value = CodePostal::parse($input);
        expect($value->compact())->toBe($expected)
            ->and($value->value())->toBe($expected)
            ->and($value->format())->toBe($expected)
            ->and($value->format(PostalFormat::Separated))->toBe($expected)
            ->and($value->format(PostalFormat::Masked))->toBe('*****')
            ->and((string) $value)->toBe($expected)
            ->and(json_decode(json_encode($value, JSON_THROW_ON_ERROR)))->toBe($expected)
            ->and(CodePostal::check($input))->toBeNull();
    }
});

it('distinguishes malformed Burkinabè postal code inputs and their reasons', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidFormat, ['', '100 10', 'BF10010', '１２３４５', '1001A', "10000\n"]],
        [GenericInvalidReason::InvalidLength, ['1000', '100000']],
        [InputRejection::TooLarge, [str_repeat('9', 129)]],
    ] as [$reason, $inputs]) {
        foreach ($inputs as $input) {
            expect(CodePostal::check($input))->toBe($reason)
                ->and(CodePostal::isValid($input))->toBeFalse()
                ->and(CodePostal::tryParse($input))->toBeNull()
                ->and(fn () => CodePostal::parse($input))->toThrow(InvalidCodePostalException::class);
        }
    }
});

it('generates the Burkinabè postal code seed vectors including each endpoint', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    // Independently calculated from the first JavaScript mulberry32 draw.
    foreach ([0 => '10026', 42 => '10060', -42 => '10008', 35 => '10000', 43 => '10099'] as $seed => $expected) {
        expect(CodePostal::fake(seed: $seed)->compact())->toBe($expected)
            ->and(CodePostal::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('@0'))->value())->toBe($expected);
    }
});
