<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BT\InvalidPostalCodeException;
use Stdnum\BT\PostalCode;
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('preserves the Bhutanese postal code field and its postal presentation', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    // Authority specimens and constructed lexical boundaries are identified in Bhutanese postal code.
    foreach (['11001', '22001', '32001', '42001', '10000', '49999'] as $input) {
        $canonical = $input;
        $code = PostalCode::parse($input);
        expect($code->value())->toBe($canonical)
            ->and($code->compact())->toBe($canonical)
            ->and($code->format())->toBe($canonical)
            ->and($code->format(PostalFormat::Separated))->toBe($canonical)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
            ->and((string) $code)->toBe($canonical)
            ->and($code->jsonSerialize())->toBe($canonical);
    }
    expect(PostalCode::corroboration())->toBe([Corroboration::RegionTable]);
});

it('checks the Bhutanese postal code reason boundaries', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidLength, ['1100', '110011']],
        [GenericInvalidReason::InvalidFormat, [' 11001', '11001 ', '11-001', '11 001', 'Samtse-22001']],
        [GenericInvalidReason::InvalidFormat, ['', '１２３４', "11001\n"]],
        [GenericInvalidReason::InvalidComponent, ['09999', '50000', '99999']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(PostalCode::check($input))->toBe($reason)
                ->and(PostalCode::tryParse($input))->toBeNull();
            expect(fn () => PostalCode::parse($input))->toThrow(InvalidPostalCodeException::class);
        }
    }
});

it('reproduces the independent Bhutanese postal code generation anchors', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    foreach ([0 => '11026', 42 => '11060', -42 => '11008', 35 => '11000', 43 => '11099'] as $seed => $expected) {
        expect(PostalCode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(PostalCode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(PostalCode::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
