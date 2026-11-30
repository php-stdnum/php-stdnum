<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Tests\Reality\RealityCorpus;
use Stdnum\Tests\Reality\VatRealityRouting;
use Stdnum\Verification\ExistenceVerifiable;

// Abstract capability specimens are test-only registry entries. They never
// validate a number or claim to have received an authority response.
abstract class RealityRoutingNationalOnly implements NationalVatNumber
{
}
abstract class RealityRoutingExistenceOnly implements ExistenceVerifiable
{
}

/** @return list<string> */
function expectedViesCorpusFilenames(): array
{
    // Independent service population: every existing EU file, including both
    // DK and LV siblings. Values are read from each actual file, never retyped.
    return [
        'at-vat-issued.json', 'be-vat-issued.json', 'bg-vat-issued.json',
        'cy-vat-issued.json', 'cz-vat-issued.json', 'de-vat-issued.json',
        'dk-vat-issued.json', 'dk-vat-se-numbers-issued.json', 'ee-vat-issued.json',
        'es-vat-issued.json', 'fi-vat-issued.json', 'fr-vat-issued.json',
        'gr-vat-issued.json', 'hr-vat-issued.json', 'hu-vat-issued.json',
        'ie-vat-issued.json', 'it-vat-issued.json', 'lt-vat-issued.json',
        'lu-vat-issued.json', 'lv-vat-issued.json', 'lv-vat-register-issued.json',
        'mt-vat-issued.json', 'nl-vat-issued.json', 'pl-vat-issued.json',
        'pt-vat-issued.json', 'ro-vat-issued.json', 'se-vat-issued.json',
        'si-vat-issued.json', 'sk-vat-issued.json',
    ];
}

/** @param list<RealityCorpus> $corpora */
function assertOriginalViesCorpusPopulation(array $corpora): void
{
    $expected = [];
    foreach (expectedViesCorpusFilenames() as $name) {
        $file = __DIR__.'/corpora/'.$name;
        $raw = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $expected[$name] = [$file, $raw['identifier'], $raw['country'], $raw['expectation'], $raw['values']];
    }
    $actual = [];
    foreach ($corpora as $corpus) {
        $actual[basename((string) $corpus->file)] = [$corpus->file, $corpus->identifier, $corpus->country, $corpus->expectation, $corpus->values];
    }
    ksort($expected);
    ksort($actual);

    expect($corpora)->toHaveCount(29)
        ->and($actual)->toBe($expected)
        ->and(array_sum(array_map(static fn (RealityCorpus $corpus): int => count($corpus->values), $corpora)))->toBe(1813);
}

it('partitions all issued national VAT corpora and preserves every original EU file and value', function (): void {
    expect(class_exists(VatRealityRouting::class))->toBeTrue();
    $all = RealityCorpus::all();
    $partition = VatRealityRouting::partition($all);
    assertOriginalViesCorpusPopulation($partition['vies']);

    $allIssuedVat = array_values(array_filter(
        RealityCorpus::ofKind(Kind::Vat, $all),
        static fn (RealityCorpus $corpus): bool => $corpus->expectation === RealityCorpus::EXPECT_ISSUED && $corpus->country !== 'EU',
    ));
    $joined = [...$partition['vies'], ...$partition['offlineOnly']];
    $identity = static fn (RealityCorpus $corpus): string => (string) $corpus->file;
    $expected = array_map($identity, $allIssuedVat);
    $actual = array_map($identity, $joined);
    sort($expected);
    sort($actual);
    expect($actual)->toBe($expected)
        ->and(array_intersect(array_map($identity, $partition['vies']), array_map($identity, $partition['offlineOnly'])))->toBe([]);
});

it('requires exact registered national VAT identity and EU scope with both live capabilities', function (): void {
    expect(class_exists(VatRealityRouting::class))->toBeTrue();
    expect(VatRealityRouting::viesEligible(Stdnum\DE\Vat::class))->toBeTrue()
        ->and(VatRealityRouting::viesEligible(Stdnum\IT\PartitaIva\PartitaIva::class))->toBeTrue()
        ->and(VatRealityRouting::viesEligible(Stdnum\EU\Vat::class))->toBeFalse()
        ->and(VatRealityRouting::viesEligible(Stdnum\NO\Organisasjonsnummer::class))->toBeFalse()
        ->and(VatRealityRouting::viesEligible('Unregistered\\Vat'))->toBeFalse();

    $entries = Registry::all();
    $property = new ReflectionProperty(Registry::class, 'entries');
    $base = Registry::resolve('de.vat');
    foreach ([
        $base + [],
        array_replace($base, ['iso' => 'NO']),
        array_replace($base, ['iso' => 'EU']),
        array_replace($base, ['kind' => Kind::Tax->value, 'kinds' => [Kind::Tax->value]]),
        array_replace($base, ['class' => RealityRoutingNationalOnly::class]),
        array_replace($base, ['class' => RealityRoutingExistenceOnly::class]),
    ] as $index => $entry) {
        $property->setValue(null, [$entry]);
        expect(VatRealityRouting::viesEligible($entry['class']))->toBe($index === 0);
    }
    $property->setValue(null, []);
    expect(VatRealityRouting::viesEligible(Stdnum\DE\Vat::class))->toBeFalse();
    $property->setValue(null, $entries);
});

