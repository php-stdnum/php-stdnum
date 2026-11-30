<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\HU\Adoazonosito;

/**
 * Hungarian adóazonosító jel test corpus. No real personal-ID numbers (GDPR,
 * Privacy and disclosure). python-stdnum has no module for this number, so there is no
 * differential oracle: the algorithm (statute + verified examples) is truth, the
 * RO-CNP approach (docs/reference/hu.md#hu-adoazonosito-provenance). The first three valid rows are published examples
 * from the 2023 Hungarian state exam (Digitális kultúra emelt szint), whose
 * subjects are fictional; the rest are algorithm-constructed. All temporal rows
 * are evaluated at the fixed reference `now = 2026-06-15` (UTC).
 */
final class TestVectors
{
    /** Valid adóazonosító jelek (all past birth dates, checksum-valid). */
    public const VALID = [
        '8347566259',   // 1962-02-28 (published exam example)
        '8393233704',   // 1974-08-31 (published exam example)
        '8365097672',   // 1966-12-17 (published exam example)
        '8000000016',   // 1867-01-01 (day-count epoch boundary)
        '8574020079',   // 2024-02-29 (leap-day boundary)
    ];

    /**
     * Accepted input forms that normalize to the canonical 10-digit value:
     * [input, canonical]. Whitespace and `-` are stripped.
     */
    public const NORMALIZES = [
        ['8347 566 259', '8347566259'],
        ['8393-233-704', '8393233704'],
    ];

    /**
     * Wrong check digit -> InvalidChecksum. `8513288153` is the published exam
     * "HAMIS" (false) example (Σ=200, 200 mod 11 = 2, but d10 = 3); `8449250030`
     * has Σ mod 11 = 10, the statutory unassignable remainder.
     */
    public const INVALID_CHECKSUM = ['8513288153', '8449250030'];

    /**
     * Wrong length -> InvalidLength (short and long). The short one is the exam
     * example `8365097672` with its last digit lost; `834756625`, the same cut of
     * `8347566259`, is not used: its ninth digit happens to be the CDV the TAJ
     * annex prescribes, so it is a well-formed TAJ number (row hu-taj) and is
     * reported as that class.
     */
    public const INVALID_LENGTH = ['836509767', '83475662590'];

    /** A non-digit value -> InvalidFormat. */
    public const INVALID_FORMAT = ['834756625X'];

    /** A leading digit other than 8 -> InvalidComponent. */
    public const INVALID_COMPONENT = ['7347566259'];

    /**
     * A future birth date -> InvalidDate (future-birth-date rule). `8595350000` decodes to
     * 2030-01-01, future relative to now = 2026-06-15.
     */
    public const INVALID_DATE = ['8595350000'];
}
