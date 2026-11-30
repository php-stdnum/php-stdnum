<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GB\InvalidSortCodeException;
use Stdnum\GB\SortCode;
use Stdnum\GB\SortCodeFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\InputBound;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

it('preserves six standalone sort code digits and prints them in pairs', function (): void {
    // HMRC RTI example pairs and TCM0314400's leading-zero head office field. The remaining values are structural boundaries.
    foreach ([['30-91-44', '309144'], ['10-00-00', '100000'], ['09-00-00', '090000'], ['00-00-00', '000000'], ['99-99-99', '999999']] as [$display, $canonical]) {
        foreach ([$canonical, $display] as $input) {
            $number = Outcome::of(fn () => SortCode::parse($input));
            expect($number)->toBeInstanceOf(SortCode::class);
            expect(Outcome::of(fn () => $number->value()))->toBe($canonical)->and($number->compact())->toBe($canonical)
                ->and($number->format())->toBe($canonical)->and($number->format(SortCodeFormat::Separated))->toBe($display)
                ->and($number->format(SortCodeFormat::Masked))->toBe('******')->and((string) $number)->toBe($canonical)
                ->and(json_decode(json_encode($number), true))->toBe($canonical)->and(SortCode::check($input))->toBeNull()
                ->and(SortCode::isValid($input))->toBeTrue();
        }
    }
    expect(SortCode::corroboration())->toBe([]);
});

it('refuses account fields and preserves the standalone sort code field boundaries', function (): void {
    foreach (['', '12-3456', '123-456', '12-3-456', '12--34-56', '12/34/56', '12 34-56', '12-34-56-', '12-34-5A', '１２３４５６', 'GB00ABCD12345600000000', "123456\n", "12345\0"] as $input) {
        expect(SortCode::check($input))->toBe(GenericInvalidReason::InvalidFormat)->and(SortCode::tryParse($input))->toBeNull()
            ->and(SortCode::isValid($input))->toBeFalse()->and(fn () => new SortCode($input))->toThrow(InvalidSortCodeException::class);
    }
    foreach (['12345', '1234567', '00000000', str_repeat('0', InputBound::MAX_INPUT_LENGTH)] as $input) {
        expect(SortCode::check($input))->toBe(GenericInvalidReason::InvalidLength);
    }
    expect(SortCode::check(str_repeat('0', InputBound::MAX_INPUT_LENGTH + 1)))->toBe(InputRejection::TooLarge);
});

it('reproduces the independent six digit sort code Faker domain including leading zeros', function (): void {
    // One mulberry32 word scaled to [0, 999999] with integer arithmetic in the independent Python reference.
    foreach ([0 => '266429', 42 => '601103', -42 => '088630', 362 => '982774'] as $seed => $expected) {
        expect(Outcome::of(fn () => SortCode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact()))->toBe($expected)
            ->and(Outcome::of(fn () => SortCode::fake(seed: $seed + 4294967296)->compact()))->toBe($expected);
    }
    $hash = hash_init('sha256');
    foreach (range(0, 2047) as $seed) {
        $raw = Outcome::of(fn () => SortCode::fake(seed: $seed)->compact());
        expect($raw)->toMatch('/\A[0-9]{6}\z/');
        hash_update($hash, $raw."\n");
    }
    expect(hash_final($hash))->toBe('66a76af15fadeeae07f9f527237ea13faebb3b40ed5ce9731bdf06d43ba33f3d');
});
