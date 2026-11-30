<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LU;

/**
 * Which published check-digit series a {@see LegalMatricule} satisfies.
 *
 * Luxembourg publishes **two** check-digit computations for the 11-digit
 * legal-person matricule, and a statutory power to allocate outside both. The
 * value object accepts all three situations (rejecting the third would tell live,
 * government-listed entities their identifier is invalid), so this
 * enum is how a caller who needs the strict answer gets it:
 *
 * ```php
 * $m = LegalMatricule::parse($input);
 * if ($m->series === LegalMatriculeSeries::Unverified) {
 *     // structurally a matricule, but no published check digit confirms it
 * }
 * ```
 */
enum LegalMatriculeSeries: string
{
    /**
     * The ordinary series: `11 − (Σ dᵢ·wᵢ mod 11)`, remainder 1 unassigned.
     *
     * Règlement grand-ducal du 21 décembre 1987, Art. 1er (as replaced by the RGD
     * of 16 March 1994), point 2: *"L'indicatif autovérificateur correspond à la
     * différence entre 11 et le reste de la division par 11 de la somme des
     * produits obtenus en multipliant chacun des 10 premiers chiffres du numéro
     * d'identité par les facteurs respectifs 5, 4, 3, 2, 7, 6, 5, 4, 3 et 2, étant
     * entendu que les numéros engendrant, lors de la division précitée, un reste de
     * 1 ne sont pas attribués. Un reste de division zéro constitue le chiffre de
     * contrôle."* Every legal form uses it; 412 of the 414 matricules on the
     * government's e-invoicing roster satisfy it.
     */
    case Ordinary = 'ordinary';

    /**
     * The second series: `12 − (Σ dᵢ·wᵢ mod 11)`, remainder 2 unassigned —
     * **sociétés à responsabilité limitée only** (legal-form code `24`).
     *
     * Arrêté ministériel du 30 mars 2022 *"fixant les critères des numéros
     * d'identification à attribuer aux sociétés à responsabilité limitée"*:
     * *"Lorsque la limite supérieure pour le numéro d'ordre est atteinte, un
     * deuxième indicatif vérificateur est calculé … Un reste de division 0 constitue
     * le chiffre de contrôle 1, un reste de division 1 constitue le chiffre de
     * contrôle 0."* Its title names the class, so it is scoped to that class: the
     * identical wording exists in the 1994 RGD for **natural** persons and nowhere
     * for any other legal form (exhaustive Legilux SPARQL search, 2026-07-21).
     */
    case Second = 'second';

    /**
     * Structurally a legal-person matricule, but its check digit satisfies neither
     * published series.
     *
     * Art. 1(3) empowers the Centre Informatique de l'État to allocate *"un numéro
     * d'après des critères alternatifs qu'il détermine et qui sont à approuver par le
     * Ministre"* — ministerial approval, **not** publication. The state's own live
     * e-invoicing roster carries two such matricules (both ASBLs), so this class is
     * not hypothetical. Accepted, but corroborating no checksum.
     */
    case Unverified = 'unverified';
}
