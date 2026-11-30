<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\CY\Vat;

/**
 * Cypriot VAT (Αριθμός Εγγραφής Φ.Π.Α.) test corpus. `00112233T` is the
 * algorithm-constructed synthetic, re-derived here by this library's own
 * mod-26 check letter. The rest are algorithm-constructed. No real VAT numbers.
 *
 * Cross-checked against python-stdnum `cy/vat`; the sole divergence is the
 * dropped "cannot start with 12" rule (see {@see PERMISSIVE_START_12}, pinned in
 * `tests/CY/Vat/VatTest.php`).
 *
 * Provenance: the values that were python-stdnum `cy/vat` docstring numbers have
 * been replaced with algorithm-constructed synthetics (a docstring is not a
 * published authority example), so no vector here is copied from another library.
 */
final class TestVectors
{
    /** algorithm-constructed synthetic. */
    public const PUBLISHED = '00112233T';

    /**
     * A leading-`6` post-2023 TFA-range number, check letter computed by the
     * classic mod-26 algorithm. The body `69999999` sits far above Cyprus's
     * sequential issuance from `60000000` (March 2023), so it is synthetic, not a
     * real holder. Empirically, eight independently-sourced real 6-led VAT
     * numbers all satisfy this same classic algorithm, so the range needs no
     * separate rule — pinned here against a future spurious `< 60000000` reject.
     */
    public const TFA_POST_2023 = '69999999K';

    /** Valid on both php-stdnum and python-stdnum (anchor + algorithm-constructed synthetics, incl. a TFA 6-led number). */
    public const VALID = ['00112233T', '00000000E', '18260022B', '30245618R', '69999999K'];

    /**
     * Accepted input forms that normalize to the canonical value: [input,
     * canonical]. Separators, whitespace, case and a leading `CY` prefix are
     * handled.
     */
    public const NORMALIZES = [
        ['CY-00112233T', '00112233T'],
        ['CY 00112233 T', '00112233T'],
        ['cy00112233t', '00112233T'],
        ['00112233T', '00112233T'],
    ];

    /** Wrong trailing letter, or a trailing digit where a letter is expected -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['18260021Z', '182600210'];

    /** Not nine characters (eight digits + a letter) -> InvalidLength. */
    public const INVALID_LENGTH = ['1826002A', '182600211A'];

    /** The leading eight are not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['1826A021A', ''];

    /**
     * A number with the correct check letter that starts "12". python-stdnum
     * rejects it (InvalidComponent) via a braemoor-lineage rule absent from the
     * official source and dropped by stdnum-js; we accept it (CY VAT). Pinned in
     * the VatTest, kept out of the agreement-only corpus.
     */
    public const PERMISSIVE_START_12 = '12345678F';
}
