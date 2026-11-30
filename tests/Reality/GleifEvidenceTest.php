<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Lei;
use Stdnum\Tests\Reality\RealityCorpus;
use Stdnum\Tests\Reality\RealityGate;
use Stdnum\Tests\Reality\VatRealityRouting;

function leiObservedCorpusData(): array
{
    $capture = json_decode(file_get_contents(__DIR__.'/builders/captures/global-lei-gleif.json'), true, flags: JSON_THROW_ON_ERROR);
    $values = array_column(array_column($capture['observations'], 'gleif'), 'lei');

    return [
        'identifier' => Lei::class, 'country' => null, 'scheme' => 'global',
        'expectation' => RealityCorpus::EXPECT_ISSUED, 'source' => $capture['source'],
        'values' => $values, 'evidence' => array_combine($values, $capture['observations']),
    ];
}

function leiLoadObservedData(array $data): RealityCorpus
{
    $file = tempnam(sys_get_temp_dir(), 'lei-corpus-');
    try {
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR));

        return RealityCorpus::load($file);
    } finally {
        unlink($file);
    }
}

it('replays the three bounded GLEIF legal organisations with a global identity and separate observed statuses', function (): void {
    $corpus = null;
    $failure = null;
    try {
        $corpus = leiLoadObservedData(leiObservedCorpusData());
    } catch (Throwable $error) {
        $failure = $error::class;
    }
    expect($failure)->toBeNull()->and($corpus)->toBeInstanceOf(RealityCorpus::class);
    expect($corpus->country)->toBeNull()->and($corpus->scheme)->toBe('global')
        ->and($corpus->values)->toBe(['506700GE1G29325QX363', '8I5DZWZKVSZI1NUHU748', '7H6GLXDRUGQFU57RNE97'])
        ->and(RealityGate::run($corpus))->toMatchArray(['checked' => 3, 'violations' => []])
        ->and(VatRealityRouting::viesEligible(Lei::class))->toBeFalse()
        ->and(VatRealityRouting::partition([$corpus]))->toBe(['vies' => [], 'offlineOnly' => []]);
    foreach ($corpus->evidence as $row) {
        expect($row['gleif']['entity_status'])->toBe('ACTIVE')
            ->and($row['gleif']['registration_status'])->toBe('ISSUED')
            ->and($row['gleif']['source_version'])->toBe('GLEIF API v1 / LEI-CDF 3.1');
    }
    // These two historical corporate records contradict a universal reserved-00 rejection.
    expect(substr($corpus->values[1], 4, 2))->toBe('ZW')
        ->and(substr($corpus->values[2], 4, 2))->toBe('LX');
});

it('refuses malformed mixed missing duplicate or personally unqualified GLEIF observations', function (string $fault): void {
    $data = leiObservedCorpusData();
    $value = $data['values'][0];
    switch ($fault) {
        case 'national jurisdiction': $data['country'] = 'CH';
            break;
        case 'missing scheme': unset($data['scheme']);
            break;
        case 'wrong scheme': $data['scheme'] = 'EU';
            break;
        case 'wrong authority': $data['source']['authority'] = 'Other';
            break;
        case 'wrong licence': $data['source']['licence'] = 'MIT';
            break;
        case 'wrong endpoint': $data['source']['endpoint'] = 'https://example.invalid/';
            break;
        case 'wrong identity': $data['evidence'][$value]['gleif']['legal_name'] = 'Unqualified identity';
            break;
        case 'personal legal form': $data['evidence'][$value]['gleif']['legal_form'] = 'SOLE';
            break;
        case 'status conflation': $data['evidence'][$value]['gleif']['registration_status'] = 'ACTIVE';
            break;
        case 'entity status conflation': $data['evidence'][$value]['gleif']['entity_status'] = 'ISSUED';
            break;
        case 'bad timestamp': $data['evidence'][$value]['retrieved'] = '2026-02-30T00:00:00Z';
            break;
        case 'misdated observation': $data['evidence'][$value]['gleif']['observed_at'] = '2000-01-01T00:00:00Z';
            break;
        case 'wrong identifier': $data['evidence'][$value]['gleif']['lei'] = '00000000000000000098';
            break;
        case 'wrong record URL': $data['evidence'][$value]['source_url'] .= 'X';
            break;
        case 'unrelated address': $data['evidence'][$value]['gleif']['address'] = 'unrelated';
            break;
        case 'mixed VIES': $data['evidence'][$value]['vies'] = ['valid' => true];
            break;
        case 'missing row': array_pop($data['values']);
            break;
        case 'duplicate row': $data['values'][] = $value;
            break;
        case 'missing evidence': unset($data['evidence'][$value]);
            break;
        case 'missing required record field': unset($data['evidence'][$value]['gleif']['registration_status']);
            break;
        default: throw new LogicException('Unknown test fault.');
    }
    expect(fn () => leiLoadObservedData($data))->toThrow(RuntimeException::class);
})->with([
    'national jurisdiction', 'missing scheme', 'wrong scheme', 'wrong authority',
    'wrong licence', 'wrong endpoint', 'wrong identity', 'personal legal form',
    'status conflation', 'entity status conflation', 'bad timestamp', 'misdated observation',
    'wrong identifier', 'wrong record URL', 'unrelated address', 'mixed VIES',
    'missing row', 'duplicate row', 'missing evidence', 'missing required record field',
]);
