<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\BG\Vat;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Bulgarian VAT (ДДС номер) test corpus. `700000007` is an algorithm-constructed
 * synthetic anchor (VIES-unassigned) — a 9-digit legal-entity (ЕИК)
 * number, computed by this library's own two-pass check. `121082521` is
 * НОИ/NSSI's (National Social Security Institute) own published organisation
 * EIK (`nssi.bg/wp-content/uploads/BULSTAT_NSSI.pdf`) — a real, GDPR-safe org
 * number pinned as the authority's published specimen. The remaining 10-digit vectors are algorithm-constructed: the
 * EGN one uses a historical (1902) birth date and the PNF/"other" ones carry
 * no date, so none is a real personal number (BG VAT). No real EGNs or
 * personal numbers appear anywhere.
 *
 * Cross-checked against python-stdnum `bg/vat`; the sole divergence is future-birth-date rule on
 * the EGN form (pinned in `tests/BG/Vat/VatTest.php`, being time-dependent).
 */
final class TestVectors
{
    /** Algorithm-constructed synthetic anchor (9-digit legal entity / ЕИК). */
    public const PUBLISHED = '700000007';

    /**
     * Reference "today" for the future-birth-date rule vector — fixed so the future check is
     * deterministic regardless of the wall clock.
     */
    public static function reference(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-07-08', new DateTimeZone('UTC'));
    }

    /**
     * Valid on both php-stdnum and python-stdnum, one per form: two 9-digit legal
     * entities, a 10-digit EGN (1902 birth date, synthetic), a 10-digit PNF
     * (foreigner) and a 10-digit "other" number, plus one authority-published
     * legal-entity specimen.
     */
    public const VALID = [
        '700000007',
        '123456786',
        '0203150001',
        '5000000005',
        '5001000006',
        '121082521', // НОИ/NSSI's own published org EIK specimen
    ];

    /**
     * Accepted input forms that normalize to the canonical digits: [input,
     * canonical]. Separators, whitespace and a leading `BG` prefix are handled.
     */
    public const NORMALIZES = [
        ['BG700000007', '700000007'],
        ['BG 700 000 007', '700000007'],
        ['700000007', '700000007'],
    ];

    /** Matches no scheme (legal or any of the three 10-digit checks) -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['889940482', '5001000000'];

    /** Not 9 or 10 digits -> InvalidLength. */
    public const INVALID_LENGTH = ['1750747', '70000000799'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['88994048A', ''];

    /**
     * future-birth-date rule: a checksum-valid EGN decoding to 2075-02-01 (month +40 → 21st
     * century) that matches no other scheme -> rejected as InvalidDate relative to
     * {@see reference()}. python-stdnum accepts it (it has an unfixed future-check
     * TODO; BG VAT).
     */
    public const FUTURE = '7542015571';
}
