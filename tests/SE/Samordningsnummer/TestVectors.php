<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\SE\Samordningsnummer;

/**
 * Swedish samordningsnummer (coordination number) test corpus. No real personal-ID
 * numbers (GDPR): `7010632391` is **Skatteverket's own published pedagogical
 * example** (a fictional man born 1970-10-03, individnummer 239 — SKV 707 / the
 * skatteverket.se samordningsnummer page), and every other row is
 * algorithm-constructed — its Luhn check digit computed by the modulus-10 algorithm
 * (SKV 707, over the +60 day) independently of the validator, then cross-checked
 * against the library's shared {@see \Stdnum\Algorithm\Luhn}. All temporal rows are
 * evaluated at the fixed reference `now = 2026-06-15` (UTC). Provenance: SE samordningsnummer (coordination number).
 */
final class TestVectors
{
    /**
     * Valid samordningsnummer: the published Skatteverket example, then the band
     * edges (day field `61`/`91` = real day `1`/`31`), a leap day, and both
     * centuries resolved most-recent-non-future.
     *
     * The authority's own **administrative** forms live in the reality corpus
     * `tests/Reality/corpora/se-samordningsnummer-issued.json`, not here: they are
     * Skatteverket's published rows, so they are evidence, not construction.
     */
    public const VALID = [
        '7010632391',   // Skatteverket's published example: 1970-10-03, day field 63
        '8803800013',   // 1988-03-20, day field 80
        '7001912349',   // 1970-01-31, day field 91 (max: real day 31 + 60)
        '0002890184',   // 2000-02-29, leap day, day field 89
        '2506610126',   // 2025-06-01, day field 61 (min: real day 1 + 60)
        '8803800005',   // 1988-03-20, individual number 000 (the statute's three digits)
    ];

    /**
     * The Navet administrative forms: `MM = 00 - 12`, `DD = 60 - 91`. Day field
     * `60` is real day `00` (day unknown) and month `00` is month unknown; an
     * in-range but impossible day-in-month is also accepted, because Navet
     * publishes ranges and says nothing about calendar validity.
     *
     * Check digits computed by the modulus-10 method over the printed digits,
     * independently of the validator. Each of these three shapes occurs in
     * Skatteverket's published corpus (130 rows with MM=00, 38 with day 00, 24
     * impossible day-in-month), so these are constructed *instances of* an
     * authority-evidenced class, not invented shapes.
     */
    public const ADMINISTRATIVE_DATE = [
        '8803600017',   // day field 60 -> day unknown
        '8800800016',   // month 00 -> month unknown
        '8802910011',   // 31 February -- in range, not a calendar date
    ];

    /**
     * Accepted input forms that normalize to the canonical 12-digit value:
     * [input, canonical]. Whitespace and `:` are stripped; a bare 10-/12-digit
     * form gains the `-` separator; the `+` marker reads one century older.
     */
    public const NORMALIZES = [
        ['701063-2391', '197010632391'],
        [' 7010632391 ', '197010632391'],
        ['198803800013', '198803800013'],   // explicit 12-digit long form
        ['880380+0013', '188803800013'],     // `+` marker: age 100+, one century older -> 1888
    ];

    /** Valid structure and in-band day, wrong Luhn check digit -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['8803800014', '7010632390'];

    /** Wrong length -> InvalidLength (short and long). */
    public const INVALID_LENGTH = ['880380001', '19880380001301'];

    /** A non-digit body or a wrong separator -> InvalidFormat. */
    public const INVALID_FORMAT = ['8803800X13', '880380*0013'];

    /**
     * InvalidComponent: a day field outside the Navet band `60..91`.
     * `8803208472` is field `20` — an *ordinary personnummer* (indeed the
     * personnummer corpus's own valid vector), correctly not a samordningsnummer;
     * the remaining inputs exercise the band boundaries. Individual 000 is permitted.
     */
    public const INVALID_COMPONENT = [
        '8803208472',   // field 20 — an ordinary personnummer, not a samordningsnummer
        '8803590010',   // field 59 — just below the band
        '8803920019',   // field 92 — just above the band
        '8803950016',   // field 95 — well above
    ];

    /**
     * InvalidDate: a month field above the Navet `00..12` domain, and a real
     * calendar date in the future.
     *
     * `202701610004` is the explicit 12-digit long form for 2027-01-01, rejected by
     * future-birth-date rule. It is the load-bearing case for the asymmetry in
     * Coordination-number date and personnummer limits: a value that IS a date is judged as one and may not fall back to the
     * year comparison, or any future date would slip through.
     */
    public const INVALID_DATE = ['8813700013', '202701611234'];
}
