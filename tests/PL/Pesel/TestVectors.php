<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\PL\Pesel;

/**
 * PESEL test corpus. All values are either cited spec-conformance anchors
 * (published references — not personal data) or algorithm-generated synthetic
 * numbers (valid checksum computed by the spec). No real PESELs.
 *
 * Every vector here was cross-checked against python-stdnum during authoring;
 * where our spec-correct verdict deliberately differs (future dates), it is
 * recorded in the oracle corpus, not here.
 */
final class TestVectors
{
    /** Corpus / default-era reference time. */
    public const NOW_REFERENCE_ISO = '2026-06-15';

    /** Far-future reference so the 2100s/2200s bands validate as past dates. */
    public const NOW_FAR_FUTURE_ISO = '2300-01-01';

    /**
     * Spec-conformance anchors: [pesel, ISO birth date, sex], used to prove the
     * checksum formula and the decoder. `02070803628` is gov.pl's own worked example;
     * the other two are built by the algorithm (1955-03-01, serial 486 / 728, sex digit 5;
     * the second is the sum%10==0 -> check 0 edge). They replace two values copied from
     * Polish Wikipedia, whose origin nothing recorded.
     * (Lists, not pesel-keyed maps: numeric-string array keys coerce to int.)
     */
    public const ANCHORS = [
        ['55030148659', '1955-03-01', 'M'],  // synthetic: Σ 171 -> check 9
        ['55030172850', '1955-03-01', 'M'],  // synthetic: Σ 140 -> check 0, the wrap edge
        ['02070803628', '1902-07-08', 'F'],  // gov.pl official
    ];

    /**
     * Synthetic valid PESELs, one per century band: [pesel, ISO date, sex, note].
     * Bands 2100s/2200s are structurally valid but future vs NOW_REFERENCE_ISO —
     * validate them with NOW_FAR_FUTURE_ISO.
     */
    public const VALID_BY_BAND = [
        ['85031401534', '1985-03-14', 'M', '1900s (band 0, month 03)'],
        ['05231808427', '2005-03-18', 'F', '2000s (band 1, month 23 = +20)'],
        ['10410212711', '2110-01-02', 'M', '2100s (band 2, month 41 = +40) — future vs 2026'],
        ['30621520366', '2230-02-15', 'F', '2200s (band 3, month 62 = +60) — future vs 2026'],
        ['75922811609', '1875-12-28', 'F', '1800s (band 4, month 92 = +80)'],
    ];

    /** sum % 10 == 0 -> check digit 0 (the 10 -> 0 wrap). Decodes to 1985-03-14. */
    public const CHECK_DIGIT_ZERO = '85031400830';

    /** Century leap rule: 2000 is leap (÷400), 1900 is not (÷100, ¬÷400). */
    public const LEAP_2000_FEB29 = '00222901536';     // 2000-02-29 valid
    public const NON_LEAP_1900_FEB29 = '00022901530'; // 1900-02-29 invalid

    /** Checksum-valid, future birth date (2110-01-02) for future-birth-date rule. */
    public const FUTURE_DATED = '10410212711';

    /** Wrong number of digits -> InvalidLength. */
    public const INVALID_LENGTH = ['5503014865', '550301486590'];

    /**
     * 11 chars but not all digits -> InvalidFormat. `5503010.193` confirms the
     * normalization scope is whitespace-only (Personal numerical code (CNP)): a dot is not stripped, so the
     * value stays non-digit. (A spaced form like `55 30101193` no longer belongs
     * here — whitespace is stripped, and it then reads as InvalidLength.)
     */
    public const INVALID_FORMAT = ['550301011x3', '5503010.193'];

    /**
     * format(Separated) output and stray-whitespace forms that must round-trip to
     * the canonical value (Personal numerical code (CNP)): [input, canonical]. The family invariant — a value
     * a type prints must parse back — is machine-enforced in Tier0ConformanceTest.
     */
    public const WHITESPACE_ROUNDTRIP = [
        ['55 03 01 486 5 9', '55030148659'], // format(Separated) shape
        [' 55030148659 ', '55030148659'],    // leading/trailing padding
        ["55030148659\n", '55030148659'],    // trailing newline (pasted)
    ];

    /**
     * Checksum-valid structure, impossible/undecodable date -> InvalidDate.
     * Covers the month-offset seams and the century leap rule.
     */
    public const INVALID_DATE = [
        '85131401537',  // encoded month 13 (band 0, real month 13)
        '85201401537',  // encoded month 20 (band 1, real month 0)
        '85001401531',  // encoded month 00 (real month 0)
        '85331401533',  // encoded month 33 (band 1, real month 13)
        '85531401539',  // encoded month 53 (band 2, real month 13)
        '85023001533',  // 02-30 impossible calendar date
        '00022901530',  // 1900-02-29 (non-leap century)
    ];

    /** Valid everything else, wrong final digit -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['85031401535']; // good = ...534

    /*
     * Faker regression snapshots (seed, now=NOW_REFERENCE_ISO). These pins guard
     * against accidental drift in the generation algorithm or the shared PRNG
     * call order. All are synthetic (checksum computed by the spec), decode to a
     * past date, and re-validate.
     *
     * Note the shared-PRNG signature: with the same (seed:42, now), RO Cnp::fake
     * and PL Pesel::fake both draw 1970-09-25 / female from the one Random stream
     * before diverging on the number-specific tail.
     */
    public const FAKER_SEED_42 = '70092585264';           // 1970-09-25, F
    public const FAKER_SEED_123 = '43062849527';          // 1943-06-28, F
    public const FAKER_FEMALE_25_30_SEED_1 = '99032100248'; // 1999-03-21, F
}
