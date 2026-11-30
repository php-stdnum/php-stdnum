<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\GstHst;
use Stdnum\Tests\Reality\RealityCorpus;

/** Construct schema controls locally. No account or company observation is implied. */
function caGstHstCorpusData(): array
{
    $time = '2026-12-01T10:00:00Z';
    $source = [
        'authority' => 'Canada Revenue Agency (CRA), public simplified GST/HST registry',
        'endpoint' => 'https://www.canada.ca/en/revenue-agency/services/tax/businesses/topics/gst-hst-businesses/digital-economy-gsthst/confirming-simplified-gst-hst-account-number.html',
        'method' => 'bounded public HTML observation; no account query or authentication',
        'registry_updated' => '2026-11-03', 'page_modified' => '2026-11-04', 'registration_context' => 'simplified',
        'retrieved' => $time, 'attribution' => 'Synthetic control', 'reuse_basis' => 'Project construction',
        'modifications' => 'Synthetic schema fixture', 'personal_data' => 'No holder data',
    ];
    $evidence = [];
    foreach (['012345678RT9999', '000000000RT9999', '012345678RT0001', '000000000RT0001'] as $value) {
        $historical = str_ends_with($value, '0001');
        $record = [
            'account_number' => $value, 'legal_name' => 'Fixture Example Pty Ltd',
            'effective_registration_date' => '2021-01-01', 'effective_deregistration_date' => $historical ? '2024-01-01' : null,
            'recorded_status' => $historical ? 'deregistered' : 'listed-without-deregistration-date',
            'company_abn' => '00000000000', 'company_name' => 'FIXTURE EXAMPLE PTY LTD', 'company_type' => 'Australian Private Company',
            'company_url' => 'https://abr.business.gov.au/ABN/View?abn=00000000000', 'company_retrieved' => $time,
            'registration_context' => 'simplified', 'ordinary_registration_status' => 'not-observed', 'observed_at' => $time,
        ];
        $evidence[$value] = ['authority' => 'cra-simplified-gst-hst', 'source_url' => $source['endpoint'], 'retrieved' => $time, 'cra' => $record];
    }

    return ['identifier' => GstHst::class, 'country' => 'CA', 'expectation' => 'issued', 'source' => $source, 'values' => array_keys($evidence), 'evidence' => $evidence];
}

function loadCaGstHstTestCorpus(array $data): RealityCorpus
{
    $file = tempnam(sys_get_temp_dir(), 'ca-gst-hst-corpus-');
    try {
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR));

        return RealityCorpus::load($file);
    } finally {
        unlink($file);
    }
}

it('preserves the separate date and scope of synthetic historical and simplified records', function (): void {
    $data = caGstHstCorpusData();
    $corpus = loadCaGstHstTestCorpus($data);
    expect($corpus->evidence)->toBe($data['evidence'])
        ->and($corpus->values)->toBe($data['values']);
});

