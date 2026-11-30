<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\LU\LegalMatricule;

/**
 * Luxembourg legal-person matricule test corpus. Neither python-stdnum nor
 * stdnum-js implements this number, so there is no differential oracle. Vectors
 * are algorithm-constructed from the primary texts, independently of the
 * validator — **each series from its own instrument**:
 *
 *   - ordinary `11 − r` (remainder 1 unassigned): Règlement grand-ducal du
 *     21 décembre 1987, Art. 1er, as replaced by the RGD of 16 March 1994;
 *   - second `12 − r` (remainder 2 unassigned), legal form 24 only: Arrêté
 *     ministériel du 30 mars 2022 *"fixant les critères des numéros
 *     d'identification à attribuer aux sociétés à responsabilité limitée"*.
 *
 * The two live matricules that satisfy neither series are **not** here: they are
 * real, government-published registrations and live in the reality corpus
 * (`tests/Reality/corpora/lu-legal-matricule-issued.json`), where an authority —
 * not this project — vouches for them. Provenance: LU legal-person matricule (11-digit company NIF), Legal-entity matricule check series.
 */
final class TestVectors
{
    /**
     * Valid legal-person matricules: `AAAA FF NNNN C` with a legal-form code in
     * `20..99`. Covers a known year, the unknown-year `0000` (foreign entity), and
     * the legal-form / sequence endpoints.
     */
    public const VALID = [
        '20242000014',   // year 2024, form 20, seq 0001
        '19953000426',   // year 1995, form 30, seq 0042
        '00002501007',   // year 0000 (unknown, foreign entity), form 25, seq 0100
        '20109999998',   // year 2010, form 99 (max), seq 9999 (max)
    ];

    /**
     * Accepted input forms that normalize to the canonical 11-digit value:
     * [input, canonical]. Dashes and whitespace are stripped.
     */
    public const NORMALIZES = [
        ['2024-2000-014', '20242000014'],
        ['2024 2000 014', '20242000014'],
        ['  20242000014 ', '20242000014'],
    ];

    /**
     * Second-series matricules: legal form **24** (société à responsabilité
     * limitée) with the check digit computed as `12 − r` per the AM of 30 March
     * 2022. Each is the same base as a VALID ordinary vector would be, one check
     * digit apart, so the two series are demonstrably distinct.
     *
     * `20212400019`: base `2021240001`, Σ·w mod 11 = 3 → ordinary 8, second 9.
     * `20212499996`: base `2021249999`, Σ·w mod 11 = 6 → ordinary 5, second 6.
     */
    public const SECOND_SERIES = ['20212400019', '20212499996'];

    /**
     * Accepted as {@see \Stdnum\LU\LegalMatriculeSeries::Unverified} — structurally
     * a matricule, but matching no series **published for this legal form**. Each
     * one is a form-scoping witness: all three carry a check digit the second
     * series *would* produce, on a legal form the 2022 Order does not name, so
     * they must be `Unverified` rather than `Second`.
     *
     * `20212500013`: form 25, base `2021250001`, r = 9 → ordinary 2, second 3.
     * `20242000015`: form 20, base `2024200001`, r = 7 → ordinary 4, second 5.
     * `20242000090`: form 20, base `2024200009`, r = 1 → ordinary unassigned, second 0.
     */
    public const UNVERIFIED = ['20212500013', '20242000015', '20242000090'];

    /** Wrong length -> InvalidLength (short and long). */
    public const INVALID_LENGTH = ['2024200001', '202420000140'];

    /** A non-digit -> InvalidFormat. */
    public const INVALID_FORMAT = ['2024X000014', ''];

    /**
     * InvalidComponent: a legal-form code (positions 5-6) outside `20..99`.
     * `19940705129` is the *historical natural-person* 11-digit matricule
     * (`1994 07 05` = a July-5 birth date, month `07` there) — it carries a valid
     * mod-11 check (the schemes share the kernel) but is not a legal person; the
     * rest walk the edge (`00`, `12`, `18`, `19`).
     */
    public const INVALID_COMPONENT = [
        '19940705129',   // historical natural-person form (month 07 at pos 5-6)
        '20240000017',   // form 00
        '20241200015',   // form 12 (top of the natural-person month range)
        '20241800014',   // form 18 (just below the legal band)
        '20241900013',   // form 19 (just below 20)
    ];

    /**
     * Sequence `0000` is outside the ordinary scheme. Art. 1(2)(c) of the
     * Grand-Ducal Regulation of 21 December 1987 (as replaced 16 March 1994):
     * *"un numéro d'ordre à 4 chiffres distinguant les personnes morales
     * constituées la même année (0001 à 9999)"*.
     *
     * Note the contrast with the YEAR field, where `0000` IS valid — Art. 1(2)(a)
     * allows *"4 zéros"* when the year of constitution is unknown, which is why
     * `00002501007` remains in VALID. The scheme uses zero-filled components
     * deliberately; only the sequence excludes 0000.
     */
    public const SEQUENCE_ZERO = ['20262000002', '19953000000', '20109900002'];
}
