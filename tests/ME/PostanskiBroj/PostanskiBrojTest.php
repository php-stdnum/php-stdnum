<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\ME\InvalidPostanskiBrojException;
use Stdnum\ME\PostanskiBroj;
use Stdnum\Postal\PostalFormat;

it('preserves the Montenegrin postcode field and its postal presentation', function (): void {
    expect(class_exists(PostanskiBroj::class))->toBeTrue();
    // Authority specimens and constructed lexical boundaries are identified in Montenegrin postcode.
    foreach ([
        ['81000', '81000', '81 000'],
        ['81 250', '81250', '81 250'],
        ['85000', '85000', '85 000'],
        ['80000', '80000', '80 000'],
        ['89999', '89999', '89 999'],
    ] as [$input, $canonical, $formatted]) {
        $code = PostanskiBroj::parse($input);
        expect($code->value())->toBe($canonical)
            ->and($code->compact())->toBe($canonical)
            ->and($code->format())->toBe($canonical)
            ->and($code->format(PostalFormat::Separated))->toBe($formatted)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
            ->and((string) $code)->toBe($canonical)
            ->and($code->jsonSerialize())->toBe($canonical);
    }
    expect(PostanskiBroj::corroboration())->toBe([]);
});

it('checks the Montenegrin postcode reason boundaries', function (): void {
    expect(class_exists(PostanskiBroj::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidLength, ['8100', '810000']],
        [GenericInvalidReason::InvalidFormat, ['81-000', '810 00']],
        [GenericInvalidReason::InvalidComponent, ['71000', '90000']],
        [GenericInvalidReason::InvalidFormat, ['', '１２３４', "81000\n"]],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(PostanskiBroj::check($input))->toBe($reason)
                ->and(PostanskiBroj::tryParse($input))->toBeNull();
            expect(fn () => PostanskiBroj::parse($input))->toThrow(InvalidPostanskiBrojException::class);
        }
    }
});

it('reproduces the independent Montenegrin postcode generation anchors', function (): void {
    expect(class_exists(PostanskiBroj::class))->toBeTrue();
    foreach ([0 => '81266', 42 => '81601', -42 => '81088', 1216 => '81000', 43 => '81999'] as $seed => $expected) {
        expect(PostanskiBroj::fake(seed: $seed)->compact())->toBe($expected)
            ->and(PostanskiBroj::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(PostanskiBroj::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
