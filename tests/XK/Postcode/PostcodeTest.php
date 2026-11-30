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
use Stdnum\XK\InvalidPostcodeException;
use Stdnum\XK\Postcode;

it('parses Kosovo Post office codes and preserves synthetic five-digit boundaries', function (): void {
    // Kosovo postcode. The first four are operator-listed. The last three test syntax only.
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach (['10010', '20010', '50010', '70050', '00000', '00123', '99999'] as $text) {
        expect(Postcode::check($text))->toBeNull();
        $value = Postcode::parse($text);
        expect($value->value())->toBe($text)
            ->and($value->compact())->toBe($text)
            ->and($value->format())->toBe($text)
            ->and($value->format(PostalFormat::Separated))->toBe($text)
            ->and($value->format(PostalFormat::Masked))->toBe('*****')
            ->and((string) $value)->toBe($text)
            ->and(json_decode(json_encode($value, JSON_THROW_ON_ERROR)))->toBe($text);
    }
});

it('gives typed failures for malformed Kosovo postcodes', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidFormat, ['', 'XK10010', '10 010', '10-010', 'A0010', '１００１０', "10010\n"]],
        [GenericInvalidReason::InvalidLength, ['1001', '100100']],
        [InputRejection::TooLarge, [str_repeat('1', 129)]],
    ] as [$reason, $inputs]) {
        foreach ($inputs as $input) {
            expect(Postcode::check($input))->toBe($reason)
                ->and(Postcode::isValid($input))->toBeFalse()
                ->and(Postcode::tryParse($input))->toBeNull()
                ->and(fn () => Postcode::parse($input))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('uses the four independently sampled Kosovo Post office codes', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    // Independent JavaScript mulberry32 first draws, scaled to four choices.
    foreach ([0 => '20010', 42 => '50010', -42 => '10010', 4 => '70050'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('@0'))->value())->toBe($expected);
    }
});

it('declares the Kosovo routing field and its structural detection evidence', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $metadata = (new ReflectionClass(Postcode::class))->getAttributes(NumberType::class)[0]->newInstance();
    expect($metadata->iso)->toBe(Iso::XK)
        ->and($metadata->id)->toBe('xk.postcode')
        ->and($metadata->name)->toBe('Kosovo postcode')
        ->and($metadata->localName)->toBe('Kodi postar')
        ->and($metadata->kinds())->toBe([Kind::PostalRouting])
        ->and(Postcode::corroboration())->toBe([]);
});