it('refuses incomplete mixed or misdated CRA full-account evidence', function (Closure $damage): void {
    $data = caGstHstCorpusData();
    $damage($data);
    expect(fn () => loadCaGstHstTestCorpus($data))->toThrow(RuntimeException::class);
})->with([
    'missing all evidence' => [function (array &$d): void {
        unset($d['evidence']);
    }],
    'missing one observation' => [function (array &$d): void {
        unset($d['evidence'][$d['values'][0]]);
    }],
    'duplicate account' => [function (array &$d): void {
        $d['values'][] = $d['values'][0];
    }],
    'extra evidence' => [function (array &$d): void {
        array_pop($d['values']);
    }],
    'wrong source authority' => [function (array &$d): void {
        $d['source']['authority'] = 'Other publisher';
    }],
    'wrong source URL' => [function (array &$d): void {
        $d['source']['endpoint'] = 'https://example.invalid/registry';
    }],
    'wrong source method' => [function (array &$d): void {
        $d['source']['method'] = 'live status response';
    }],
    'missing attribution' => [function (array &$d): void {
        unset($d['source']['attribution']);
    }],
    'missing reuse basis' => [function (array &$d): void {
        unset($d['source']['reuse_basis']);
    }],
    'empty privacy' => [function (array &$d): void {
        $d['source']['personal_data'] = ' ';
    }],
    'MIT government record overclaim' => [function (array &$d): void {
        $d['source']['licence'] = 'MIT';
    }],
    'wrong registry update' => [function (array &$d): void {
        $d['source']['registry_updated'] = '2026-11-04';
    }],
    'missing registry modification' => [function (array &$d): void {
        unset($d['source']['page_modified']);
    }],
    'ordinary source merge' => [function (array &$d): void {
        $d['source']['registration_context'] = 'ordinary';
    }],
    'missing source retrieval' => [function (array &$d): void {
        unset($d['source']['retrieved']);
    }],
    'incomplete source retrieval' => [function (array &$d): void {
        $d['source']['retrieved'] = '2026-11-09T00:00:00Z';
    }],
    'wrong authority variant' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['authority'] = 'vies';
    }],
    'mixed VIES reply' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['vies'] = ['valid' => true];
    }],
    'missing CRA record' => [function (array &$d): void {
        unset($d['evidence'][$d['values'][0]]['cra']);
    }],
    'wrong observation URL' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['source_url'] = 'https://example.invalid/registry';
    }],
    'absent UTC' => [function (array &$d): void {
        unset($d['evidence'][$d['values'][0]]['retrieved']);
    }],
    'malformed UTC' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['retrieved'] = '2026-02-30T00:00:00Z';
    }],
    'wrong observation time' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['cra']['observed_at'] = '2026-11-09T00:00:00Z';
    }],
    'BN9 replaces full account' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['cra']['account_number'] = '012345678';
    }],
    'other full account' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['cra']['account_number'] = '000000000RT9999';
    }],
    'ordinary observation merge' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['cra']['ordinary_registration_status'] = 'active';
    }],
    'wrong registration context' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['cra']['registration_context'] = 'ordinary';
    }],
    'future registration' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['cra']['effective_registration_date'] = '2099-01-01';
    }],
    'missing registration date' => [function (array &$d): void {
        unset($d['evidence'][$d['values'][0]]['cra']['effective_registration_date']);
    }],
    'invalid registration calendar' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['cra']['effective_registration_date'] = '2023-02-30';
    }],
    'missing deregistration field' => [function (array &$d): void {
        unset($d['evidence'][$d['values'][0]]['cra']['effective_deregistration_date']);
    }],
    'historical called active' => [function (array &$d): void {
        $d['evidence'][$d['values'][2]]['cra']['recorded_status'] = 'active';
    }],
    'historical deregistration erased' => [function (array &$d): void {
        $d['evidence'][$d['values'][2]]['cra']['effective_deregistration_date'] = null;
    }],
    'historical before registration' => [function (array &$d): void {
        $d['evidence'][$d['values'][2]]['cra']['effective_deregistration_date'] = '2020-01-01';
    }],
    'current called active forever' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['cra']['recorded_status'] = 'active';
    }],
    'empty legal name' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['cra']['legal_name'] = '';
    }],
    'sole trader legal form' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['cra']['company_type'] = 'Individual/Sole Trader';
    }],
    'missing corporate name' => [function (array &$d): void {
        unset($d['evidence'][$d['values'][0]]['cra']['company_name']);
    }],
    'mismatched corporate name' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['cra']['company_name'] = 'OTHER COMPANY PTY LTD';
    }],
    'wrong corporate URL' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['cra']['company_url'] = 'https://example.invalid/company';
    }],
    'wrong corporate ABN' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['cra']['company_abn'] = '12345678901';
    }],
    'absent corporate observation' => [function (array &$d): void {
        unset($d['evidence'][$d['values'][0]]['cra']['company_retrieved']);
    }],
    'different day corporate observation' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['cra']['company_retrieved'] = '2026-11-08T00:00:00Z';
    }],
    'address retention' => [function (array &$d): void {
        $d['evidence'][$d['values'][0]]['cra']['address'] = 'not retained';
    }],
    'wrong identifier' => [function (array &$d): void {
        $d['identifier'] = Stdnum\CA\BusinessNumber::class;
    }],
    'wrong expectation' => [function (array &$d): void {
        $d['expectation'] = 'well_formed';
    }],
]);
