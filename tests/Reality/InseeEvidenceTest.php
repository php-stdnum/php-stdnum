<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Reality\InseeEvidence;
use Stdnum\Tests\Reality\RealityCorpus;
use Stdnum\Tests\Reality\RealityGate;
use Stdnum\Tests\Reality\VatRealityRouting;

function frenchObservedData(string $kind): array
{
    $capture = json_decode(file_get_contents(__DIR__.'/builders/captures/fr-sirene-organisations.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = $kind === 'siren' ? array_slice($capture['observations'], 0, 3) : $capture['observations'];
    $values = array_column(array_column($rows, 'insee'), $kind);
    $source = $capture['source'];
    $source['retrieved'] = max(array_column($rows, 'retrieved'));

    return ['identifier' => $kind === 'siren' ? 'Stdnum\\FR\\Siren' : 'Stdnum\\FR\\Siret',
        'country' => 'FR', 'expectation' => RealityCorpus::EXPECT_ISSUED,
        'source' => $source, 'values' => $values, 'evidence' => array_combine($values, $rows)];
}

function frenchLoadObservedData(array $data): RealityCorpus
{
    $file = tempnam(sys_get_temp_dir(), 'insee-corpus-');
    try {
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR));

        return RealityCorpus::load($file);
    } finally {
        unlink($file);
    }
}

it('preserves bounded nonpersonal French legal-unit and establishment evidence', function (string $kind): void {
    expect(class_exists(InseeEvidence::class))->toBeTrue();
    $failure = null;
    $corpus = null;
    try {
        $corpus = frenchLoadObservedData(frenchObservedData($kind));
    } catch (Throwable $error) {
        $failure = $error::class;
    }
    expect($failure)->toBeNull()->and($corpus)->toBeInstanceOf(RealityCorpus::class);
    expect($corpus->values)->toBe($kind === 'siren'
        ? ['120027016', '552049447', '356000000']
        : ['12002701600563', '55204944776279', '35600000000048', '35600000000051']);
    expect($corpus->country)->toBe('FR')->and($corpus->scheme)->toBeNull()
        ->and(RealityGate::run($corpus))->toMatchArray(['checked' => count($corpus->values), 'violations' => []])
        ->and(VatRealityRouting::viesEligible($corpus->identifier))->toBeFalse()
        ->and(VatRealityRouting::partition([$corpus]))->toBe(['vies' => [], 'offlineOnly' => []]);
})->with(['siren', 'siret']);

it('rejects malformed French record fields independently of native validation', function (string $fault): void {
    expect(class_exists(InseeEvidence::class))->toBeTrue();
    $row = [
        'authority' => 'insee-sirene-public',
        'source_url' => 'https://recherche-entreprises.api.gouv.fr/search?q=35600000000051&per_page=1',
        'retrieved' => '2026-11-09T18:50:47.265141Z',
        'insee' => ['siren' => '356000000', 'siret' => '35600000000051', 'name' => 'LA POSTE',
            'legal_form_code' => '5510', 'source_version' => 'Legal unit updated 2026-11-09T09:53:41; establishment update not supplied.'],
    ];
    switch ($fault) {
        case 'wrong SIREN': $row['insee']['siren'] = '123456782';
            break;
        case 'wrong SIRET': $row['insee']['siret'] = '35600000000052';
            break;
        case 'wrong legal unit': $row['insee']['name'] = 'Other company';
            break;
        case 'personal form': $row['insee']['legal_form_code'] = '1000';
            break;
        case 'wrong authority': $row['authority'] = 'vies';
            break;
        case 'wrong URL': $row['source_url'] = 'https://example.invalid/';
            break;
        case 'missing version': unset($row['insee']['source_version']);
            break;
        case 'numeric identifier': $row['insee']['siren'] = 356000000;
            break;
        case 'inferred status': $row['insee']['active'] = true;
            break;
        case 'unrelated address': $row['insee']['address'] = 'Unwanted field';
            break;
        case 'mixed VIES': $row['vies'] = ['valid' => true];
            break;
        case 'malformed UTC': $row['retrieved'] = '2026-02-30T18:50:47.265141Z';
            break;
        case 'missing microseconds': $row['retrieved'] = '2026-11-09T18:50:47Z';
            break;
        default: throw new LogicException('Unknown French evidence fault.');
    }
    expect(fn () => InseeEvidence::record('35600000000051', $row))->toThrow(RuntimeException::class);
})->with(['wrong SIREN', 'wrong SIRET', 'wrong legal unit', 'personal form', 'wrong authority', 'wrong URL',
    'missing version', 'numeric identifier', 'inferred status', 'unrelated address', 'mixed VIES', 'malformed UTC', 'missing microseconds']);

it('refuses missing duplicated mixed and misdated French corpus observations', function (string $fault): void {
    expect(class_exists(InseeEvidence::class))->toBeTrue();
    $data = frenchObservedData('siret');
    $value = $data['values'][0];
    switch ($fault) {
        case 'missing row': array_pop($data['values']);
            break;
        case 'duplicate row': $data['values'][] = $value;
            break;
        case 'missing evidence': unset($data['evidence'][$value]);
            break;
        case 'wrong country': $data['country'] = 'DE';
            break;
        case 'wrong identifier': $data['identifier'] = 'Stdnum\\FR\\Vat';
            break;
        case 'wrong expectation': $data['expectation'] = RealityCorpus::EXPECT_WELL_FORMED;
            break;
        case 'wrong source date': $data['source']['retrieved'] = '2000-01-01T00:00:00.000000Z';
            break;
        default: throw new LogicException('Unknown French corpus fault.');
    }
    expect(fn () => frenchLoadObservedData($data))->toThrow(RuntimeException::class);
})->with(['missing row', 'duplicate row', 'missing evidence', 'wrong country', 'wrong identifier', 'wrong expectation', 'wrong source date']);
