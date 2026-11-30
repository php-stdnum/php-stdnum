<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\ES\InvalidPostalCodeException;
use Stdnum\ES\PostalCode;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('parses Spanish province codes with their source-backed presentation', function (): void {
    // Operator examples and synthetic boundaries from Spanish código postal.
    expect(class_exists(PostalCode::class))->toBeTrue();
    foreach ([
        ['09692', '09692'],
        ['45012', '45012'],
        ['29400', '29400'],
        ['01000', '01000'],
        ['50999', '50999'],
        ['51000', '51000'],
        ['52999', '52999'],
        ['38001', '38001'],
    ] as [$canonical, $printed]) {
        foreach ([$canonical, $printed] as $input) {
            $postal = PostalCode::parse($input);
            expect($postal->value())->toBe($canonical)
                ->and($postal->compact())->toBe($canonical)
                ->and((string) $postal)->toBe($canonical)
                ->and($postal->format())->toBe($canonical)
                ->and($postal->format(PostalFormat::Separated))->toBe($printed)
                ->and($postal->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
                ->and(json_decode(json_encode($postal, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR))->toBe($canonical)
                ->and(PostalCode::isValid($input))->toBeTrue()
                ->and(PostalCode::tryParse($input)?->compact())->toBe($canonical)
                ->and(PostalCode::check($input))->toBeNull();
        }
    }
    expect(PostalCode::corroboration())->toBe([Corroboration::RegionTable]);
});

it('reports exact Spanish province codes input and rejection boundaries', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    foreach ([
        ['09 692', GenericInvalidReason::InvalidFormat],
        ['ES-09692', GenericInvalidReason::InvalidFormat],
        ['09692 ', GenericInvalidReason::InvalidFormat],
        ['０９６９２', GenericInvalidReason::InvalidFormat],
        ['', GenericInvalidReason::InvalidFormat],
        ['9692', GenericInvalidReason::InvalidLength],
        ['009692', GenericInvalidReason::InvalidLength],
        ['00000', GenericInvalidReason::InvalidComponent],
        ['00001', GenericInvalidReason::InvalidComponent],
        ['53000', GenericInvalidReason::InvalidComponent],
        ['99999', GenericInvalidReason::InvalidComponent],
        [str_repeat('!', 129), InputRejection::TooLarge],
    ] as [$input, $reason]) {
        expect(PostalCode::check($input))->toBe($reason)
            ->and(PostalCode::tryParse($input))->toBeNull()
            ->and(PostalCode::isValid($input))->toBeFalse();
        try {
            PostalCode::parse($input);
            $this->fail('Expected a typed postal-code exception.');
        } catch (InvalidPostalCodeException $exception) {
            expect($exception->reason)->toBe($reason);
            if (strlen($input) <= 16) {
                expect($exception->value)->toBe($input);
            }
        }
    }
});

it('reproduces the synthetic Spanish province codes independent seeded vectors', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    foreach ([0 => '14854', 42 => '32257', -42 => '05608', 45196 => '52999'] as $seed => $expected) {
        expect(PostalCode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(PostalCode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected);
    }
});
