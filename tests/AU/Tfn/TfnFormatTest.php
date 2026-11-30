<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AU\Tfn;
use Stdnum\AU\TfnFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\AU\Tfn\TestVectors;

beforeEach(function (): void {
    expect(class_exists(Tfn::class))->toBeTrue();
});

it('preserves all eight- or nine-digit presentation bytes with complete sensitive masks', function (string $input, string $canonical, string $masked, string $separated): void {
    expect(Tfn::check($input))->toBeNull()->and(Tfn::isValid($input))->toBeTrue()->and(Tfn::tryParse($input))->toBeInstanceOf(Tfn::class);
    foreach ([new Tfn($input), Tfn::parse($input), Tfn::tryParse($input)] as $number) {
        expect($number->value)->toBe($canonical)->and($number->value())->toBe($canonical)->and($number->compact())->toBe($canonical)
            ->and((string) $number)->toBe($canonical)->and($number->jsonSerialize())->toBe($canonical)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$canonical.'"')
            ->and($number->format())->toBe($canonical)->and($number->format(TfnFormat::Raw))->toBe($canonical)
            ->and($number->format(TfnFormat::Masked))->toBe($masked)->and(strlen($masked))->toBe(strlen($canonical))
            ->and($masked)->toBe($canonical[0].str_repeat('*', strlen($canonical) - 2).substr($canonical, -1))
            ->and($number->format(TfnFormat::Separated))->toBe($separated)->and(Tfn::parse($separated)->value())->toBe($canonical)
            ->and(Tfn::check($masked))->toBe(GenericInvalidReason::InvalidFormat);
    }
})->with(TestVectors::PRESENTATION);

it('limits outer whitespace to the six ASCII characters and internal grouping to exact spaces', function (): void {
    foreach (['12345679', '123456782'] as $value) {
        foreach ([" ", "\t", "\n", "\r", "\v", "\f"] as $space) {
            expect(Tfn::parse($space.$value.$space)->value())->toBe($value);
            if ($space !== ' ') {
                expect(Tfn::check(substr($value, 0, 3).$space.substr($value, 3, 3).$space.substr($value, 6)))->toBe(GenericInvalidReason::InvalidFormat);
            }
        }
        foreach (["\0", "\x1c", "\x7f", "\xc2\xa0", "\xc2\x85", "\xe2\x80\x83", "\xe2\x80\x8b"] as $byte) {
            expect(Tfn::check($byte.$value))->toBe(GenericInvalidReason::InvalidFormat)->and(Tfn::check($value.$byte))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
});
