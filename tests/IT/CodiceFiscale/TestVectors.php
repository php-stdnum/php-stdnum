<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\IT\CodiceFiscale;

/**
 * Codice Fiscale test corpus. Every value is either a published spec-conformance
 * anchor (fictional/illustrative — not a real person) or an algorithm-derived
 * synthetic code (valid control character computed from the D.M. 23/12/1976
 * tables). No real fiscal codes.
 *
 * Verdicts were cross-checked against python-stdnum `it/codicefiscale`; the two
 * deliberate divergences (unknown Belfiore code, future-birth-date rule) are recorded in the
 * oracle corpus and the identifier reference, not fitted to the oracle.
 */
final class TestVectors
{
    /** Corpus reference "today". */
    public const NOW_REFERENCE_ISO = '2026-06-15';

    /**
     * Anchors: [cf, ISO birth date, sex, Belfiore, place name]. The first is DG TAXUD's
     * published sample (Functional Specifications - TIN Algorithms v7.00, Italy, "Syntax:
     * Sample"); the second is the constructed base of the omocodia and invalid vectors below
     * (name codes XQZ/KWY); the other two are constructed on the Italian placeholder name.
     */
    public const PUBLISHED = [
        ['DMLPRY77D15H501F', '1977-04-15', 'M', 'H501', 'ROMA'],     // DG TAXUD FS-TIN v7.00 sample
        ['XQZKWY91D08F205J', '1991-04-08', 'M', 'F205', 'MILANO'],   // constructed base (see the module docblock)
        ['RSSMRA84C12D969N', '1984-03-12', 'M', 'D969', 'GENOVA'],   // synthetic (Rossi Mario), Genova place-resolution
        ['RSSMRA84E62D969W', '1984-05-22', 'F', 'D969', 'GENOVA'],   // synthetic (Rossi Maria), female day+40 encoding
    ];

    /**
     * Omocodia variants — each substitutes a digit with its letter at one of the
     * seven numeric positions (plus one cumulative 3-level case), check char
     * recomputed. All decode to the base identity 1991-04-08 / M / MILANO.
     */
    public const OMOCODIA_OF_BASE = [
        'XQZKWYV1D08F205Y',  // pos 6  (year tens 9->V)
        'XQZKWY9MD08F205U',  // pos 7  (year units 1->M)
        'XQZKWY91DL8F205U',  // pos 9  (day tens 0->L)
        'XQZKWY91D0UF205G',  // pos 10 (day units 8->U)
        'XQZKWY91D08FN05Y',  // pos 12 (Belfiore 2->N)
        'XQZKWY91D08F2L5U',  // pos 13 (Belfiore 0->L)
        'XQZKWY91D08F20RE',  // pos 14 (Belfiore 5->R)
        'XQZKWY91D08FNLRE',  // cumulative F205 -> FNLR
    ];

    /** The base identity that every OMOCODIA_OF_BASE entry decodes to. */
    public const BASE_DATE = '1991-04-08';
    public const BASE_PLACE = 'MILANO';   // official Agenzia T4 denominazione (no province suffix)

    /** Valid CF with a foreign-country Belfiore code (Z404 = STATI UNITI). */
    public const FOREIGN = ['RSSMRA80A15Z404F', '1980-01-15', 'M', 'Z404', "STATI UNITI D'AMERICA"];

    /** Lowercase input is uppercased by canonicalization, then valid. */
    public const LOWERCASE_INPUT = 'xqzkwy91d08f205j';

    /** Wrong length -> InvalidLength. */
    public const INVALID_LENGTH = ['XQZKWY91D08F205', 'XQZKWY91D08F205JX'];

    /** Structurally wrong -> InvalidFormat (bad month letter; bad year char). */
    public const INVALID_FORMAT = ['XQZKWY91G08F205J', 'XQZKWYA1D08F205J'];

    /** Correct everything but the trailing check char (correct is J) -> InvalidChecksum. */
    public const INVALID_CHECKSUM = 'XQZKWY91D08F205K';

    /** Valid structure + check char, impossible calendar date (Apr 31) -> InvalidDate. */
    public const INVALID_DATE = 'RSSMRA80D31F205G';

    /**
     * A well-formed CF whose Belfiore code (X999) is not in the bundled table.
     * It is VALID (structure + control char + date all pass); the place simply
     * does not resolve (getPlaceOfBirth() === null) and RegionTable is not
     * credited to detection. Membership is resolution, not a validity gate
     * (IT Codice Fiscale, Vat and online verification) — this now agrees with the oracle, which also
     * accepts it.
     */
    public const UNRESOLVED_BELFIORE = 'RSSMRA80A15X999K';

    /*
     * Century resolution. A CF carries only a two-digit year with no century
     * marker, so every year has a valid past reading; the validator resolves to
     * the most recent century that is not in the future, and future-birth-date rule never
     * rejects a resolvable year. Evaluated at NOW_REFERENCE_ISO = 2026-06-15.
     */

    /** Year 27: 2027 is future, so it resolves to 1927 and validates. */
    public const NEXT_YEAR_RESOLVES_PAST = ['RSSMRA27A15F205E', '1927-01-15'];

    /**
     * Year 26 with a month/day later in 2026 than now (Dec 25 > Jun 15): the
     * 2026 reading is future, so it resolves to 1926 and validates. (This is the
     * within-current-year edge that a year-only pivot got wrong.)
     */
    public const CURRENT_YEAR_FUTURE_MONTH = ['RSSMRA26T25F205R', '1926-12-25'];

    /**
     * Year 26 with a month/day on or before now (Jan 15 <= Jun 15): the 2026
     * reading is a valid past date, so it resolves to 2026 (the most recent
     * reading). Ambiguous with 1926 — we return the most recent, best-guess.
     */
    public const CURRENT_YEAR_PAST_MONTH = ['RSSMRA26A15F205D', '2026-01-15'];
}
