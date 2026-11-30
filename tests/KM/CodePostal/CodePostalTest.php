<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\KM\CodePostal;
use Stdnum\KM\InvalidCodePostalException;
use Stdnum\Postal\PostalFormat;

it('identifies the Comorian postal code and its detection evidence', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    $attributes = (new ReflectionClass(CodePostal::class))->getAttributes(NumberType::class);
    expect($attributes)->toHaveCount(1);
    $metadata = $attributes[0]->newInstance();
    expect($metadata->iso)->toBe(Iso::KM)
        ->and($metadata->kind)->toBe(Kind::PostalRouting)
        ->and($metadata->name)->toBe('Comorian postal code')
        ->and($metadata->localName)->toBe('Code postal')
        ->and($metadata->id)->toBe('km.code_postal')
        ->and(CodePostal::corroboration())->toBe([Corroboration::RegionTable])
        ->and(is_subclass_of(InvalidCodePostalException::class, \Stdnum\InvalidNumberException::class))->toBeTrue();
});

it('parses official Comorian postal code examples and structural boundaries', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    foreach (['99000', '99034', '99100', '99209', '99347', '99400', '99557', '99600', '99699'] as $input) {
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

it('distinguishes malformed Comorian postal code inputs and their reasons', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidFormat, ['', '99 3 47', '9934A', '９９３４７', "99000\n"]],
        [GenericInvalidReason::InvalidLength, ['9934', '993470', '9800']],
        [GenericInvalidReason::InvalidComponent, ['09347', '90347', '98347', '99700', '99801', '99999']],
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

it('generates the Comorian postal code seed vectors including each endpoint', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    // Independently calculated from the first JavaScript mulberry32 draw.
    foreach ([0 => '99186', 42 => '99420', -42 => '99062', 1216 => '99000', 43 => '99699'] as $seed => $expected) {
        expect(CodePostal::fake(seed: $seed)->compact())->toBe($expected)
            ->and(CodePostal::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('@0'))->value())->toBe($expected);
    }
});
