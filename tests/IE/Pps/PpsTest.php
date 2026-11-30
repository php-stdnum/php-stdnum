<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\IE\InvalidPpsException;
use Stdnum\IE\Pps;
use Stdnum\IE\PpsFormat;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Tests\IE\Pps\TestVectors;

it('validates PPS synthetics (pre-2013 and 2013+ forms)', function (string $pps): void {
    expect(Pps::isValid($pps))->toBeTrue()
        ->and(Pps::check($pps))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes whitespace, dashes and case', function (string $input, string $canonical): void {
    $pps = Pps::parse($input);

    expect($pps->value())->toBe($canonical)
        ->and($pps->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a wrong check letter as InvalidChecksum', function (string $pps): void {
    expect(Pps::check($pps))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects a wrong length as InvalidLength', function (string $pps): void {
    expect(Pps::check($pps))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a bad body as InvalidFormat', function (string $pps): void {
    expect(Pps::check($pps))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('accepts any ninth letter but W and H, valued by its place in the alphabet', function (string $pps): void {
    // The issuer's own specification of the 2013 range: "an additional alphabetic
    // character, other than "W", in position 9", "with "A" = 1, "B" = 2, C = 3,
    // etc.", weighted 9 — "almost 10 million new numbers for each letter of the
    // alphabet used in position 9". The closed set {A, B, W, T, X, Z} refused the
    // rest as malformed.
    expect(Pps::check($pps))->toBeNull()
        ->and(Pps::parse($pps)->compact())->toBe($pps);
})->with(TestVectors::VALID_RANGE_EXTENSION);

it('checks a range-extension letter, so a wrong check letter is InvalidChecksum', function (string $pps): void {
    expect(Pps::check($pps))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM_RANGE_EXTENSION);

it('keeps the legacy reading of T, X and Z beside the range-extension one', function (): void {
    // Revenue's legacy suffixes are ignored by the check letter; the range
    // extension would weight the same letters 20, 24 and 26. Both readings are
    // accepted, so the wider rule rejects nothing the narrower one accepted.
    expect(Pps::isValid('1234567TT'))->toBeTrue()
        ->and(Pps::isValid('1234567TX'))->toBeTrue()
        ->and(Pps::isValid('1234567TZ'))->toBeTrue()
        ->and(Pps::isValid('1234567PT'))->toBeTrue()
        ->and(Pps::check('1234567QT'))->toBe(GenericInvalidReason::InvalidChecksum);
});

it('implements the core contracts and exposes value/compact', function (): void {
    $pps = new Pps('6238994G');

    expect($pps)->toBeInstanceOf(Validator::class)
        ->and($pps)->toBeInstanceOf(Formattable::class)
        ->and($pps)->toBeInstanceOf(Detectable::class)
        ->and($pps->value())->toBe('6238994G')
        ->and($pps->compact())->toBe('6238994G')
        ->and((string) $pps)->toBe('6238994G')
        ->and($pps->jsonSerialize())->toBe('6238994G');
});

it('corroborates the checksum only (no embedded date)', function (): void {
    expect(Pps::corroboration())->toBe([Corroboration::Checksum]);
});

it('weights the 2013 second letter but ignores the legacy one', function (): void {
    // 6238994PA (A weighted) and 6238994G (bare) are both valid — the check
    // letter differs because A enters the sum; the legacy T/W do not, so
    // 6238994GT / 6238994GW keep the same check letter G as the bare form.
    expect(Pps::isValid('6238994PA'))->toBeTrue()
        ->and(Pps::isValid('6238994G'))->toBeTrue()
        ->and(Pps::isValid('6238994GT'))->toBeTrue()
        ->and(Pps::isValid('6238994PT'))->toBeFalse();  // P is the A-weighted letter, wrong for an ignored T
});

it('formats raw / masked', function (): void {
    $pps = new Pps('6238994PA');

    expect($pps->format())->toBe('6238994PA')
        ->and($pps->format(PpsFormat::Raw))->toBe('6238994PA')
        ->and($pps->format(PpsFormat::Masked))->toBe('*******PA');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Pps::parse('6238994F'))->toThrow(InvalidPpsException::class);
    expect(Pps::tryParse('6238994F'))->toBeNull();

    $reason = null;
    try {
        Pps::parse('6238994F');
    } catch (InvalidPpsException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('is registered as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    $person = array_column(Registry::byKind(Kind::Person), 'class');
    $tax = array_column(Registry::byKind(Kind::Tax), 'class');

    expect($person)->toContain(Pps::class)
        ->and($tax)->toContain(Pps::class);
});

it('is distinct from the IE VAT number but shares the mod-23 check letter', function (): void {
    Registry::flush();

    $ie = array_column(Registry::byIso(Stdnum\Iso::IE), 'class');

    expect($ie)->toContain(Pps::class)
        ->and($ie)->toContain(Stdnum\IE\Vat::class);
});

it('rejects H in the ninth position -- it is not a PPS number', function (string $value): void {
    // Revenue, Tax Reference Numbers manual (reviewed Feb 2025): "A number for an
    // individual with H as the 9th character is not a PPS number." It is an LPT or
    // company reference. Accepting it surfaced a company reference from
    // Scope::kind(Person).
    expect(Pps::isValid($value))->toBeFalse()
        ->and(Pps::check($value))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::NOT_A_PPS_NINTH_H);

it('keeps H as an ordinary eighth-position check letter', function (string $value): void {
    // The mod-23 alphabet WABCDEFGHIJKLMNOPQRSTUV contains H, T and W. The
    // ninth-position fix must not reach the check letter.
    expect(Pps::isValid($value))->toBeTrue();
})->with(TestVectors::CHECK_LETTER_H);

it('never surfaces an H-suffixed reference from Person or Tax scope', function (string $value): void {
    // The category error is not only "accepted" but "returned as a
    // person": an LPT or company tax reference presented under Kind::Person.
    foreach ([Stdnum\Detection\Scope::kind(Stdnum\Kind::Person), Stdnum\Detection\Scope::kind(Stdnum\Kind::Tax)] as $scope) {
        $ids = array_map(
            fn (object $c): string => $c->id,
            Stdnum\Stdnum::detect($value, $scope)->all(),
        );

        expect($ids)->not->toContain(Pps::class);
    }
})->with(TestVectors::NOT_A_PPS_NINTH_H);
