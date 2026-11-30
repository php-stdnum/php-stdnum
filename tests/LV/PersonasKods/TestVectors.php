<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\LV\PersonasKods;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Latvian personas kods test corpus. No real personal-ID numbers (GDPR, Privacy and disclosure):
 * the old-form synthetics carry historical (1975) birth dates, the new-form ones
 * are algorithm-constructed. python-stdnum has no dedicated LV personal-code module
 * (its `lv/pvn` is the VAT, which validates the same personal forms), so the
 * statute (Fizisko personu reģistra likums) is truth; see docs/reference/lv.md#lv-personas-kods-provenance. All temporal
 * rows are evaluated at the fixed reference `now = 2026-06-15` (UTC).
 */
final class TestVectors
{
    /**
     * Reference "today" for the future-birth-date rule vector — fixed so the future check is
     * deterministic regardless of the wall clock.
     */
    public static function reference(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    }

    /**
     * Valid across both forms: two old codes (1975 birth dates, checksum-valid)
     * and three new `3[2-9]` codes. `32729407150` (fails the legacy checksum) and
     * `38000000000` (a `38` adoption prefix) prove the new form carries no check
     * digit (docs/reference/lv.md#lv-personas-kods-provenance).
     */
    public const VALID = ['16117512867', '16117510001', '32729407152', '32729407150', '38000000000'];

    /**
     * Accepted input forms that normalize to the canonical eleven digits:
     * [input, canonical]. Whitespace and the conventional `-` after the sixth
     * digit are stripped.
     */
    public const NORMALIZES = [
        ['161175-12867', '16117512867'],
        ['16 117 512 867', '16117512867'],
    ];

    /**
     * Old-form code with a wrong check digit -> InvalidChecksum (`16117512867`
     * corrupted 7→6). The new `3[2-9]` form has no check digit, so it never appears
     * here.
     */
    public const INVALID_CHECKSUM = ['16117512866'];

    /**
     * Old-form date failures -> InvalidDate: `16137512867` has month 13 (not a real
     * calendar date), and `01019920005` decodes to 2099-01-01 (future — future-birth-date rule).
     * These are genuine date failures on a well-formed personal shape.
     */
    public const INVALID_DATE = ['16137512867', '01019920005'];

    /**
     * A structural component out of its domain -> InvalidComponent (matching the
     * sibling {@see \Stdnum\LV\Vat}): `52000000000` has a leading `52` — an
     * impossible day that marks a legal-entity code, not a personal one — and
     * `01017530001` has a seventh digit of `3`, outside the century-marker domain
     * `{0,1,2}` (`0→1800s, 1→1900s, 2→2000s`). Neither is a holder with a bad
     * birthday; the string is not a personal code at all.
     */
    public const INVALID_COMPONENT = ['52000000000', '01017530001'];

    /** Not eleven digits -> InvalidLength (ten and twelve). */
    public const INVALID_LENGTH = ['1611751286', '161175128670'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['1611751286A', ''];
}
