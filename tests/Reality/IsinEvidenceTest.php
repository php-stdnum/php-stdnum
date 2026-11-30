<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Isin;
use Stdnum\Tests\Reality\RealityCorpus;
use Stdnum\Tests\Reality\RealityGate;
use Stdnum\Tests\Reality\VatRealityRouting;

function isinObservedCorpusData(): array
{
    $capture = json_decode(file_get_contents(__DIR__.'/builders/captures/global-isin-instruments.json'), true, flags: JSON_THROW_ON_ERROR);
    $values = array_column(array_column($capture['observations'], 'instrument'), 'isin');

    return [
        'identifier' => Isin::class, 'country' => null, 'scheme' => 'global',
        'expectation' => RealityCorpus::EXPECT_ISSUED, 'source' => $capture['source'],
        'values' => $values, 'evidence' => array_combine($values, $capture['observations']),
    ];
}

function isinLoadObservedData(array $data): RealityCorpus
{
    $file = tempnam(sys_get_temp_dir(), 'isin-corpus-');
    try {
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR));

        return RealityCorpus::load($file);
    } finally {
        unlink($file);
    }
}

it('retains four attributed public security observations outside all VIES routing', function (): void {
    $corpus = null;
    $failure = null;
    try {
        $corpus = isinLoadObservedData(isinObservedCorpusData());
    } catch (Throwable $error) {
        $failure = $error::class;
    }
    expect($failure)->toBeNull()->and($corpus)->toBeInstanceOf(RealityCorpus::class);
    expect($corpus->country)->toBeNull()->and($corpus->scheme)->toBe('global')
        ->and($corpus->values)->toBe(['US0378331005', 'DE000BAY0017', 'DE000BASF111', 'FR0000121014'])
        ->and(RealityGate::run($corpus))->toMatchArray(['checked' => 4, 'violations' => []])
        ->and(VatRealityRouting::viesEligible(Isin::class))->toBeFalse()
        ->and(VatRealityRouting::partition([$corpus]))->toBe(['vies' => [], 'offlineOnly' => []]);
    expect(array_column(array_column($corpus->evidence, 'instrument'), 'name'))->toBe(['Apple Inc.', 'Bayer AG', 'BASF', 'LVMH']);
});

it('refuses malformed mixed missing or unrelated public instrument evidence', function (string $fault): void {
    $data = isinObservedCorpusData();
    $value = $data['values'][0];
    switch ($fault) {
        case 'national jurisdiction': $data['country'] = 'US';
            break;
        case 'missing scheme': unset($data['scheme']);
            break;
        case 'wrong identifier': $data['identifier'] = Stdnum\Global\Lei::class;
            break;
        case 'wrong authority': $data['evidence'][$value]['authority'] = 'gleif';
            break;
        case 'wrong source URL': $data['evidence'][$value]['source_url'] = 'https://example.invalid/';
            break;
        case 'wrong name': $data['evidence'][$value]['instrument']['name'] = 'Unqualified instrument';
            break;
        case 'wrong type': $data['evidence'][$value]['instrument']['type'] = 'Bond';
            break;
        case 'wrong ISIN': $data['evidence'][$value]['instrument']['isin'] = 'DE0001234565';
            break;
        case 'invalid timestamp': $data['evidence'][$value]['retrieved'] = '2026-02-30T00:00:00.000000Z';
            break;
        case 'missing version': unset($data['evidence'][$value]['instrument']['source_version']);
            break;
        case 'unrelated ownership': $data['evidence'][$value]['instrument']['owner'] = 'Unrelated';
            break;
        case 'inferred status': $data['evidence'][$value]['instrument']['active'] = true;
            break;
        case 'mixed VIES': $data['evidence'][$value]['vies'] = ['valid' => true];
            break;
        case 'missing row': array_pop($data['values']);
            break;
        case 'duplicate row': $data['values'][] = $value;
            break;
        case 'missing evidence': unset($data['evidence'][$value]);
            break;
        case 'misdated source': $data['source']['retrieved'] = '2000-01-01T00:00:00.000000Z';
            break;
        default: throw new LogicException('Unknown instrument evidence fault.');
    }
    expect(fn () => isinLoadObservedData($data))->toThrow(RuntimeException::class);
})->with([
    'national jurisdiction', 'missing scheme', 'wrong identifier', 'wrong authority',
    'wrong source URL', 'wrong name', 'wrong type', 'wrong ISIN', 'invalid timestamp',
    'missing version', 'unrelated ownership', 'inferred status', 'mixed VIES',
    'missing row', 'duplicate row', 'missing evidence', 'misdated source',
]);
