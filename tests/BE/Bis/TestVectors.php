<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\BE\Bis;

/**
 * Belgian BIS-number test corpus. No real personal-ID numbers (GDPR): the 2
 * check digits of every valid row are the `97 − (first9 mod 97)` control computed
 * by the Royal Decree of 8 February 1991 (Art. 4, with the `2` prefix for 2000+
 * births), independently of the validator, and cross-checked against
 * python-stdnum `be/bis`. No official BIS specimen is published (docs/reference/be.md#be-bis-provenance), so
 * every vector is algorithm-constructed. All temporal rows are evaluated at the
 * fixed reference `now = 2026-06-15` (UTC).
 */
final class TestVectors
{
    /**
     * Valid BIS numbers: the `+40` (sex-known) and `+20` (sex-unknown) month
     * bands, both century conventions, the decree's incomplete-date forms, and the
     * permissive order-number endpoints `000`/`999` (accepted — see the class
     * docblock / docs/reference/be.md#be-bis-provenance).
     *
     * Every incomplete-date row here is a shape **Art. 5 of the Royal Decree of
     * 8 February 1991 actually provides**: the wholly incomplete month/day (field
     * `20`/`40` with day `00`), the exhaustion overflow that increments the day-units
     * digit, and the year-unknown form. A known month with day `00` is NOT among
     * them and has moved to INVALID_DATE (BIS partial birth dates and counter parity).
     */
    public const VALID = [
        '85473003317',   // 1985-07-30, +40 sex-known male, 1900s (field 47 = 07+40)
        '01490700284',   // 2001-09-07, +40 sex-known female, 2000s (prepend 2; field 49)
        '75231512495',   // 1975-03-15, +20 sex-unknown, 1900s (field 23 = 03+20)
        '10312031130',   // 2010-11-20, +20 sex-unknown, 2000s (field 31 = 11+20)
        '90200007218',   // 1990-??-??, +20 wholly incomplete (field 20, day 00)
        '93400008910',   // 1993-??-??, +40 wholly incomplete (field 40, day 00)
        '88400000190',   // Art. 5 exhaustion overflow: field 40, sixth digit 1
        '88400000982',   // Art. 5 exhaustion overflow: field 40, sixth digit 9
        '00400001175',   // Art. 5 year unknown: 00 40 01
        '00200001132',   // Art. 5 year unknown: 00 20 01
        '85273003470',   // +20 band with an EVEN counter — see the unknown-sex note below
        '75231500025',   // counter 000 — accepted (permissive order number)
        '75231599993',   // counter 999 — accepted (permissive order number)
    ];

    /**
     * Accepted input forms that normalize to the canonical 11-digit value:
     * [input, canonical]. Dots, dashes and whitespace are stripped.
     */
    public const NORMALIZES = [
        ['85.47.30-033.17', '85473003317'],
        ['85 47 30 033 17', '85473003317'],
        ['  85473003317 ', '85473003317'],
    ];

    /** Valid structure, neither century's check digits match -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['85473003318', '12345678901'];

    /** Wrong length -> InvalidLength (short and long). */
    public const INVALID_LENGTH = ['8547300331', '854730033178'];

    /** A non-digit, empty, or the all-zero value -> InvalidFormat. */
    public const INVALID_FORMAT = ['8547300331X', '', '00000000000'];

    /**
     * InvalidComponent: a month field outside the two BIS bands (`20..32` or
     * `40..52`). Every row carries a valid mod-97 control, so it reaches and fails
     * the band check. `85073051927` is field `07` — an *ordinary RRN* (indeed the
     * RRN corpus's own valid vector), correctly not a BIS; the rest walk the band
     * edges (`00`, `12`, `13`, `19`, `33`, `39`, `53`, `60`, `99`).
     */
    public const INVALID_COMPONENT = [
        '85073051927',   // field 07 — an ordinary RRN, not a BIS
        '85003003376',   // field 00
        '85123003363',   // field 12 (top of the RRN month range)
        '85133003370',   // field 13 (below the +20 band)
        '85193003315',   // field 19 (just below the +20 band)
        '85333003316',   // field 33 (just above the +20 band)
        '85393003358',   // field 39 (just below the +40 band)
        '85533003359',   // field 53 (just above the +40 band)
        '85603003311',   // field 60 (well above)
        '85993003390',   // field 99
    ];

    /**
     * InvalidDate.
     *
     * `88470004595` is a *known* month (field 47 = 07+40) with day `00`. Art. 5 of
     * the Royal Decree of 8 February 1991 is a single disjunctive rule — *"Si le
     * jour **ou** le mois de naissance … ne sont pas connus … les quatrième,
     * cinquième et sixième chiffres sont représentés par le chiffre zéro"* — so one
     * unknown component zeroes BOTH, and the decree provides no path to this shape.
     * The current BCSS data manual agrees: an incomplete birth date replaces *"le
     * mois et le jour"* with zeros. It was previously in VALID, labelled "month
     * known, day unknown" — a synthetic ratifying a shared source-reading error
     * that python-stdnum makes too.
     *
     * `80423005153` encodes 30 February (field 42 = 02+40, day 30) — a known month
     * and known day that is not a real calendar date. `30410100142` resolves only to
     * 2030-01-01 (2000s) — a future date rejected by future-birth-date rule (docs/reference/be.md#be-bis-provenance).
     */
    public const INVALID_DATE = ['88470004595', '80423005153', '30410100142'];

    /**
     * The unknown-sex counter parity is deliberately NOT enforced, and this is the
     * witness: `85273003470` carries an EVEN counter (034) in the `+20`
     * sex-unknown band, and it is in VALID.
     *
     * BCSS's current register page says a BIS creation counter is *"oneven … als
     * het geslacht niet gekend is"*. The **governing decree** does not: Art. 3
     * conditions the parity rule on the sex being known — *"**Si le sexe de la
     * personne est connu** au moment de l'attribution du numéro,** une personne de
     * sexe féminin se voit attribuer un numéro d'ordre pair, et une personne de sexe
     * masculin, un numéro d'ordre impair"* — and for the sex-unknown case prescribes
     * only the *"rang d'inscription"*, a plain sequential rank that produces both
     * parities. The BCSS sentence is undated and describes current creation
     * practice, while numbers issued across 35 years remain in circulation, and no
     * public oracle exists for BIS numbers. Promoting a current-practice sentence
     * over the instrument it summarises, with no reality gate, is exactly the shape
     * of the Lithuanian VAT false negative described in CONTRIBUTING.md (*A citation
     * that names the identifier*). Recorded as an open false-positive risk instead
     * (BIS partial birth dates and counter parity).
     */
    public const UNKNOWN_SEX_EVEN_COUNTER = '85273003470';
}
