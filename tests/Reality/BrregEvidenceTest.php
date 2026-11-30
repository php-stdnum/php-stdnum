<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Registry\Registry;
use Stdnum\Tests\Reality\RealityCorpus;

/** Minimal fields actually retrieved from the bounded official corporate queries. */
function brregCapture(): array
{
    return json_decode((string) file_get_contents(__DIR__.'/builders/captures/no-vat-brreg.json'), true, 512, JSON_THROW_ON_ERROR);
}

function brregCorpusData(): array
{
    $capture = brregCapture();
    $source = array_intersect_key($capture, array_flip(['authority', 'endpoint', 'api_media_type', 'licence', 'licence_url', 'attribution', 'modifications']));
    $source['retrieved'] = $capture['pages'][1]['retrieved'];
    $source['personal_data'] = 'AS/ASA corporate organisations only; no roles or natural-person records.';
    $values = $evidence = [];
    foreach (array_slice($capture['pages'], 0, 2) as $page) {
        foreach ($page['rows'] as $row) {
            $value = $row['organisasjonsnummer'].'MVA';
            $values[] = $value;
            $evidence[$value] = [
                'authority' => 'brreg',
                'source_url' => $row['source_url'],
                'retrieved' => $page['retrieved'],
                'brreg' => [
                    'organisasjonsnummer' => $row['organisasjonsnummer'],
                    'organisasjonsform' => $row['organisasjonsform'],
                    'registrertIMvaregisteret' => $row['registrertIMvaregisteret'],
                    'observed_at' => $page['retrieved'],
                ],
            ];
        }
    }

    return ['identifier' => 'Stdnum\\NO\\Vat', 'country' => 'NO', 'expectation' => 'issued', 'source' => $source, 'values' => $values, 'evidence' => $evidence];
}

function loadBrregTestCorpus(array $data): RealityCorpus
{
    // Parser-only RED tests can run before the new native type is registered.
    // No validator or authority reply is fabricated: this is a temporary registry descriptor.
    $entries = Registry::all();
    if (! in_array('Stdnum\\NO\\Vat', array_column($entries, 'class'), true)) {
        $entries[] = ['class' => 'Stdnum\\NO\\Vat', 'id' => 'no.vat', 'iso' => 'NO', 'kind' => 'vat', 'name' => 'Norwegian VAT identifier', 'localName' => null, 'abbreviation' => 'MVA'];
        (new ReflectionProperty(Registry::class, 'entries'))->setValue(null, $entries);
    }
    $file = tempnam(sys_get_temp_dir(), 'brreg-corpus-');
    try {
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR));

        return RealityCorpus::load($file);
    } finally {
        unlink($file);
    }
}

it('loads exact corporate VAT evidence as a distinct Brreg authority variant', function (): void {
    $data = brregCorpusData();
    $error = null;
    $corpus = null;
    try {
        $corpus = loadBrregTestCorpus($data);
    } catch (Throwable $exception) {
        $error = $exception::class.': '.$exception->getMessage();
    }
    expect($error)->toBeNull();
    expect($corpus)->toBeInstanceOf(RealityCorpus::class);
    expect($corpus->values)->toBe(['810034882MVA', '810094532MVA', '811413682MVA', '812206222MVA'])
        ->and($corpus->evidence)->toBe($data['evidence']);
});