it('detects a dropped EU sibling, Italy and a country/class collision', function (): void {
    expect(class_exists(VatRealityRouting::class))->toBeTrue();
    $vies = VatRealityRouting::partition(RealityCorpus::all())['vies'];
    foreach (['dk-vat-issued.json', 'lv-vat-issued.json', 'it-vat-issued.json'] as $omitted) {
        $damaged = array_values(array_filter($vies, static fn (RealityCorpus $corpus): bool => basename((string) $corpus->file) !== $omitted));
        expect(fn () => assertOriginalViesCorpusPopulation($damaged))->toThrow(PHPUnit\Framework\AssertionFailedError::class);
    }
    $collision = [];
    foreach ($vies as $corpus) {
        $collision[$corpus->country.' '.$corpus->identifier] = $corpus;
    }
    expect($collision)->toHaveCount(27)
        ->and(fn () => assertOriginalViesCorpusPopulation(array_values($collision)))->toThrow(PHPUnit\Framework\AssertionFailedError::class);
});

it('retains Norwegian issued evidence offline without extending EU delegation', function (): void {
    $all = RealityCorpus::all();
    $norwegian = RealityCorpus::forIdentifier(Stdnum\NO\Vat::class, $all);
    expect($norwegian)->toHaveCount(1);
    $corpus = $norwegian[0];
    $partition = VatRealityRouting::partition($all);

    expect($corpus->expectation)->toBe(RealityCorpus::EXPECT_ISSUED)
        ->and($corpus->values)->toHaveCount(4)
        ->and(array_values(array_filter($partition['offlineOnly'], static fn (RealityCorpus $item): bool => $item->identifier === Stdnum\NO\Vat::class)))->toBe([$corpus])
        ->and(VatRealityRouting::viesEligible(Stdnum\NO\Vat::class))->toBeFalse()
        ->and(is_a(Stdnum\NO\Vat::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Stdnum\NO\Vat::class, ExistenceVerifiable::class, true))->toBeFalse()
        ->and(Stdnum\EU\Vat::isValid('NO123456785MVA'))->toBeFalse();

    $summary = VatRealityRouting::offlineSummary($corpus);
    expect($summary)->toContain('no-vat-issued.json', 'Brønnøysundregistrene', 'https://data.brreg.no/enhetsregisteret/api/enheter', 'values=4', 'OFFLINE-ONLY authority evidence', 'replayed offline', 'no live provider ran');
    foreach ($corpus->evidence as $row) {
        expect($summary)->toContain($row['retrieved']);
    }
});

it('keeps offline-only evidence out of an unavailable live technical probe', function (): void {
    $partition = VatRealityRouting::partition(RealityCorpus::all());
    expect($partition['offlineOnly'])->toHaveCount(13);
    $calls = [];
    // A transport stand-in records the routing boundary and has no authority
    // reply. It proves no-routing, never any external valid/invalid agreement.
    $unavailable = static function (string $country, string $value) use (&$calls): Stdnum\Tests\Reality\RealityVerdict {
        $calls[] = [$country, $value];

        return Stdnum\Tests\Reality\RealityVerdict::Indeterminate;
    };
    $liveConfirmed = $liveInvalid = $liveIndeterminate = 0;
    foreach ($partition['vies'] as $corpus) {
        foreach ($corpus->values as $value) {
            $verdict = $unavailable($corpus->country, $value);
            match ($verdict) {
                Stdnum\Tests\Reality\RealityVerdict::Valid => $liveConfirmed++,
                Stdnum\Tests\Reality\RealityVerdict::Indeterminate => $liveIndeterminate++,
                default => $liveInvalid++,
            };
        }
    }
    expect($calls)->toHaveCount(1813)
        ->and(array_column($calls, 0))->not->toContain('NO')
        ->and(array_column($calls, 0))->not->toContain('CH')
        ->and(array_column($calls, 0))->not->toContain('GB')
        ->and(array_column($calls, 0))->not->toContain('AD', 'BA', 'BH', 'CA', 'EG', 'FO', 'IS', 'JP', 'OM', 'ZA')
        ->and($liveConfirmed)->toBe(0)
        ->and($liveInvalid)->toBe(0)
        ->and($liveIndeterminate)->toBe(1813);
    foreach ($partition['offlineOnly'] as $corpus) {
        foreach ($corpus->values as $value) {
            expect(array_column($calls, 1))->not->toContain($value);
        }
    }
});
