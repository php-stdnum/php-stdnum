<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\EE\InvalidVatException;
use Stdnum\EE\Vat;
use Stdnum\EE\VatFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\EE\Vat\TestVectors;

it('validates published anchors and synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators, whitespace and the EE prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a wrong check digit as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('imposes no leading-digit rule (a non-10-prefixed KMKR still validates)', function (): void {
    // 200998873 does not begin "10" yet passes the checksum — the unsourced
    // "must start 10" allocation pattern is deliberately not enforced (EE VAT).
    expect(Vat::isValid('200998873'))->toBeTrue();
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('123456780');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('123456780')
        ->and($vat->compact())->toBe('123456780')
        ->and((string) $vat)->toBe('123456780')
        ->and($vat->jsonSerialize())->toBe('123456780');
});

it('preserves the national number under the EE prefix', function (): void {
    $vat = new Vat('123456780');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('EE')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('123456780');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('123456780');

    expect($vat->format())->toBe('123456780')
        ->and($vat->format(VatFormat::Raw))->toBe('123456780')
        ->and($vat->format(VatFormat::Masked))->toBe('********0')
        ->and($vat->format(VatFormat::Separated))->toBe('EE123456780');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('151308158'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('151308158'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('151308158');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('computes the check digit by the 7-3-1 method of § 59(3) of the taxpayer register regulation', function (): void {
    // Maksukohustuslaste registri põhimäärus § 59(3) (RT I, 29.10.2026, 13): the KMKR
    // number is EE + an eight-symbol unique code + a check digit "meetodiga 7-3-1
    // arvutatud". The 7-3-1 method weights the digits 7, 3, 1, 7, … from the right
    // and the check digit is what closes the sum to a multiple of ten. This is an
    // independent implementation of that method, not the class's own arithmetic.
    $sevenThreeOne = static function (string $code): int {
        $sum = 0;
        foreach (array_reverse(str_split($code)) as $i => $digit) {
            $sum += (int) $digit * [7, 3, 1][$i % 3];
        }

        return (10 - $sum % 10) % 10;
    };

    mt_srand(59);
    for ($n = 0; $n < 2_000; $n++) {
        $code = str_pad((string) mt_rand(0, 99_999_999), 8, '0', STR_PAD_LEFT);
        $check = $sevenThreeOne($code);
        for ($digit = 0; $digit <= 9; $digit++) {
            expect(Vat::isValid($code.$digit))->toBe($digit === $check, "{$code}{$digit}");
        }
    }
});
