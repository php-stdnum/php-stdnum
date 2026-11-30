<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\MK\InvalidPostenskiBrojException;
use Stdnum\MK\PostenskiBroj;
use Stdnum\Postal\PostalFormat;

it('preserves the North Macedonian postcode field and its postal presentation', function (): void {
    expect(class_exists(PostenskiBroj::class))->toBeTrue();
    // Authority specimens and constructed lexical boundaries are identified in North Macedonian postcode.
    foreach ([
        ['1020', '1020', '1020'],
        ['1310', '1310', '1310'],
        ['2314', '2314', '2314'],
        ['0001', '0001', '0001'],
    ] as [$input, $canonical, $formatted]) {
        $code = PostenskiBroj::parse($input);
        expect($code->value())->toBe($canonical)
            ->and($code->compact())->toBe($canonical)
            ->and($code->format())->toBe($canonical)
            ->and($code->format(PostalFormat::Separated))->toBe($formatted)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
            ->and((string) $code)->toBe($canonical)
            ->and($code->jsonSerialize())->toBe($canonical);
    }
    expect(PostenskiBroj::corroboration())->toBe([]);
});

it('checks the North Macedonian postcode reason boundaries', function (): void {
    expect(class_exists(PostenskiBroj::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidLength, ['102', '01020']],
        [GenericInvalidReason::InvalidFormat, ['MK-1020', '10 20']],
        [GenericInvalidReason::InvalidFormat, ['', '１２３４', "1020\n"]],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(PostenskiBroj::check($input))->toBe($reason)
                ->and(PostenskiBroj::tryParse($input))->toBeNull();
            expect(fn () => PostenskiBroj::parse($input))->toThrow(InvalidPostenskiBrojException::class);
        }
    }
});

it('reproduces the independent North Macedonian postcode generation anchors', function (): void {
    expect(class_exists(PostenskiBroj::class))->toBeTrue();
    foreach ([0 => '1026', 42 => '1060', -42 => '1008', 35 => '1000', 43 => '1099'] as $seed => $expected) {
        expect(PostenskiBroj::fake(seed: $seed)->compact())->toBe($expected)
            ->and(PostenskiBroj::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(PostenskiBroj::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
