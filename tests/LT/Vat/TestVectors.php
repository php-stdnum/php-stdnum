<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\LT\Vat;

/**
 * Lithuanian VAT (PVM) test corpus. `210000011` (9-digit organisation),
 * `310000000017` (12-digit temporarily registered) and `410000000018` (12-digit)
 * are algorithm-constructed synthetic anchors (VIES-unassigned), each
 * computed by this library's own two-stage check; all three resolve at the first
 * stage. The rest are algorithm-constructed. No real VAT numbers.
 *
 * Every valid vector carries the PVM index `1` in the penultimate (8th/11th)
 * position, the rule this library enforces at both lengths (VAT number (PVM mokėtojo kodas); see
 * {@see NOT_PVM_INDEX_ONE}) and python-stdnum applies too, so they all agree with
 * python-stdnum. The second checksum stage is exercised by {@see SECOND_STAGE}.
 */
final class TestVectors
{
    /** Algorithm-constructed synthetic anchor (organisation, 9-digit). */
    public const PUBLISHED = '210000011';

    /**
     * Valid here and in python-stdnum: two 9-digit organisations and three 12-digit
     * numbers, each carrying the PVM index `1` and checked at the first stage (the
     * second stage is {@see SECOND_STAGE}).
     */
    public const VALID = ['210000011', '310000000017', '410000000018', '200001111', '300000000913'];

    /**
     * Accepted input forms that normalize to the canonical digits: [input,
     * canonical]. Separators, whitespace and a leading `LT` prefix are handled.
     */
    public const NORMALIZES = [
        ['LT 310000000017', '310000000017'],
        ['LT210000011', '210000011'],
        ['lt-210000011', '210000011'],
        ['210000011', '210000011'],
    ];

    /** Wrong two-stage check digit -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['149673830614', '193988017'];

    /** Not nine or twelve digits -> InvalidLength. */
    public const INVALID_LENGTH = ['19398801', '3100000000171'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['19398801A', ''];

    /**
     * Twelve-digit numbers with a correct check digit whose penultimate digit is
     * not `1` -> InvalidComponent.
     *
     * The penultimate digit of a twelve-digit code is the **PVM indeksas**. VMI
     * order No. 178 as in force from 2026-04-01 composes the code in point 23 as
     * prefix `LT` + a ten-digit unique sequence + *"PVM indekso „1“"* + the check
     * digit, and VMI's i.MAS-MMIS v5.0 technical specification states it as the
     * validation error 32005, *"PVM kodo priespaskutinis skaicius turi buti 1"*,
     * for its twelve-digit PVM block (VAT number (PVM mokėtojo kodas)). Every one of the 137,808
     * twelve-digit codes in VMI's taxpayer register carries it (2026-11-02).
     *
     * `410000000022` and `000000000059` take their check digit from the second
     * stage, `310000000005` from the first. The nine-digit form is held to the
     * index too: {@see NOT_PVM_INDEX_ONE}.
     */
    public const TWELVE_DIGIT_NOT_INDEX_ONE = ['410000000022', '000000000059', '310000000005'];

    /**
     * Checksum-valid numbers whose penultimate digit is not `1` -> InvalidComponent,
     * at both lengths.
     *
     * The penultimate digit is the **PVM indeksas**. Twelve digits: VMI order
     * No. 178 as in force, point 23 (above). Nine digits: the same order composed
     * the code of a legal person registered as a VAT payer before 2004-03-14 as
     * prefix `LT` + its legal-entity code + *"PVM indekso „1“"* + the check digit,
     * in every consolidated version from 2004-03-15 to 2014-06-29. That sentence
     * governs every code of the form: no nine-digit code has been issued since
     * 2004-03-14 (a VAT payer registered from 2004-03-15 is given twelve digits,
     * and VMI order VA-16 replaced the irregular nine-digit codes with twelve-digit
     * ones). VA-16, in force, keeps the nine-digit codes in use, and every one of
     * the 38,827 nine-digit codes in VMI's taxpayer register carries the index
     * (2026-11-02; VAT number (PVM mokėtojo kodas)).
     *
     * `200000301` (nine digits, penultimate 0) and the two twelve-digit values are
     * algorithm-constructed.
     */
    public const NOT_PVM_INDEX_ONE = ['200000301', '410000000022', '000000000059'];

    /**
     * Bodies whose first pass yields remainder 10, so the check digit comes from
     * the **second** stage — at both lengths.
     *
     * These replace the former `LEGAL_ENTITY_NEVER_ISSUED` pair, which asserted
     * that a nine-digit code of this shape is never issued. It is: `582324414`
     * (first pass 10, second-stage digit 4) is a live VAT registration that EU
     * VIES returns as VALID, held in `tests/Reality/corpora/lt-vat-issued.json`.
     * The rule came from the OECD sheet's **legal-entity code** section — a
     * different identifier — and the vectors written to prove it were computed by
     * the very code they were meant to test.
     *
     * `200000017` and `300000000516` are algorithm-constructed from the cascade
     * and confirmed VIES-unassigned on 2026-07-20, so they exercise the branch
     * without carrying anyone's registration.
     */
    public const SECOND_STAGE = ['200000017', '300000000516'];
}
