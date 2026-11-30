<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\SE\Vat;

/**
 * Swedish VAT (momsregistreringsnummer) test corpus. `222222222201` is the
 * algorithm-constructed synthetic; the other numbers are a 9-digit base
 * plus its Luhn check digit and the fixed `01` group suffix, computed by the
 * algorithm. No real VAT numbers. Cross-checked against python-stdnum `se/vat`
 * with zero divergences on validity and reason (SE VAT (momsregistreringsnummer)).
 *
 * Provenance: values here that also appear in python-stdnum's docstrings are not
 * external evidence. A docstring is not a published authority example, and these
 * check digits are computed by this library's own implementation -- so they are
 * synthetics that happen to coincide.
 */
final class TestVectors
{
    /** Algorithm-constructed synthetic: `SE 222222222201`. */
    public const PUBLISHED = '222222222201';

    /** Valid numbers: a 10-digit organisationsnummer (Luhn-checked) + `01`. */
    public const VALID = ['222222222201', '556036040501', '212000101701', '802002438901', '999888777301'];

    /**
     * Accepted input forms that normalize to the canonical 12 digits: [input,
     * canonical]. Separators, whitespace and a leading `SE` prefix are handled.
     */
    public const NORMALIZES = [
        ['SE222222222201', '222222222201'],
        ['SE 2222.2222.2201', '222222222201'],
        ['222222222201', '222222222201'],
    ];

    /** Valid structure, the org number fails its Luhn check -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['123456789101', '556036040401'];

    /** All digits and ending `01`, but the wrong count -> InvalidLength. */
    public const INVALID_LENGTH = ['12345678901', '22222222220101', '1234567897'];

    /**
     * Twelve digits that do not end in `01`, a non-digit, or an empty string ->
     * InvalidFormat. A wrong-length all-digit value (e.g. the ten-digit
     * `1234567897`) is InvalidLength under the canonical guard order (Validation and typed failures).
     */
    public const INVALID_FORMAT = ['123456789702', 'O23456789701', ''];
}
