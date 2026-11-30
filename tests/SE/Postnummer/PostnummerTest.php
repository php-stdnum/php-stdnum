<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;
use Stdnum\SE\InvalidPostnummerException;
use Stdnum\SE\Postnummer;

it('parses Swedish routing areas with their source-backed presentation', function (): void {
    // Operator examples and synthetic boundaries from Swedish postnummer.
    expect(class_exists(Postnummer::class))->toBeTrue();
    foreach ([
        ['12345', '123 45'],
        ['11181', '111 81'],
        ['12035', '120 35'],
        ['20701', '207 01'],
        ['98999', '989 99'],
        ['32000', '320 00'],
        ['48999', '489 99'],
        ['49000', '490 00'],
        ['99999', '999 99'],
    ] as [$canonical, $printed]) {
        foreach ([$canonical, $printed] as $input) {
            $postal = Postnummer::parse($input);
            expect($postal->value())->toBe($canonical)
                ->and($postal->compact())->toBe($canonical)
                ->and((string) $postal)->toBe($canonical)
                ->and($postal->format())->toBe($canonical)
                ->and($postal->format(PostalFormat::Separated))->toBe($printed)
                ->and($postal->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
                ->and(json_decode(json_encode($postal, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR))->toBe($canonical)
                ->and(Postnummer::isValid($input))->toBeTrue()
                ->and(Postnummer::tryParse($input)?->compact())->toBe($canonical)
                ->and(Postnummer::check($input))->toBeNull();
        }
    }
    expect(Postnummer::corroboration())->toBe([]);
});

it('reports exact Swedish routing areas input and rejection boundaries', function (): void {
    expect(class_exists(Postnummer::class))->toBeTrue();
    foreach ([
        ['12 345', GenericInvalidReason::InvalidFormat],
        ['123  45', GenericInvalidReason::InvalidFormat],
        ['123-45', GenericInvalidReason::InvalidFormat],
        ['SE-123 45', GenericInvalidReason::InvalidFormat],
        ['123 45 ', GenericInvalidReason::InvalidFormat],
        ['１２３４５', GenericInvalidReason::InvalidFormat],
        ['', GenericInvalidReason::InvalidFormat],
        ['2345', GenericInvalidReason::InvalidLength],
        ['123456', GenericInvalidReason::InvalidLength],
        ['01234', GenericInvalidReason::InvalidComponent],
        ['000 00', GenericInvalidReason::InvalidComponent],
        [str_repeat('!', 129), InputRejection::TooLarge],
    ] as [$input, $reason]) {
        expect(Postnummer::check($input))->toBe($reason)
            ->and(Postnummer::tryParse($input))->toBeNull()
            ->and(Postnummer::isValid($input))->toBeFalse();
        try {
            Postnummer::parse($input);
            $this->fail('Expected a typed postal-code exception.');
        } catch (InvalidPostnummerException $exception) {
            expect($exception->reason)->toBe($reason);
            if (strlen($input) <= 16) {
                expect($exception->value)->toBe($input);
            }
        }
    }
});

it('reproduces the synthetic Swedish routing areas independent seeded vectors', function (): void {
    expect(class_exists(Postnummer::class))->toBeTrue();
    foreach ([0 => '33712', 42 => '63498', -42 => '17888', 45196 => '98999'] as $seed => $expected) {
        expect(Postnummer::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postnummer::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected);
    }
});