it('rejects unsafe or incomplete Brreg issued evidence', function (Closure $damage): void {
    $data = brregCorpusData();
    $damage($data);
    expect(fn () => loadBrregTestCorpus($data))->toThrow(RuntimeException::class);
})->with([
    'string true' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['brreg']['registrertIMvaregisteret'] = 'true';
    }],
    'false status' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['brreg']['registrertIMvaregisteret'] = false;
    }],
    'missing status' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['brreg']['registrertIMvaregisteret']);
    }],
    'sole trader' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['brreg']['organisasjonsform'] = 'ENK';
    }],
    'unrelated form' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['brreg']['organisasjonsform'] = 'NUF';
    }],
    'numeric organisation' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['brreg']['organisasjonsnummer'] = 810034882;
    }],
    'organisation mismatch' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['brreg']['organisasjonsnummer'] = '810094532';
    }],
    'invalid organisation checksum' => [function (array &$data): void {
        $first = $data['values'][0];
        $row = $data['evidence'][$first];
        unset($data['evidence'][$first]);
        $data['values'][0] = '810034883MVA';
        $row['source_url'] = 'https://data.brreg.no/enhetsregisteret/api/enheter/810034883';
        $row['brreg']['organisasjonsnummer'] = '810034883';
        $data['evidence']['810034883MVA'] = $row;
    }],
    'canonical evidence mismatch' => [function (array &$data): void {
        $first = $data['values'][0];
        $data['values'][0] = '810034882';
        $data['evidence']['810034882'] = $data['evidence'][$first];
        unset($data['evidence'][$first]);
    }],
    'missing marker' => [function (array &$data): void {
        $data['values'][0] = '810034882';
    }],
    'bad source URL' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['source_url'] = 'https://example.invalid/810034882';
    }],
    'mismatched source record' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['source_url'] = 'https://data.brreg.no/enhetsregisteret/api/enheter/810094532';
    }],
    'missing authority' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['authority']);
    }],
    'wrong authority' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['authority'] = 'vies';
    }],
    'mixed VIES Brreg' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['vies'] = ['valid' => true];
    }],
    'missing evidence' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]);
    }],
    'all evidence absent' => [function (array &$data): void {
        unset($data['evidence']);
    }],
    'duplicate organisation' => [function (array &$data): void {
        $data['values'][] = $data['values'][0];
    }],
    'extra evidence' => [function (array &$data): void {
        $data['values'] = array_slice($data['values'], 0, 3);
    }],
    'missing timestamp' => [function (array &$data): void {
        unset($data['evidence'][$data['values'][0]]['brreg']['observed_at']);
    }],
    'local timestamp' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['retrieved'] = '2026-11-08T06:30:22+02:00';
    }],
    'invalid calendar timestamp' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['retrieved'] = '2026-02-30T00:00:00Z';
    }],
    'timestamp mismatch' => [function (array &$data): void {
        $data['evidence'][$data['values'][0]]['brreg']['observed_at'] = '2026-11-08T04:00:00Z';
    }],
    'bad licence' => [function (array &$data): void {
        $data['source']['licence'] = 'MIT';
    }],
    'missing attribution' => [function (array &$data): void {
        unset($data['source']['attribution']);
    }],
    'bad authority attribution' => [function (array &$data): void {
        $data['source']['authority'] = 'Some register';
    }],
    'missing modification notice' => [function (array &$data): void {
        unset($data['source']['modifications']);
    }],
    'unsafe endpoint' => [function (array &$data): void {
        $data['source']['endpoint'] = 'https://data.brreg.no/enhetsregisteret/api/enheter/roller';
    }],
    'empty acquisition' => [function (array &$data): void {
        $data['values'] = [];
        $data['evidence'] = [];
    }],
]);

it('preserves the existing VIES evidence schema unchanged', function (): void {
    $files = glob(__DIR__.'/corpora/*.json') ?: [];
    $checked = 0;
    foreach ($files as $file) {
        $raw = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (in_array($raw['identifier'], ['Stdnum\\NO\\Vat', 'Stdnum\\CH\\Vat'], true) || ! isset($raw['evidence'])) {
            continue;
        }
        expect(RealityCorpus::load($file)->evidence)->toBe($raw['evidence']);
        $checked++;
    }
    expect($checked)->toBeGreaterThan(0);
});

/** Execute only offline capture replay, with isolated input/output paths. */
function runBrregBuilder(array $capture): array
{
    $input = tempnam(sys_get_temp_dir(), 'brreg-capture-');
    $output = tempnam(sys_get_temp_dir(), 'brreg-result-');
    try {
        file_put_contents($input, json_encode($capture, JSON_THROW_ON_ERROR));
        file_put_contents($output, 'unchanged-before-success');
        $pipes = [];
        $child = proc_open(['python3', __DIR__.'/builders/no_vat.py', '--capture', $input, '--output', $output], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($child)) {
            throw new RuntimeException('Unable to start offline corpus builder.');
        }
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($child);

        return [$exit, file_get_contents($output), $stdout, $stderr];
    } finally {
        unlink($input);
        unlink($output);
    }
}

it('rebuilds the bounded Brreg corpus exactly from retained minimal observations', function (): void {
    [$exit, $bytes, $stdout, $stderr] = runBrregBuilder(brregCapture());
    expect($exit)->toBe(0, $stderr)
        ->and($stdout)->toContain('four qualified Brreg corporate VAT observations')
        ->and($bytes)->toBe(file_get_contents(__DIR__.'/corpora/no-vat-issued.json'));
});

