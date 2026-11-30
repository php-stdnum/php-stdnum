<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\CZ\Vat;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Czech VAT (DIČ) test corpus. Every number is algorithm-constructed: the anchors
 * `81716753` (legal, IČO check digit), `7103194175` / `991231581` (RČ) and
 * `612402963` (special leading-6, accepted on structure); the remaining numbers
 * have their check digit / date constructed by the algorithm too. No real VAT or
 * birth numbers.
 *
 * Cross-checked against python-stdnum `cz/dic` (CZ VAT). Three deliberate
 * divergences are pinned here and in `tests/Oracle/fixtures/cz-vat.json`:
 * dropped unsourced leading-9 rule, structure-only leading-6 form, and future-birth-date rule.
 */
final class TestVectors
{
    /** Algorithm-constructed anchor (legal entity, IČO check digit). */
    public const PUBLISHED = '81716753';

    /**
     * Reference "today" for the future-birth-date rule vectors — fixed so the future check is
     * deterministic regardless of the wall clock.
     */
    public static function reference(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-07-08', new DateTimeZone('UTC'));
    }

    /**
     * Valid on both php-stdnum and python-stdnum: an 8-digit legal entity
     * (both constructed), a 10-digit RČ (1971), two 9-digit RČ (1899;
     * 1859 via the 18YY branch) and the special leading-6 form.
     */
    public const VALID = ['81716753', '12345679', '7103194175', '991231581', '590312038', '612402963'];

    /**
     * Valid for php-stdnum but rejected by python-stdnum — the two permissive
     * divergences (CZ VAT, never a false-negative):
     *  - `90000005`: 8-digit legal number beginning with 9, check digit valid.
     *    python rejects the leading 9 ([UNSOURCED]); we accept.
     *  - `612402960`: leading-6 special form whose python special check digit
     *    fails ([UNSOURCED]); we accept on structure alone.
     */
    public const VALID_DIVERGENT = ['90000005', '612402960'];

    /**
     * Accepted input forms that normalize to the canonical digits: [input,
     * canonical]. Separators, whitespace, the RČ slash and a leading `CZ` prefix
     * are handled.
     */
    public const NORMALIZES = [
        ['CZ81716753', '81716753'],
        ['CZ 817 167 53', '81716753'],
        ['710319/4175', '7103194175'],
    ];

    /**
     * Legal-entity IČO forms whose computed check value is 10, which the IČO
     * mapping turns into the digit 0 (CZ VAT). Synthetic.
     */
    public const LEGAL_CHECK_TEN = ['12345610', '20000090'];

    /** Valid structure, wrong check digit -> InvalidChecksum: a legal IČO and a 10-digit RČ. */
    public const INVALID_CHECKSUM = ['81716752', '7103194176'];

    /**
     * The rodné-číslo cohort whose first nine digits leave remainder 10 mod 11 and
     * whose check digit is therefore 0, after 1985 as before it (ČSSZ states no
     * cutoff; Civil number component and presentation limits). Accepted in the DIČ exactly as in CZ\Rc.
     */
    public const REMAINDER_TEN_COHORT = ['8405011330', '8501010090'];

    /** Wrong length -> InvalidLength (7 or 11 digits; a DIČ is 8/9/10 digits). */
    public const INVALID_LENGTH = ['8171675', '12345678901'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['8171675A', ''];

    /**
     * RČ form with an impossible calendar date -> InvalidDate. python-stdnum
     * reports these as InvalidComponent; the library follows the PESEL/CNP
     * precedent and maps a bad embedded date to InvalidDate (reason divergence
     * only — both agree the number is invalid; CZ VAT).
     *  - `1103494097`: day 49 (10-digit).
     *  - `211238867`: day 38 (9-digit).
     *  - `552501123`: month 25 — the +20 band is ten-digit only, so a nine-digit
     *    RČ carries no such month (Civil number component and presentation limits).
     */
    public const INVALID_DATE = ['1103494097', '211238867', '552501123'];

    /**
     * future-birth-date rule: a checksum-valid 10-digit RČ decoding to 2030-01-01. Rejected as
     * InvalidDate relative to {@see reference()} (python-stdnum accepts it —
     * it has no future check; CZ VAT).
     */
    public const FUTURE = '3001011233';
}
