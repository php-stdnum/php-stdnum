<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\IT\PartitaIva;

/**
 * Partita IVA test corpus. Most values are algorithm-constructed synthetic
 * anchors or fictional/illustrative spec-conformance numbers (not real
 * taxpayers; check digit computed by the standard Luhn). The sole real number
 * is `06363391001`, the Agenzia delle Entrate's own published Partita IVA
 * (its site footer: «Codice Fiscale e Partita Iva: 06363391001»,
 * https://www.agenziaentrate.gov.it/portale/web/guest/privacy, read 2026-10-26;
 * organisation number, GDPR-safe).
 *
 * Every vector was cross-checked against python-stdnum `it/iva` during
 * authoring. Our posture is deliberately structural — 11 digits + Luhn, with no
 * office-code range check (IT Partita IVA) — so Luhn-valid numbers the oracle rejects on
 * its (under-sourced) office-code range are recorded as deliberate divergences in
 * {@see self::VALID_DIVERGES_FROM_ORACLE}, not fitted. The synthetic anchor
 * `70000000011` carries office 000 and is itself such a divergence.
 */
final class TestVectors
{
    /**
     * Valid anchors accepted by this library. `12345670017` (office 001) and
     * `99999999990` (office 999, a special code) also validate on the oracle; the
     * synthetic anchor `70000000011` carries office 000, which the oracle
     * rejects (InvalidComponent) — the same documented divergence as
     * {@see self::VALID_DIVERGES_FROM_ORACLE}, since we add no office-code range
     * check (IT Partita IVA). `06363391001` is the Agenzia delle Entrate's own
     * published Partita IVA (its site-footer specimen) — a real organisation number, GDPR-safe.
     */
    public const PUBLISHED = [
        '70000000011',
        '12345670017',
        '99999999990', // office 999 — special code accepted by the oracle too
        '06363391001', // Agenzia delle Entrate's own published P.IVA (IT Partita IVA)
    ];

    /**
     * Luhn-valid numbers we ACCEPT but the oracle REJECTS on its office-code
     * range (digits 8–10). We add no office-code range check (IT Partita IVA), so these
     * are valid for us: [number, oracle reason, note].
     */
    public const VALID_DIVERGES_FROM_ORACLE = [
        ['00115865008', 'invalid_component', 'office 500 — outside oracle range, valid Luhn'],
        ['10000000009', 'invalid_component', 'office 000 — outside oracle range, valid Luhn'],
        ['01234567897', 'invalid_component', 'office 678 — outside oracle range, valid Luhn'],
        ['00000000000', 'invalid_format', 'zero taxpayer id — oracle rejects, we accept (Luhn 0)'],
    ];

    /**
     * Accepted input forms that normalize to a canonical 11-digit value:
     * [input, canonical]. Surrounding separators are stripped and a leading
     * intracommunity "IT" prefix removed — matching the oracle's clean().
     */
    public const NORMALIZES = [
        ['IT70000000011', '70000000011'],
        ['IT 70000000011', '70000000011'],
        ['70-000-000-011', '70000000011'],
        ['  70000000011  ', '70000000011'],
    ];

    /** Wrong number of digits (alphabet OK) -> InvalidLength (Validation and typed failures). */
    public const INVALID_LENGTH = ['0011586095', '700000000110'];

    /**
     * Not all digits, or empty (nothing to classify) -> InvalidFormat. The
     * canonical guard order checks the character class before length, so `''` is
     * InvalidFormat, not InvalidLength (Validation and typed failures).
     */
    public const INVALID_FORMAT = ['0011586095X', '1234567890A', ''];

    /** Valid 11-digit structure, wrong Luhn check digit -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['00115860950', '12345670018']; // deliberate wrong Luhn check digit

    /*
     * Faker regression snapshots (seed). Partita IVA's faker is time-independent
     * (no date/age), so these pin only the seed. All are synthetic (Luhn check
     * computed by the algorithm) and re-validate. PHP-only pins guarding against
     * drift in the generation draw order or the shared PRNG.
     */
    public const FAKER_SEED_42 = '64861526842';
    public const FAKER_SEED_123 = '71423889741';
    public const FAKER_SEED_1 = '60599267493';
}
