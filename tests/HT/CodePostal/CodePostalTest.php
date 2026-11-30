<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\HT\CodePostal;
use Stdnum\HT\InvalidCodePostalException;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('preserves the Haitian postal code field and its postal presentation', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    // Authority specimens and constructed lexical boundaries are identified in Haitian postal code.
    foreach (['HT6120', 'HT1110', 'HT6114', 'HT9310', 'HT0000', 'ht6114', 'hT9310'] as $input) {
        $canonical = strtoupper($input);
        $code = CodePostal::parse($input);
        expect($code->value())->toBe($canonical)
            ->and($code->compact())->toBe($canonical)
            ->and($code->format())->toBe($canonical)
            ->and($code->format(PostalFormat::Separated))->toBe($canonical)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
            ->and((string) $code)->toBe($canonical)
            ->and($code->jsonSerialize())->toBe($canonical);
    }
    expect(CodePostal::corroboration())->toBe([]);
});

it('checks the Haitian postal code reason boundaries', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidLength, ['HT612', 'HT61201']],
        [GenericInvalidReason::InvalidFormat, [' HT6120', 'HT6120 ', 'HT6-120', 'HT6 120', '6114', 'HA6114', 'HT 6114', 'HT-6114']],
        [GenericInvalidReason::InvalidFormat, ['', '１２３４', "HT6120\n"]],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(CodePostal::check($input))->toBe($reason)
                ->and(CodePostal::tryParse($input))->toBeNull();
            expect(fn () => CodePostal::parse($input))->toThrow(InvalidCodePostalException::class);
        }
    }
});

it('reproduces the independent Haitian postal code generation anchors', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    foreach ([0 => 'HT6126', 42 => 'HT6160', -42 => 'HT6108', 35 => 'HT6100', 43 => 'HT6199'] as $seed => $expected) {
        expect(CodePostal::fake(seed: $seed)->compact())->toBe($expected)
            ->and(CodePostal::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(CodePostal::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
