<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Reality\RealityCorpus;

function gbVatCapture(): array
{
    return json_decode((string) file_get_contents(__DIR__.'/builders/captures/gb-vat-hmrc.json'), true, 512, JSON_THROW_ON_ERROR);
}

/** Independent projection of actual public HTML observations; no validator call. */
function gbVatCorpusData(): array
{
    $capture = gbVatCapture();
    $source = array_diff_key($capture, ['observations' => true]);
    $source['retrieved'] = max(array_column($capture['observations'], 'retrieved'));
    $values = $evidence = [];
    foreach ($capture['observations'] as $row) {
        $value = 'GB'.$row['vat_number'];
        $values[] = $value;
        $record = array_intersect_key($row, array_flip(['vat_number', 'registered_name', 'checked_at_display', 'company_number', 'company_name', 'company_type', 'company_url', 'company_retrieved']));
        $record['valid'] = true;
        $record['observed_at'] = $row['retrieved'];
        $evidence[$value] = ['authority' => 'hmrc-public-vat', 'source_url' => $row['result_url'], 'retrieved' => $row['retrieved'], 'hmrc' => $record];
    }

    return ['identifier' => 'Stdnum\\GB\\Vat', 'country' => 'GB', 'expectation' => 'issued', 'source' => $source, 'values' => $values, 'evidence' => $evidence];
}

function loadGbVatTestCorpus(array $data): RealityCorpus
{
    $file = tempnam(sys_get_temp_dir(), 'gb-vat-corpus-');
    try {
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR));

        return RealityCorpus::load($file);
    } finally {
        unlink($file);
    }
}

it('loads public HMRC corporate observations as a separate offline authority variant', function (): void {
    $data = gbVatCorpusData();
    $error = $corpus = null;
    try {
        $corpus = loadGbVatTestCorpus($data);
    } catch (Throwable $e) {
        $error = $e::class.': '.$e->getMessage();
    }
    expect($error)->toBeNull()
        ->and($corpus)->toBeInstanceOf(RealityCorpus::class)
        ->and($corpus->values)->toBe(['GB220430231', 'GB232457280', 'GB243170002'])
        ->and($corpus->evidence)->toBe($data['evidence']);
});

it('refuses incomplete or mixed public HMRC corporate evidence', function (Closure $damage): void {
    $data = gbVatCorpusData();
    $damage($data);
    expect(fn () => loadGbVatTestCorpus($data))->toThrow(RuntimeException::class);
})->with([
    'all evidence absent' => [function (array &$data): void {
        unset($data['evidence']);
    }],
    'missing observation' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]);
    }],
    'duplicate value' => [function (array &$data): void {
        $data['values'][] = $data['values'][0];
    }],
    'extra observation' => [function (array &$data): void {
        array_pop($data['values']);
    }],
    'wrong authority' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['authority'] = 'vies';
    }],
    'missing authority' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['authority']);
    }],
    'VIES hybrid' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['vies'] = ['valid' => true];
    }],
    'Brreg hybrid' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['brreg'] = [];
    }],
    'BFS hybrid' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['bfs'] = [];
    }],
    'missing record' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['hmrc']);
    }],
    'false status' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['valid'] = false;
    }],
    'string status' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['valid'] = 'true';
    }],
    'missing status' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['hmrc']['valid']);
    }],
    'numeric number' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['vat_number'] = 220430231;
    }],
    'wrong number' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['vat_number'] = '232457280';
    }],
    'wrong canonical marker' => [function (array &$data): void {
        $v = $data['values'][0];
        $data['values'][0] = substr($v, 2);
        $data['evidence'][$data['values'][0]] = $data['evidence'][$v];
        unset($data['evidence'][$v]);
    }],
    'unsafe source URL' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['source_url'] = 'https://example.invalid/known';
    }],
    'missing UTC' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['retrieved']);
    }],
    'invalid UTC' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['retrieved'] = '2026-02-30T00:00:00Z';
    }],
    'local UTC' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['retrieved'] = '2026-11-08T15:01:34+02:00';
    }],
    'mismatched UTC' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['observed_at'] = '2026-11-08T00:00:00Z';
    }],
    'empty corporate name' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['registered_name'] = '';
    }],
    'sole trader form' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['company_type'] = 'Sole trader';
    }],
    'non-corporate name' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['registered_name'] = 'Synthetic Person';
    }],
    'company mismatched URL' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['company_url'] = 'https://find-and-update.company-information.service.gov.uk/company/00233462';
    }],
    'company unsafe URL' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['company_url'] = 'https://example.invalid/company/00445790';
    }],
    'missing company name' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['hmrc']['company_name']);
    }],
    'wrong company digits' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['company_number'] = '445790';
    }],
    'missing company timestamp' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['hmrc']['company_retrieved']);
    }],
    'empty display time' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['checked_at_display'] = '';
    }],
    'bogus display time' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['checked_at_display'] = 'A search happened';
    }],
    'invalid display calendar' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['checked_at_display'] = 'Search completed on 30 February 2026 at 2:58pm (GMT).';
    }],
    'prior-day display calendar' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['checked_at_display'] = 'Search completed on 7 November 2026 at 2:58pm (GMT).';
    }],
    'future display search' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['checked_at_display'] = 'Search completed on 8 November 2026 at 11:59pm (GMT).';
    }],
    'future company observation' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['company_retrieved'] = '2026-11-08T23:59:59Z';
    }],
    'incomplete source observation time' => [function (array &$data): void {
        $data['source']['retrieved'] = $data['evidence'][$data['values'][0]]['retrieved'];
    }],

    'address retention' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['hmrc']['address'] = 'not retained';
    }],
    'source MIT overclaim' => [function (array &$data): void {
        $data['source']['licence'] = 'MIT';
    }],
    'missing attribution' => [function (array &$data): void {
        unset($data['source']['attribution']);
    }],
    'empty reuse qualification' => [function (array &$data): void {
        $data['source']['reuse_basis'] = ' ';
    }],
    'missing modifications' => [function (array &$data): void {
        unset($data['source']['modifications']);
    }],
    'missing privacy' => [function (array &$data): void {
        unset($data['source']['personal_data']);
    }],
    'wrong source authority' => [function (array &$data): void {
        $data['source']['authority'] = 'Corporate publisher';
    }],
    'restricted API endpoint' => [function (array &$data): void {
        $data['source']['endpoint'] = 'https://api.service.hmrc.gov.uk/organisations/vat/check-vat-number/lookup';
    }],
    'missing retrieval' => [function (array &$data): void {
        unset($data['source']['retrieved']);
    }],
    'wrong method' => [function (array &$data): void {
        $data['source']['method'] = 'authenticated API';
    }],
    'non-issued expectation' => [function (array &$data): void {
        $data['expectation'] = 'well_formed';
    }],
    'mixed identifier' => [function (array &$data): void {
        $data['identifier'] = 'Stdnum\\GB\\CompanyNumber';
    }],
]);

