<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Reality\RealityCorpus;

/** Construct schema controls from independently published arithmetic and synthetic organisations. */
function bfsVatCorpusData(): array
{
    $time = '2026-12-01T10:00:00Z';
    $source = [
        'authority' => 'Swiss Federal Statistical Office (BFS), public UID register; VAT data supplied by ESTV',
        'endpoint' => 'https://www.uid.admin.ch/', 'retrieved' => $time, 'attribution' => 'Synthetic control',
        'reuse_basis' => 'Project construction', 'modifications' => 'Synthetic schema fixture', 'personal_data' => 'No holder data',
    ];
    $evidence = [];
    foreach (['CHE-123.456.788', 'CHE-100.000.006', 'CHE-100.000.070'] as $marked) {
        $uid = str_replace(['-', '.'], '', $marked);
        $record = ['uid' => $uid, 'name' => 'Example AG', 'legal_form' => '0106 - Aktiengesellschaft (AG)', 'vat_number' => $marked.' MWST', 'vat_status' => 'Aktiv', 'observed_at' => $time];
        $evidence[$uid.'MWST'] = ['authority' => 'bfs-vat', 'source_url' => 'https://www.uid.admin.ch/Detail.aspx?uid_id='.$uid.'&lang=de', 'retrieved' => $time, 'bfs' => $record];
    }

    return ['identifier' => Stdnum\CH\Vat::class, 'country' => 'CH', 'expectation' => 'issued', 'source' => $source, 'values' => array_keys($evidence), 'evidence' => $evidence];
}

function loadBfsVatTestCorpus(array $data, bool $direct = false): RealityCorpus
{
    if ($direct) {
        return new RealityCorpus($data['identifier'], $data['country'], $data['expectation'], $data['source'], $data['values'], null, $data['evidence'] ?? []);
    }
    $file = tempnam(sys_get_temp_dir(), 'bfs-vat-');
    try {
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR));

        return RealityCorpus::load($file);
    } finally {
        unlink($file);
    }
}

it('loads the synthetic VAT observations with their separate register fields', function (): void {
    $data = bfsVatCorpusData();
    expect(loadBfsVatTestCorpus($data)->evidence)->toBe($data['evidence']);
});

it('rejects unsafe or incomplete BFS VAT evidence on both load and direct construction', function (Closure $damage): void {
    $data = bfsVatCorpusData();
    $damage($data);
    expect(fn () => loadBfsVatTestCorpus($data, true))->toThrow(RuntimeException::class)
        ->and(fn () => loadBfsVatTestCorpus($data))->toThrow(RuntimeException::class);
})->with([
    'inactive VAT' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['bfs']['vat_status'] = 'Gelöscht';
    }],
    'missing VAT status' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['bfs']['vat_status']);
    }],
    'boolean status' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['bfs']['vat_status'] = true;
    }],
    'UID status substituted for VAT' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['bfs']['vat_status']);
        $data['evidence'][$data['values'][0]]['bfs']['uid_status'] = 'Aktiv';
    }],
    'missing VAT number' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['bfs']['vat_number']);
    }],
    'VAT identity mismatch' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['bfs']['vat_number'] = 'CHE-100.000.070 MWST';
    }],
    'VAT marker absent' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['bfs']['vat_number'] = 'CHE-123.456.788';
    }],
    'invalid VAT control' => [function (array &$data): void {
        $old = $data['values'][0];
        $data['values'][0] = 'CHE123456789MWST';
        $data['evidence'][$data['values'][0]] = $data['evidence'][$old];
        unset($data['evidence'][$old]);
        $data['evidence'][$data['values'][0]]['bfs']['vat_number'] = 'CHE-123.456.789 MWST';
    }],
    'missing UID' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['bfs']['uid']);
    }],
    'invalid UID control' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['bfs']['uid'] = 'CHE123456789';
    }],
    'integer UID' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['bfs']['uid'] = 123456788;
    }],
    'missing legal form' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['bfs']['legal_form']);
    }],
    'sole trader' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['bfs']['legal_form'] = '0101 - Einzelunternehmen';
    }],
    'name substituted for form' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['bfs']['legal_form'] = 'Example AG';
    }],
    'missing entity name' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['bfs']['name']);
    }],
    'bad record URL' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['source_url'] = 'https://example.invalid';
    }],
    'other record URL' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['source_url'] = 'https://www.uid.admin.ch/Detail.aspx?uid_id=CHE100000070&lang=de';
    }],
    'missing observation' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['bfs']['observed_at']);
    }],
    'invalid calendar timestamp' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['retrieved'] = '2026-02-30T00:00:00Z';
        $data['evidence'][$data['values'][0]]['bfs']['observed_at'] = '2026-02-30T00:00:00Z';
    }],
    'local timestamp' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['retrieved'] = '2026-11-08T12:00:00+02:00';
        $data['evidence'][$data['values'][0]]['bfs']['observed_at'] = '2026-11-08T12:00:00+02:00';
    }],
    'observation mismatch' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['bfs']['observed_at'] = '2026-11-08T00:00:00Z';
    }],
    'missing evidence' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]);
    }],
    'duplicate values' => [function (array &$data): void {
        $data['values'][] = $data['values'][0];
    }],
    'extra evidence' => [function (array &$data): void {
        array_pop($data['values']);
    }],
    'wrong authority variant' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['authority'] = 'brreg';
    }],
    'mixed VIES evidence' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['vies'] = ['valid' => true];
    }],
    'wrong corpus identifier' => [function (array &$data): void {
        $data['identifier'] = 'Stdnum\\CH\\Uid';
    }],
    'non-issued corpus' => [function (array &$data): void {
        $data['expectation'] = 'well_formed';
    }],
    'missing attribution' => [function (array &$data): void {
        unset($data['source']['attribution']);
    }],
    'missing reuse basis' => [function (array &$data): void {
        unset($data['source']['reuse_basis']);
    }],
    'MIT government-data licence' => [function (array &$data): void {
        $data['source']['licence'] = 'MIT';
    }],
    'wrong publication' => [function (array &$data): void {
        $data['source']['authority'] = 'Some register';
    }],
    'unsafe endpoint' => [function (array &$data): void {
        $data['source']['endpoint'] = 'https://example.invalid';
    }],
]);