it('refuses malformed copies of the actual corporate capture before replacing output', function (Closure $damage): void {
    $capture = brregCapture();
    $damage($capture);
    [$exit, $bytes, , $stderr] = runBrregBuilder($capture);
    expect($exit)->not->toBe(0)
        ->and($bytes)->toBe('unchanged-before-success')
        ->and($stderr)->toContain('ValueError');
})->with([
    'missing page' => [function (array &$capture): void {
        array_pop($capture['pages']);
    }],
    'empty rows' => [function (array &$capture): void {
        $capture['pages'][0]['rows'] = [];
    }],
    'truncated rows' => [function (array &$capture): void {
        array_pop($capture['pages'][0]['rows']);
    }],
    'duplicate record' => [function (array &$capture): void {
        $capture['pages'][0]['rows'][1] = $capture['pages'][0]['rows'][0];
    }],
    'string status' => [function (array &$capture): void {
        $capture['pages'][0]['rows'][0]['registrertIMvaregisteret'] = 'true';
    }],
    'false positive' => [function (array &$capture): void {
        $capture['pages'][0]['rows'][0]['registrertIMvaregisteret'] = false;
    }],
    'missing status' => [function (array &$capture): void {
        unset($capture['pages'][0]['rows'][0]['registrertIMvaregisteret']);
    }],
    'sole trader record' => [function (array &$capture): void {
        $capture['pages'][0]['rows'][0]['organisasjonsform'] = 'ENK';
    }],
    'wrong record URL' => [function (array &$capture): void {
        $capture['pages'][0]['rows'][0]['source_url'] = 'https://example.invalid';
    }],
    'number as integer' => [function (array &$capture): void {
        $capture['pages'][0]['rows'][0]['organisasjonsnummer'] = 810034882;
    }],
    'malformed number' => [function (array &$capture): void {
        $capture['pages'][0]['rows'][0]['organisasjonsnummer'] = '81003488';
    }],
    'extra response fields' => [function (array &$capture): void {
        $capture['pages'][0]['rows'][0]['unneeded_field'] = 'discarded';
    }],
    'wrong query' => [function (array &$capture): void {
        $capture['pages'][0]['request_url'] .= '&page=1';
    }],
    'wrong pagination' => [function (array &$capture): void {
        $capture['pages'][0]['page']['number'] = 1;
    }],
    'missing pagination' => [function (array &$capture): void {
        unset($capture['pages'][0]['page']);
    }],
    'wrong size' => [function (array &$capture): void {
        $capture['pages'][0]['page']['size'] = 1;
    }],
    'truncated total' => [function (array &$capture): void {
        $capture['pages'][0]['page']['totalElements'] = 1;
    }],
    'zero pages' => [function (array &$capture): void {
        $capture['pages'][0]['page']['totalPages'] = 0;
    }],
    'unsafe source' => [function (array &$capture): void {
        $capture['endpoint'] = 'https://example.invalid';
    }],
    'missing licence' => [function (array &$capture): void {
        unset($capture['licence']);
    }],
    'missing attribution' => [function (array &$capture): void {
        unset($capture['attribution']);
    }],
    'missing digest' => [function (array &$capture): void {
        unset($capture['pages'][0]['response_sha256']);
    }],
    'bad observation' => [function (array &$capture): void {
        $capture['pages'][0]['retrieved'] = '2026-02-30T00:00:00Z';
    }],
    'false control turned true' => [function (array &$capture): void {
        $capture['pages'][2]['rows'][0]['registrertIMvaregisteret'] = true;
    }],
]);

it('keeps both positive and negative register-status observations structurally parseable', function (): void {
    $capture = brregCapture();
    $positive = $negative = 0;
    foreach ($capture['pages'] as $page) {
        foreach ($page['rows'] as $row) {
            expect(Stdnum\NO\Vat::isValid($row['organisasjonsnummer'].'MVA'))->toBeTrue();
            if ($row['registrertIMvaregisteret'] === true) {
                $positive++;
            } else {
                $negative++;
            }
        }
    }
    expect($positive)->toBe(4)->and($negative)->toBe(1);
    $corpus = RealityCorpus::load(__DIR__.'/corpora/no-vat-issued.json');
    expect($corpus->values)->not->toContain($capture['pages'][2]['rows'][0]['organisasjonsnummer'].'MVA');
});
