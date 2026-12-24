<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Reality;

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;

/** Development-only routing: CA/CH/GB/NO evidence stays offline; VAT alone is not VIES eligibility. */
final class VatRealityRouting
{
    /** Adding a new EU delegate does not authorize submitting its corpus to VIES. */
    private const array VIES_SELECTORS = [
        'at.vat', 'be.vat', 'bg.vat', 'cy.vat', 'cz.vat', 'de.vat', 'dk.vat', 'ee.vat', 'es.vat',
        'fi.vat', 'fr.vat', 'gr.vat', 'hr.vat', 'hu.vat', 'ie.vat', 'it.partita_iva', 'lt.vat', 'lu.vat',
        'lv.vat', 'mt.vat', 'nl.vat', 'pl.vat', 'pt.vat', 'ro.vat', 'se.vat', 'si.vat', 'sk.vat',
    ];

    /**
     * Every issued national VAT corpus belongs to exactly one partition. Keep
     * lists of files, rather than indexing by country/type: DK and LV each have
     * two distinct issued corpora.
     *
     * @param  list<RealityCorpus>  $corpora
     * @return array{vies: list<RealityCorpus>, offlineOnly: list<RealityCorpus>}
     */
    public static function partition(array $corpora): array
    {
        $vies = $offlineOnly = [];
        foreach (RealityCorpus::ofKind(Kind::Vat, $corpora) as $corpus) {
            if ($corpus->expectation !== RealityCorpus::EXPECT_ISSUED || $corpus->country === Iso::EU->value) {
                continue;
            }
            if (self::viesEligible($corpus->identifier)) {
                $vies[] = $corpus;
            } else {
                $offlineOnly[] = $corpus;
            }
        }

        return ['vies' => $vies, 'offlineOnly' => $offlineOnly];
    }

    /** Check the exact registered type and the separate scope of this development probe. */
    public static function viesEligible(string $identifier): bool
    {
        foreach (Registry::all() as $entry) {
            if ($entry['class'] !== $identifier) {
                continue;
            }

            return in_array(Kind::Vat->value, Registry::kindsOf($entry), true)
                && $entry['iso'] !== null
                && in_array(Iso::from($entry['iso']), Region::EU->members(), true)
                && is_a($identifier, NationalVatNumber::class, true)
                && in_array($entry['id'], self::VIES_SELECTORS, true);
        }

        return false;
    }

    /** Describe retained authority evidence without counting it as a live observation. */
    public static function offlineSummary(RealityCorpus $corpus): string
    {
        $observations = [];
        foreach ($corpus->evidence as $row) {
            $observations[] = $row['retrieved'];
        }
        if ($observations === []) {
            $observations[] = (string) ($corpus->source['retrieved'] ?? $corpus->source['fetched'] ?? 'not recorded');
        }
        $observations = array_values(array_unique($observations));
        sort($observations);

        return sprintf(
            '%s source=%s endpoint=%s values=%d observed=%s — OFFLINE-ONLY authority evidence; replayed offline; no live provider ran.',
            basename((string) $corpus->file),
            (string) ($corpus->source['authority'] ?? 'not recorded'),
            (string) ($corpus->source['endpoint'] ?? 'not recorded'),
            count($corpus->values),
            implode(', ', $observations),
        );
    }
}
