<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GB\CompanyNumber;
use Stdnum\Tests\Reality\RealityCorpus;
use Stdnum\Tests\Reality\RealityGate;
use Stdnum\Tests\Reality\VatRealityRouting;

it('replays the twelve bounded Companies House corporate representations with exact source identity', function (): void {
    $file = __DIR__.'/corpora/gb-company-number-issued.json';
    $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    expect($data['values'])->toBe(['00445790', '12674479', 'SC002180', 'NI001062', 'OC307847', 'SO300380', 'NC000001', 'LP007418', 'FC020152', 'R0000001', 'SL00911A', 'IP00525R'])
        ->and($data['observations'])->toHaveCount(12);
    foreach ($data['observations'] as $index => $row) {
        expect($row['company_number'])->toBe($data['values'][$index])
            ->and($row['source_url'])->toBe('https://find-and-update.company-information.service.gov.uk/company/'.$row['company_number'])
            ->and($row['observed_at'])->toMatch('/\A2026-11-08T[0-9:.]+Z\z/')
            ->and($row['response_sha256'])->toMatch('/\A[0-9a-f]{64}\z/')
            ->and(array_keys($row))->toBe(['company_number', 'name', 'company_type', 'source_url', 'observed_at', 'response_sha256']);
    }
    $corpus = RealityCorpus::load($file);
    expect($corpus->identifier)->toBe(CompanyNumber::class)->and($corpus->country)->toBe('GB')->and($corpus->values)->toBe($data['values']);
    $result = RealityGate::run($corpus);
    expect($result['checked'])->toBe(12)->and($result['violations'])->toBe([]);
    $partition = VatRealityRouting::partition([$corpus]);
    expect($partition['vies'])->toBe([])->and($partition['offlineOnly'])->toBe([]);
});

it('qualifies Companies House acquisition offline and reproduces the minimal corpus bytes', function (): void {
    $pipes = [];
    $process = proc_open(['python3', __DIR__.'/builders/test_gb_company_number.py'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    expect(is_resource($process))->toBeTrue();
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    expect($status)->toBe(0, $stdout.$stderr)->and($stderr)->toContain('Ran 12 tests')->toContain('OK');
});
