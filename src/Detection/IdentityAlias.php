<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Detection;

use Stdnum\BG\Egn as BulgarianEgn;
use Stdnum\BG\Vat as BulgarianVat;
use Stdnum\CZ\Rc as CzechRc;
use Stdnum\CZ\Vat as CzechVat;
use Stdnum\ES\Dni as SpanishDni;
use Stdnum\ES\Vat as SpanishVat;
use Stdnum\LV\PersonasKods as LatvianPersonasKods;
use Stdnum\LV\Vat as LatvianVat;

/**
 * The declared **same-identifier** relation for detection collapse.
 *
 * Some jurisdictions register one physical number under two type-views: a natural
 * person's VAT number IS their personal/tax number, byte-for-byte. When a value
 * validates as both the VAT-view and the base personal type, the two candidates are
 * one identification counted twice — the same shape of redundancy that
 * {@see \Stdnum\Contract\DispatchingDetectable} collapses for the EU\Vat facade, and
 * {@see Detector::collapseAliases()} collapses here: the VAT-view drops, the base
 * survives carrying both facet sets.
 *
 * The issuing register determines which views describe the same identifier.
 *
 * The collapse fires per value, only when the base type ALSO matched the same
 * string, so a VAT-view on a non-personal branch (a Spanish CIF, a Czech IČO, a
 * Bulgarian ЕИК, a Latvian legal code) — which the base personal type rejects —
 * never collapses and stands as its own VAT candidate.
 *
 * Other overlaps can involve distinct registrations. Slovak VAT checks the
 * ten-digit tax field on structure; its overlap with a birth number does not
 * identify the two. A Swedish VAT includes a suffix. Irish VAT and PPS share
 * arithmetic without an established identity. Those candidates stay separate.
 *
 * @internal
 */
final class IdentityAlias
{
    /**
     * Maps each VAT-view class to the personal identifier class for the same official number.
     *
     * @return array<class-string, class-string>
     */
    public static function relation(): array
    {
        return [
            // ES\Vat (NIF) — "Spain's universal fiscal identifier — one number is a
            // natural person's tax ID, a company's, and the VAT number" (src/ES/Vat.php).
            // The natural-person NIF IS the DNI number + control letter.
            SpanishVat::class => SpanishDni::class,

            // CZ\Vat (DIČ) — "an individual identified by the RČ (Rodné číslo, the
            // Czech birth number)" (src/CZ/Vat.php); § 130 daňového řádu makes the RČ
            // the natural-person tax-subject identifier.
            CzechVat::class => CzechRc::class,

            // BG\Vat (ДДС) — "a physical person … valid when it matches ANY of three
            // schemes: an EGN" (src/BG/Vat.php). A physical person's VAT IS the ЕГН.
            BulgarianVat::class => BulgarianEgn::class,

            // LV\Vat (PVN) — "the two personal forms … backing the standalone personas
            // kods" (src/LV/Vat.php). A natural person's VAT IS the personas kods.
            LatvianVat::class => LatvianPersonasKods::class,
        ];
    }

    /**
     * The base personal type a VAT-view duplicates, or null when the type is not a
     * declared same-identifier alias.
     *
     * @param  class-string  $aliasView
     * @return class-string|null
     */
    public static function canonicalFor(string $aliasView): ?string
    {
        return self::relation()[$aliasView] ?? null;
    }
}