it('rebuilds every GB corpus byte from the actual minimal corporate observations', function (): void {
    $output = tempnam(sys_get_temp_dir(), 'gb-vat-built-');
    try {
        $process = proc_open(['python3', __DIR__.'/builders/gb_vat.py', '--capture', __DIR__.'/builders/captures/gb-vat-hmrc.json', '--output', $output], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        expect(is_resource($process))->toBeTrue();
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        expect($exit)->toBe(0, $stderr)
            ->and($stdout)->toContain('3 fixed public HMRC corporate VAT observations qualified; offline evidence only')
            ->and(file_get_contents($output))->toBe(file_get_contents(__DIR__.'/corpora/gb-vat-issued.json'))
            ->and(json_decode((string) file_get_contents($output), true, 512, JSON_THROW_ON_ERROR))->toBe(gbVatCorpusData());
    } finally {
        unlink($output);
    }
});

it('executes the complete offline public HMRC builder qualification', function (): void {
    $process = proc_open(['python3', __DIR__.'/builders/test_gb_vat.py'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    expect(is_resource($process))->toBeTrue();
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    expect($exit)->toBe(0, $stdout.$stderr)
        ->and($stderr)->toContain('Ran 11 tests', 'OK');
});

it('keeps issued GB VAT outside VIES EU delegation and every live result count', function (): void {
    $all = RealityCorpus::all();
    $gb = RealityCorpus::forIdentifier(Stdnum\GB\Vat::class, $all);
    expect($gb)->toHaveCount(1);
    $corpus = $gb[0];
    $replay = Stdnum\Tests\Reality\RealityGate::run($corpus);
    expect($replay['checked'])->toBe(3)->and($replay['violations'])->toBe([]);
    $partition = Stdnum\Tests\Reality\VatRealityRouting::partition($all);
    expect(array_map(static fn (RealityCorpus $item): string => basename((string) $item->file), $partition['offlineOnly']))
        ->toBe(['ad-nrt-issued.json', 'ba-vat-issued.json', 'bh-vat-issued.json', 'ca-qst-issued.json', 'eg-tn-issued.json', 'fo-vn-issued.json', 'gb-vat-issued.json', 'in-gstin-issued.json', 'is-vsk-issued.json', 'jp-invoice-registration-number-issued.json', 'no-vat-issued.json', 'om-vatin-issued.json', 'za-vat-issued.json']);
    expect(Stdnum\Tests\Reality\VatRealityRouting::viesEligible(Stdnum\GB\Vat::class))->toBeFalse()
        ->and(is_a(Stdnum\GB\Vat::class, Stdnum\Contract\NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Stdnum\GB\Vat::class, Stdnum\Verification\ExistenceVerifiable::class, true))->toBeFalse()
        ->and(in_array(Stdnum\Iso::GB, Stdnum\Region::EU->members(), true))->toBeFalse()
        ->and(Stdnum\EU\Vat::isValid('GB434031494'))->toBeFalse()
        ->and(Stdnum\EU\Vat::isValid('XI434031494'))->toBeFalse();
    $summary = Stdnum\Tests\Reality\VatRealityRouting::offlineSummary($corpus);
    expect($summary)->toContain('gb-vat-issued.json', 'HM Revenue & Customs', 'values=3', 'OFFLINE-ONLY authority evidence', 'no live provider ran');
    foreach ($corpus->evidence as $row) {
        expect($summary)->toContain($row['retrieved']);
    }
});
