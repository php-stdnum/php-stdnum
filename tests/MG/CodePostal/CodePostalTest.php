<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\MG\CodePostal;
use Stdnum\MG\InvalidCodePostalException;
use Stdnum\Postal\PostalFormat;

it('preserves the Malagasy postal code field and its postal presentation', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    // Authority specimens and constructed lexical boundaries are identified in Malagasy postal code.
    foreach (['501', '101', '000', '999'] as $input) {
        $canonical = $input;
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

it('checks the Malagasy postal code reason boundaries', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidLength, ['50', '5011']],
        [GenericInvalidReason::InvalidFormat, [' 501', '501 ', '5-01', '5 01']],
        [GenericInvalidReason::InvalidFormat, ['', '１２３４', "501\n"]],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(CodePostal::check($input))->toBe($reason)
                ->and(CodePostal::tryParse($input))->toBeNull();
            expect(fn () => CodePostal::parse($input))->toThrow(InvalidCodePostalException::class);
        }
    }
});

it('reproduces the independent Malagasy postal code generation anchors', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    foreach ([0 => '526', 42 => '560', -42 => '508', 35 => '500', 43 => '599'] as $seed => $expected) {
        expect(CodePostal::fake(seed: $seed)->compact())->toBe($expected)
            ->and(CodePostal::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(CodePostal::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
