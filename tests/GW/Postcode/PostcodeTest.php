<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\GenericInvalidReason;
use Stdnum\GW\InvalidPostcodeException;
use Stdnum\GW\Postcode;
use Stdnum\InputRejection;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Postal\PostalFormat;

it('reads the Guinea-Bissau postcode independently of locality and box', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    // Guinea-Bissau postcode. UPU, ECOWAS branches and the EU delegation give the first six values.
    foreach (['1000', '1011', '5000', '6000', '9100', '1122', '0000', '0012', '9999'] as $text) {
        expect(Postcode::check($text))->toBeNull();
        $code = Postcode::parse($text);
        expect($code->value())->toBe($text)
            ->and($code->compact())->toBe($text)
            ->and($code->format())->toBe($text)
            ->and($code->format(PostalFormat::Separated))->toBe($text)
            ->and($code->format(PostalFormat::Masked))->toBe('****')
            ->and((string) $code)->toBe($text)
            ->and($code->jsonSerialize())->toBe($text);
    }
});

it('reports typed failures on malformed Guinea-Bissau routing text', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidFormat, ['', '10 00', '10-00', 'CP 359', '1122 Bissau', '１０００', "1000\n"]],
        [GenericInvalidReason::InvalidLength, ['10', '100', '10000']],
        [InputRejection::TooLarge, [str_repeat('1', 129)]],
    ] as [$reason, $inputs]) {
        foreach ($inputs as $text) {
            expect(Postcode::check($text))->toBe($reason)
                ->and(Postcode::isValid($text))->toBeFalse()
                ->and(Postcode::tryParse($text))->toBeNull()
                ->and(fn () => Postcode::parse($text))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('samples four witnessed Guinea-Bissau branches with the first portable draw', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    // Independent Mulberry32 first-draw indices are 1, 2, 0 and 3.
    foreach ([0 => '5000', 42 => '6000', -42 => '1000', 4 => '9100'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('@0'))->value())->toBe($expected);
    }
});

it('declares the Guinea-Bissau routing field and its detection evidence', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $field = (new ReflectionClass(Postcode::class))->getAttributes(NumberType::class)[0]->newInstance();
    expect($field->iso)->toBe(Iso::GW)
        ->and($field->id)->toBe('gw.postcode')
        ->and($field->name)->toBe('Guinea-Bissau postcode')
        ->and($field->localName)->toBe('Código postal')
        ->and($field->kinds())->toBe([Kind::PostalRouting])
        ->and(Postcode::corroboration())->toBe([]);
});
