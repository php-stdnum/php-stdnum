<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\FR\Nir;

/**
 * French NIR (numéro de sécurité sociale / INSEE) test corpus. No real
 * personal-ID numbers (GDPR, Privacy and disclosure): the two check digits of every valid row
 * are the `97 − (body mod 97)` control computed by the algorithm over a
 * machine-chosen body, cross-checked against python-stdnum `fr/nir` (agreement
 * on validity and reason for every row here).
 */
final class TestVectors
{
    /** Valid NIR (15 chars: sex YY MM dept commune serial + 2 check digits). */
    public const VALID = [
        '295109912608918',   // synthetic, born abroad (department 99, country 126)
        '185017520112339',   // synthetic
        '101010100100153',   // synthetic
        '185012A07300478',   // Corsica 2A -> 19 before the mod-97
        '185012B07300408',   // Corsica 2B -> 18 before the mod-97
    ];

    /** Corsica department forms (2A / 2B), which need the letter->numeric substitution. */
    public const VALID_CORSICA = ['185012A07300478', '185012B07300408'];

    /**
     * Accepted input forms that normalize to the canonical 15-digit value:
     * [input, canonical]. Spaces and dots are stripped.
     */
    public const NORMALIZES = [
        ['2 95 10 99 126 089 18', '295109912608918'],
        ['2.95.10.99.126.089.18', '295109912608918'],
        ['  295109912608918 ', '295109912608918'],
        ['1 85 01 2A 073 004 78', '185012A07300478'],
    ];

    /** Valid structure, wrong control digits -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['295109912608999', '185017520112330', '185012A07300400'];

    /** Right character classes, wrong length -> InvalidLength (short and long). */
    public const INVALID_LENGTH = ['29510991260891', '2951099126089180'];

    /**
     * Wrong character class: a non-digit outside the department field, or an
     * invalid department letter (only 2A/2B are letters) -> InvalidFormat.
     */
    public const INVALID_FORMAT = ['185012C07300478', 'A95109912608918', '2951099126089X8'];

    /**
     * Out-of-domain sex digit (position 1). INSEE (RNIPP, information/6665188)
     * fixes the NIR sex digit to "1 pour les hommes, 2 pour les femmes"; every
     * other value is unassignable for the NIR -> InvalidComponent. Each row has a
     * valid `97 − (body mod 97)` control (verified independently by the mod-97
     * algorithm), so before this rule it was wrongly accepted. The
     * provisional NIA identifiers (3/4/7/8) are a distinct number, not the NIR.
     */
    public const INVALID_COMPONENT = [
        '321127713123247',   // sex=3, check 47
        '021127713123203',   // sex=0, check 03 (below the domain)
        '921127713123238',   // sex=9, check 38 (above the domain)
    ];
}
