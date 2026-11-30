<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\EU\Eori;
use Stdnum\EU\EoriFormat;
use Stdnum\GenericInvalidReason;

it('retains every ASCII graphic in the qualified EU EORI transport envelope', function (int $code): void {
    // Revenue AIS V2 v3.09 R0928 and HMRC NCTS P6 R0850 name EORI/TCUIN and
    // specify [A-Z]{2}[\x21-\x7E]{1,15}. National formation remains unchecked;
    // a transport-admissible character is not an issued EORI assertion.
    $raw = 'DE'.chr($code);
    expect(Eori::check($raw))->toBeNull()->and(Eori::parse($raw)->compact())->toBe($raw)
        ->and(Eori::parse($raw)->format(EoriFormat::Masked))->toBe($code === 0x2A ? '***' : 'DE*');
})->with(array_combine(
    array_map(static fn (int $code): string => 'ASCII graphic '.dechex($code), range(0x21, 0x7E)),
    array_map(static fn (int $code): array => [$code], range(0x21, 0x7E)),
));

it('preserves EU EORI punctuation bytes without stripping or folding identities', function (): void {
    foreach (['ROUS00-./_:000', 'DE!@#$%^&*()+?[]', 'PLabc-Def.0123_00', 'FR/000:00'] as $raw) {
        expect(Eori::check($raw))->toBeNull()->and(Eori::parse($raw)->compact())->toBe($raw)
            ->and(Eori::parse($raw)->format(EoriFormat::Masked))->toBe(substr($raw, 0, 2).str_repeat('*', strlen($raw) - 2));
    }
    expect(Eori::check('DE'.str_repeat('!', 15)))->toBeNull()
        ->and(Eori::check('DE'.str_repeat('!', 16)))->toBe(GenericInvalidReason::InvalidLength);
});

it('keeps control bytes spaces Unicode and UK nondigits outside the EORI envelope', function (): void {
    foreach (["DE00\x7F00", "DE00\x0000", "DE00\x1F00", 'DE00 00', "DE00\u{00A0}00", "DE00\u{00E9}00", "DE00\u{FF10}00", "DE00\u{0660}00", 'GB00000000000!', 'XI00000000000/'] as $raw) {
        expect(Eori::check($raw))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Eori::tryParse($raw))->toBeNull();
    }
});

it('preserves the official Finnish EORI illustrative hyphen without importing a VAT checksum', function (): void {
    // Finnish Customs,3July2023 and24August2023: FI + Business ID,
    // explicitly illustrated as FI1234567-8. This is formation evidence,
    // never a live allocation or registration receipt.
    $raw = 'FI1234567-8';
    expect(Eori::check($raw))->toBeNull()->and(Eori::parse($raw)->compact())->toBe($raw)
        ->and(Eori::parse($raw)->format(EoriFormat::Masked))->toBe('FI*********');
});
