<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Tests\Reality\RealityCorpus;
use Stdnum\Tests\Reality\VatRealityRouting;

/*
 * Does authority routing account for every issued national VAT corpus?
 *
 * Exercise both authority check entry points against registry VAT membership,
 * including the Italian Partita IVA whose class name contains no VAT suffix.
 */

it('routes every issued national VAT type to VIES or explicitly offline authority evidence', function (): void {
    $corpora = RealityCorpus::all();
    $partition = VatRealityRouting::partition($corpora);
    $selected = [...$partition['vies'], ...$partition['offlineOnly']];

    $selectedIssued = array_values(array_unique(array_map(
        static fn (RealityCorpus $c): string => $c->identifier,
        array_filter($selected, static fn (RealityCorpus $c): bool => $c->expectation === RealityCorpus::EXPECT_ISSUED),
    )));

    // Derived independently of the selector under test: walk the registry, then
    // ask which of those classes has an `issued` corpus committed.
    $expected = [];
    foreach (Registry::byKind(Kind::Vat) as $entry) {
        $issued = array_filter(
            RealityCorpus::forIdentifier($entry['class'], $corpora),
            static fn (RealityCorpus $c): bool => $c->expectation === RealityCorpus::EXPECT_ISSUED,
        );

        if ($entry['iso'] !== 'EU' && $issued !== []) {
            $expected[] = $entry['class'];
        }
    }

    sort($selectedIssued);
    sort($expected);

    expect($selectedIssued)->toBe($expected);

    // The regression pin: this is the exact type the spelling selector dropped.
    expect($selectedIssued)->toContain(Stdnum\IT\PartitaIva\PartitaIva::class);
});
