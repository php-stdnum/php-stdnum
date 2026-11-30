<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\AT\Vnr;

/**
 * Austrian Versicherungsnummer test corpus. No real SVNRs (GDPR, Privacy and disclosure): every
 * value is algorithm-constructed (a synthetic serial + `DDMMYY` completed by its
 * mod-11 check digit), except `7829280755`, the Dachverband's own example
 * (sozialversicherung.at, "Was ist die Versicherungsnummer?": «Die vollständige
 * Versicherungsnummer lautet daher 7829 28 07 55»). Every row is cross-checked against the python-stdnum
 * `at/vnr` oracle.
 */
final class TestVectors
{
    /**
     * Valid Versicherungsnummern. `3458131380` carries **month 13** — a
     * legitimately-issued artificial date — proving the date portion is not
     * validated (AT Versicherungsnummer).
     */
    public const VALID = ['7241010180', '7829280755', '1008150390', '3458131380', '9995010100'];

    /**
     * Accepted input forms that normalize to the canonical 10 digits:
     * [input, canonical]. The conventional `SSSK DDMMYY` whitespace is stripped.
     */
    public const NORMALIZES = [
        ['7241 010180', '7241010180'],
        ['7829 280755', '7829280755'],
    ];

    /** A wrong check digit -> InvalidChecksum (`7241010180` with the check 1→0). */
    public const INVALID_CHECKSUM = ['7240010180'];

    /**
     * A leading `0` -> InvalidComponent (the serial is 100–999). python-stdnum
     * reports this as InvalidFormat — the one reason divergence (AT Versicherungsnummer).
     */
    public const INVALID_COMPONENT = ['0123456789'];

    /** A wrong length -> InvalidLength (nine and eleven digits). */
    public const INVALID_LENGTH = ['123401801', '72410101800'];

    /** A non-digit value -> InvalidFormat. */
    public const INVALID_FORMAT = ['724101018A'];
}
