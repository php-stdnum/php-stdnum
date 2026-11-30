<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\IE\Pps;

/**
 * Irish PPS number test corpus. No real personal-ID numbers (GDPR, Privacy and disclosure):
 * every row is algorithm-constructed (the check letter computed by the mod-23
 * algorithm). The PPS number carries no birth date, so there are no temporal
 * rows.
 */
final class TestVectors
{
    /**
     * Valid PPS numbers: the pre-2013 forms (bare, and with an ignored W/T/Z
     * suffix) and the 2013+ forms (A individual, B since 2024; a ninth-character
     * H is not a PPS number — see NOT_A_PPS_NINTH_H). All six are
     * algorithm-constructed; python-stdnum's suffix set has no Z, so `6238994GZ` is a
     * divergence.
     */
    public const VALID = [
        '6238994G',    // pre-2013
        '6238994GT',   // pre-2013 with the special final T (ignored)
        '6238994GW',   // pre-2013 married-women form (W ignored)
        '6238994GZ',   // pre-2013 legacy Z suffix (ignored) — discontinued for new
                       // issuance 2018-12-31 but pre-2018 holders remain (Revenue TDM
                       // 42-04-35A); rejecting it was a false-negative
        '6238994PA',   // 2013 format, individual (A weighted into the checksum)
        '1234567OB',   // 2024 format (B weighted); algorithm-constructed
    ];

    /**
     * Accepted input forms that normalize to the canonical value: [input,
     * canonical]. Whitespace and `-` are stripped; letters are upper-cased.
     */
    public const NORMALIZES = [
        ['6238994 G', '6238994G'],
        ['6238994-PA', '6238994PA'],
        ['6238994g', '6238994G'],
    ];

    /** Wrong mod-23 check letter -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['6238994F', '6238994VA'];

    /**
     * `H` in the NINTH position is not a PPS number. Revenue's Tax
     * Reference Numbers manual, reviewed February 2025: "A number for an
     * individual with H as the 9th character is not a PPS number." Such a number
     * was issued by LPT, and a company's tax reference may likewise end in H.
     * Accepting it returned a company/LPT reference from `Scope::kind(Person)`.
     *
     * `6238994JH` was previously a VALID vector, described as "2013 format,
     * non-natural person" -- the class docblock knew it was non-natural and
     * registered it under Person anyway.
     *
     * This concerns the ninth character ONLY. The eighth is the mod-23 check
     * letter over `WABCDEFGHIJKLMNOPQRSTUV`, which legitimately includes `H`,
     * `T` and `W` -- see NOT_A_PPS_CHECK_LETTER_H below.
     */
    public const NOT_A_PPS_NINTH_H = ['6238994JH', '1000000HH'];

    /**
     * `H` as the EIGHTH character is an ordinary mod-23 check letter and must
     * keep validating -- both alone and carrying a legacy ninth-character suffix.
     */
    public const CHECK_LETTER_H = ['1000000H', '1000037HW'];

    /** Wrong length -> InvalidLength (short and long). */
    public const INVALID_LENGTH = ['6238994', '6238994GAB'];

    /** A non-digit body -> InvalidFormat. */
    public const INVALID_FORMAT = ['6238X94G', '', '1!'];

    /**
     * The range extension from 1 January 2013: position 9 holds any letter other than
     * `W`, valued "A" = 1, "B" = 2, C = 3, etc. and weighted 9 (Department of Social
     * Protection, *Extension of the Personal Public Service Number Range*, last
     * modified 29/07/2011, archived). Check letters computed from that rule by an
     * independent script, not by the validator. `T`/`X`/`Z` are also read this way
     * (`PT`, `FX`, `AZ`), beside their legacy reading in which they are ignored.
     */
    public const VALID_RANGE_EXTENSION = [
        '1234567AC', '6238994KC', '1234567II', '1234567RJ', '1234567LQ', '1234567KV',
        '6238994BY', '1234567OY', '1234567PT', '1234567FX', '1234567AZ',
    ];

    /** Range-extension letters with a check letter the rule does not give -> InvalidChecksum. */
    public const INVALID_CHECKSUM_RANGE_EXTENSION = ['6238994GC', '6238994GY', '1234567FI'];
}
