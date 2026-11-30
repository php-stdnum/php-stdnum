<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

/**
 * The shared Irish **mod-23 check letter**, the control character used by both
 * Irish reference numbers: the VAT / tax reference number ({@see \Stdnum\IE\Vat})
 * and the Personal Public Service number ({@see \Stdnum\IE\Pps}).
 *
 * The letter is `alphabet[(Σ (8−i)·dᵢ over the seven body digits +
 * 9·index(trailing)) mod 23]`, over the 23-letter alphabet
 * `WABCDEFGHIJKLMNOPQRSTUV` — `W` (index 0) doubling as the value of a blank
 * trailing letter. So the check letter is always one of those 23 letters
 * (`X`/`Y`/`Z` can never result).
 *
 * This is the single source of that computation, shared by the two callers —
 * python-stdnum's `ie/pps` likewise imports `ie.vat.calc_check_digit`. Each
 * caller keeps its own format rules (the VAT old/new systems, the PPS second
 * letter) local; the helper does only the arithmetic.
 *
 * Precondition: `$sevenDigits` is exactly seven digit characters; `$trailing` is
 * either empty or a single letter from {@see ALPHABET}. Callers validate the
 * shape before calling.
 *
 * @internal
 */
final class IrishReferenceCheck
{
    /** The mod-23 check alphabet; index 0 is `W` (also the value of a blank trailing letter). */
    public const ALPHABET = 'WABCDEFGHIJKLMNOPQRSTUV';

    /**
     * The trailing letters whose numeric contribution an authority actually
     * publishes — **an input mapping, not the output alphabet above**.
     *
     * DG TAXUD, *Functional Specifications — TIN Algorithms* v7.00 (marked
     * `Publicly available`), Table 21 (Ireland):
     *
     * > `LetterToNumber(C9)` is based on the following mapping: "A"=1, "B"=2,
     * > "C"=3, "D"=4, "E"=5, "F"=6, "G"=7, "H"=8, "I"=9. A "W" or absence of
     * > character in position 9 is allocated a numeric value of 0.
     *
     * So the published domain is exactly `{W, A…I}` (plus absence), and the
     * published value of each coincides with its index in {@see ALPHABET} —
     * which is why this constant is that alphabet's first ten characters and why
     * {@see letter()} can keep using `strpos`. **Nothing outside this set has a
     * published value.** Reading one off {@see ALPHABET} anyway — as this library
     * did for a `T` trailing letter, giving it 20 — is the same category error as
     * validating a suffix against the check alphabet: it borrows the *output*
     * table to answer an *input* question. Callers must not do it.
     */
    public const PUBLISHED_TRAILING_VALUES = 'WABCDEFGHI';

    /**
     * Whether {@see letter()} may be given this trailing letter, i.e. whether an
     * authority publishes what it contributes. Absence contributes 0 and is
     * published as such.
     */
    public static function trailingValueIsPublished(#[\SensitiveParameter] string $trailing): bool
    {
        return $trailing === '' || str_contains(self::PUBLISHED_TRAILING_VALUES, $trailing);
    }

    /**
     * The mod-23 check letter over seven body digits and an optional trailing
     * letter (weighted by nine; a blank trailing letter contributes index 0).
     *
     * Precondition: `$trailing` satisfies {@see trailingValueIsPublished()}.
     * A letter with no published value has no computable check letter, and the
     * caller must decide what to do about that rather than let this method
     * invent an index for it.
     */
    public static function letter(#[\SensitiveParameter] string $sevenDigits, #[\SensitiveParameter] string $trailing = ''): string
    {
        return self::letterForValue($sevenDigits, $trailing === '' ? 0 : (int) strpos(self::ALPHABET, $trailing));
    }

    /**
     * The mod-23 check letter over seven body digits and a trailing letter given
     * by its numeric value (weighted by nine). For a letter of
     * {@see PUBLISHED_TRAILING_VALUES} this is exactly {@see letter()}; the PPS
     * number's range extension values every other letter too (see
     * {@see \Stdnum\IE\Pps}), which only its caller may decide to apply.
     */
    public static function letterForValue(#[\SensitiveParameter] string $sevenDigits, #[\SensitiveParameter] int $trailingValue): string
    {
        $sum = 0;
        for ($i = 0; $i < 7; $i++) {
            $sum += (8 - $i) * (ord($sevenDigits[$i]) - 48);
        }
        $sum += 9 * $trailingValue;

        return self::ALPHABET[$sum % 23];
    }
}
