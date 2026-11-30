<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\LV\Vat;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Latvian VAT (PVN) test corpus. `52000000000` (legal), `16117512867` (old
 * personal) and `32729407152` (new personal) are the anchors. All are algorithm-constructed: the personal-form
 * synthetics carry historical birth dates, so none is a real personal code. No
 * real VAT numbers.
 *
 * Cross-checked against python-stdnum `lv/pvn`, with two deliberate divergences
 * (LV VAT): (1) **future-birth-date rule** on the old personal form (pinned in
 * `tests/LV/Vat/VatTest.php`, being time-dependent); (2) the **new-format
 * no-checksum correction** — the new `3[2-9]` code has no check digit per statute
 * Art. 6(2), so `32729407150` (which fails the legacy checksum) and `38000000000`
 * (a `38` adoption prefix) are valid here but wrongly rejected by python-stdnum.
 *
 * Provenance: the values that were python-stdnum `lv/pvn` docstring numbers have
 * been replaced with algorithm-constructed synthetics (a docstring is not a
 * published authority example), so no vector here is copied from another library.
 */
final class TestVectors
{
    /** algorithm-constructed synthetic (legal entity). */
    public const PUBLISHED = '52000000000';

    /**
     * Reference "today" for the future-birth-date rule vector — fixed so the future check is
     * deterministic regardless of the wall clock.
     */
    public static function reference(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-07-08', new DateTimeZone('UTC'));
    }

    /**
     * Valid across all three forms: two legal entities, two old personal codes
     * (1975 birth dates) and three new personal (`3[2-9]`) codes. The last two new
     * codes — `32729407150` (its eleventh digit fails the legacy checksum) and
     * `38000000000` (a `38` adoption prefix) — are the statute-valid cases
     * python-stdnum wrongly rejects (LV VAT); the first four rows also pass
     * python-stdnum.
     */
    public const VALID = ['52000000000', '65432109879', '16117512867', '16117510001', '32729407152', '32729407150', '38000000000'];

    /**
     * Accepted input forms that normalize to the canonical digits: [input,
     * canonical]. Separators, whitespace and a leading `LV` prefix are handled.
     */
    public const NORMALIZES = [
        ['LV 5200 0000 000', '52000000000'],
        ['LV52000000000', '52000000000'],
        ['161175-12867', '16117512867'],
        ['52000000000', '52000000000'],
    ];

    /**
     * Wrong check digit -> InvalidChecksum: a legal entity (`45492660031`) and an
     * old personal code (`16117512866`, the check digit of `16117512867` corrupted
     * 7→6). The new `3[2-9]` form has no check digit, so it cannot appear here.
     */
    public const INVALID_CHECKSUM = ['45492660031', '16117512866'];

    /** Old personal form whose ddmmyy is not a real calendar date (month 13) -> InvalidComponent. */
    public const INVALID_COMPONENT = ['16137512867'];

    /** Not eleven digits -> InvalidLength. */
    public const INVALID_LENGTH = ['4549266003', '520000000000'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['4549266003A', ''];

    /**
     * future-birth-date rule: an old personal code whose birth date decodes to 2099-01-01 (a
     * valid check digit) -> rejected as InvalidDate relative to {@see reference()}.
     * python-stdnum accepts it (it has an unfixed future-check TODO; LV VAT).
     */
    public const FUTURE = '01019920005';
}
