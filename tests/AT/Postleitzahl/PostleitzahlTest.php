<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AT\InvalidPostleitzahlException;
use Stdnum\AT\Postleitzahl;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('parses Austrian routing zones with their source-backed presentation', function (): void {
    // Operator examples and synthetic boundaries from Austrian Postleitzahl.
    expect(class_exists(Postleitzahl::class))->toBeTrue();
    foreach ([
        ['1220', '1220'],
        ['1011', '1011'],
        ['3741', '3741'],
        ['1000', '1000'],
        ['1502', '1502'],
        ['9999', '9999'],
    ] as [$canonical, $printed]) {
        foreach ([$canonical, $printed] as $input) {
            $postal = Postleitzahl::parse($input);
            expect($postal->value())->toBe($canonical)
                ->and($postal->compact())->toBe($canonical)
                ->and((string) $postal)->toBe($canonical)
                ->and($postal->format())->toBe($canonical)
                ->and($postal->format(PostalFormat::Separated))->toBe($printed)
                ->and($postal->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
                ->and(json_decode(json_encode($postal, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR))->toBe($canonical)
                ->and(Postleitzahl::isValid($input))->toBeTrue()
                ->and(Postleitzahl::tryParse($input)?->compact())->toBe($canonical)
                ->and(Postleitzahl::check($input))->toBeNull();
        }
    }
    expect(Postleitzahl::corroboration())->toBe([]);
});

it('reports exact Austrian routing zones input and rejection boundaries', function (): void {
    expect(class_exists(Postleitzahl::class))->toBeTrue();
    foreach ([
        ['A122', GenericInvalidReason::InvalidFormat],
        ['A-1220', GenericInvalidReason::InvalidFormat],
        ['1 220', GenericInvalidReason::InvalidFormat],
        ['1220 ', GenericInvalidReason::InvalidFormat],
        ['１２２０', GenericInvalidReason::InvalidFormat],
        ['', GenericInvalidReason::InvalidFormat],
        ['122', GenericInvalidReason::InvalidLength],
        ['11220', GenericInvalidReason::InvalidLength],
        ['0000', GenericInvalidReason::InvalidComponent],
        ['0999', GenericInvalidReason::InvalidComponent],
        [str_repeat('!', 129), InputRejection::TooLarge],
    ] as [$input, $reason]) {
        expect(Postleitzahl::check($input))->toBe($reason)
            ->and(Postleitzahl::tryParse($input))->toBeNull()
            ->and(Postleitzahl::isValid($input))->toBeFalse();
        try {
            Postleitzahl::parse($input);
            $this->fail('Expected a typed postal-code exception.');
        } catch (InvalidPostleitzahlException $exception) {
            expect($exception->reason)->toBe($reason);
            if (strlen($input) <= 16) {
                expect($exception->value)->toBe($input);
            }
        }
    }
});

it('reproduces the synthetic Austrian routing zones independent seeded vectors', function (): void {
    expect(class_exists(Postleitzahl::class))->toBeTrue();
    foreach ([0 => '3397', 42 => '6409', -42 => '1797', 45196 => '9999'] as $seed => $expected) {
        expect(Postleitzahl::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postleitzahl::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected);
    }
});
