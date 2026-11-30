<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\CZ\Rc;

/**
 * Czech rodné číslo (RČ) test corpus — derived from the **ČSSZ Standardní
 * kontrola rodného čísla** primary text, not from the implementation. No real
 * personal-ID numbers (GDPR, Privacy and disclosure): each 10-digit row's whole value is
 * divisible by 11 (ČSSZ test 12 — no mod-10 exception); each 9-digit row carries
 * no check digit. All temporal rows are evaluated at the fixed reference
 * `now = 2026-06-15` (UTC).
 *
 * Czech-specific policy exercised here (and NOT shared with Slovakia): the `+20`
 * RČ+ serial-overflow band (`0421010007` month 21, `0471010023` month 71) and the
 * forbidden nine-digit `000` serial (`535101000`).
 */
final class TestVectors
{
    /**
     * Valid RČ. 10-digit: male, female (+50), the +20/+50-20 RČ+ bands, and the
     * 10-digit century seam (1954). 9-digit: pre-1954, the 18YY branch (1854/1859)
     * and the 1953 seam.
     */
    public const VALID = [
        '7103194175',   // 1971-03-19 male (10-digit)
        '7153192750',   // 1971-03-19 female (+50 on the month)
        '0506191235',   // 2005-06-19 (10-digit, 2000s)
        '5401010010',   // 1954-01-01 (10-digit, just past the nine/ten-digit seam)
        '0421010007',   // 2004-01-01 male, month 21 = Czech RČ+ (+20) band — SK rejects this
        '0471010023',   // 2004-01-01 female, month 71 = Czech RČ+ (+50+20) band — SK rejects this
        '991231581',    // 1899-12-31 (9-digit, YY=99 -> 18YY)
        '590312038',    // 1859-03-12 (9-digit, YY=59>53 -> 1859; was wrongly InvalidLength)
        '545101123',    // 1854-01-01 female (9-digit, 18YY)
        '530101123',    // 1953-01-01 (9-digit, YY=53 -> last 9-digit year)
    ];

    /**
     * Accepted input forms that normalize to the canonical digit value:
     * [input, canonical]. A `/` separator and whitespace are stripped.
     */
    public const NORMALIZES = [
        ['710319/4175', '7103194175'],
        ['710319 4175', '7103194175'],
    ];

    /**
     * Ten-digit numbers whose whole value is NOT divisible by 11 -> InvalidChecksum.
     * `7103194176` fails the mod-11 check outright.
     *
     * HISTORICAL_REMAINDER_10 covers Czech check digit zero for remainder ten.
     * Slovakia renumbers nonconforming numbers (Act 301/1995 sec. 8(1)(a)).
     */
    public const INVALID_CHECKSUM = ['7103194176'];

    /** Wrong length -> InvalidLength (8 or 11 digits; every 9/10-digit value is valid length). */
    public const INVALID_LENGTH = ['71031941', '71031941755'];

    /** A non-digit value -> InvalidFormat. */
    public const INVALID_FORMAT = ['710319417X'];

    /**
     * A non-calendar date, an impossible decoded month, or a future date ->
     * InvalidDate. `0041010002` = encoded month 41 (→ 21 after -20, not a real
     * month — the case the old `%50%20` aliased to 1); `3006191232` = 2030-06-19
     * (future); `5301010000` = 2053-01-01 (future, the 10-digit YY=53 seam).
     *
     * `1103494097` (day 49) and `8401451234` (day 45) are day+40 shapes whose serial
     * (4097 / 1234) is below the EČP allocation ending (≥6000), so they are NOT the
     * insured-person number — they decode to an impossible RČ day and land here. The
     * bare "day 41..71" matcher wrongly claimed them as EČP.
     */
    public const INVALID_DATE = ['0041010002', '3006191232', '5301010000', '1103494097', '8401451234'];

    /**
     * The ČSSZ evidenční číslo pojištěnce (EČP), a real identifier this type does
     * not model. It is an RČ with the **day field raised by +40** AND, per the
     * ČSSZ *Standardní kontrola*, an allocation serial ending ≥6000 (10-digit) /
     * ≥600 (9-digit); the whole must still decode to a real month and de-offset
     * date. `8401456008` = 1984-01-05, day field 45 (05+40), serial 6008 (10-digit,
     * also mod-11-clean for robustness); `500145608` = 1950-01-05, serial 608 (the
     * checkdigit-less 9-digit form). Both are hand-constructed from the ČSSZ shape,
     * not real numbers (Privacy and disclosure).
     *
     * EČP is a separate identifier class. check() reports that distinction.
     *
     * NOT here (and no longer claimed as EČP): `1103494097`
     * (serial 4097 < 6000) and `8401451234` (serial 1234 < 6000) are day-49/45 shapes
     * the bare "day 41..71" matcher wrongly claimed; they carry no EČP allocation
     * ending, so they decode to an impossible RČ date → `InvalidDate`.
     */
    public const DECLARED_ECP = ['8401456008', '500145608'];

    /**
     * Nine-digit serial 000 is inadmissible (ČSSZ test 4) -> InvalidComponent.
     * Slovakia accepts it. `840145000` additionally carries a day+40 field (45):
     * ČSSZ test 4 runs BEFORE the EČP classification, so this serial-000 value is
     * InvalidComponent, not claimed as a real EČP.
     */
    public const INVALID_COMPONENT = ['535101000', '840145000'];

    /**
     * The authority-documented historical cohort: when the first nine
     * digits left remainder 10 on division by 11, the assigned check digit was
     * `0`, so the whole ten-digit number is NOT divisible by 11.
     *
     * MZ ČR's national data standard (NZIS/DASTA), citing internal regulation
     * FSÚ ČVK 2898/1985: *"Je-li zbytek 10, pak kontrolní číslice je také 0 …
     * tyto nulové koncovky byly přidělovány pouze do roku 1985 v počtu cca
     * 1000"* — "if the remainder is 10, then the check digit is also 0 … these
     * zero endings were assigned only until 1985, numbering approximately 1000".
     *
     * The MV ČR birth-number register specification requires the register to
     * accept such an assigned number: *"Do registru lze zadat rovněž rodné číslo
     * přidělené, které neodpovídá zákonem stanovené struktuře … (například není
     * dělitelné jedenácti beze zbytku)"*. The holders are alive; returning
     * `invalid_checksum` told them their actual national identifier was a typo.
     *
     * `8405011330` is the probe a review used; the rest walk the cohort's bounds.
     */
    public const HISTORICAL_REMAINDER_10 = ['8405011330', '8405010010', '5401150030', '8512310060', '7006200070'];

    /**
     * Same shape, born after 1985 — **also accepted** (Civil number component and presentation limits).
     *
     * MZ ČR explicitly allows exceptions after 1985: *"není
     * vyloučeno, že se v minimálním počtu vyskytly **i po tomto roce**"* —
     * occurrence after 1985 cannot be excluded. A statement about bulk assignment
     * practice cannot justify rejecting exceptional assignments.
     *
     * The lower bound stays and is structural, not policy: a check digit exists
     * only from 1954, because before that the number is nine digits.
     */
    public const REMAINDER_10_AFTER_1985 = ['9003100030', '0107050010'];
}
