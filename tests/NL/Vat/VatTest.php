<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Iso7064Mod97_10;
use Stdnum\Algorithm\Weighted;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\NL\InvalidVatException;
use Stdnum\NL\Vat;
use Stdnum\NL\VatFormat;
use Stdnum\Tests\NL\Vat\TestVectors;

it('validates the government anchor and the synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()
        ->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators, whitespace, case and a leading NL prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)
        ->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('accepts old-format numbers via the elfproof path alone (Mod 97,10 fails)', function (string $vat): void {
    $identifier = substr($vat, 0, 9);

    expect(Vat::isValid($vat))->toBeTrue()
        ->and(Weighted::sum($identifier, [9, 8, 7, 6, 5, 4, 3, 2]) % 11)->toBe((int) $identifier[8])
        ->and(Iso7064Mod97_10::isValid('NL'.$vat))->toBeFalse();
})->with(TestVectors::VALID_ELFPROOF_ONLY);

it('accepts new-format numbers via the Mod 97,10 path alone (elfproof fails)', function (string $vat): void {
    $identifier = substr($vat, 0, 9);

    expect(Vat::isValid($vat))->toBeTrue()
        ->and(Iso7064Mod97_10::isValid('NL'.$vat))->toBeTrue()
        ->and(Weighted::sum($identifier, [9, 8, 7, 6, 5, 4, 3, 2]) % 11)->not->toBe((int) $identifier[8]);
})->with(TestVectors::VALID_MOD97_ONLY);

it('rejects a wrong character class / missing B as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a number failing both checks as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('000099998B57');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('000099998B57')
        ->and($vat->compact())->toBe('000099998B57')
        ->and((string) $vat)->toBe('000099998B57')
        ->and($vat->jsonSerialize())->toBe('000099998B57');
});

it('preserves the national number under the NL prefix', function (): void {
    $vat = new Vat('000099998B57');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('NL')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('000099998B57');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('000099998B57');

    expect($vat->format())->toBe('000099998B57')
        ->and($vat->format(VatFormat::Raw))->toBe('000099998B57')
        ->and($vat->format(VatFormat::Masked))->toBe('*********B57')
        ->and($vat->format(VatFormat::Separated))->toBe('000099998 B 57');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('123456789B90'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('123456789B90'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('123456789B90');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('is permissive on the unsourced all-zero identifier (deferred to VIES)', function (): void {
    // NL VAT (btw-id): the 11-test passes for all zeros and we do not enforce the
    // unsourced "identifier must be nonzero" issuance convention; existence is
    // VIES's job. python-stdnum rejects this as invalid_format.
    expect(Vat::isValid('000000000B00'))->toBeTrue();
});
