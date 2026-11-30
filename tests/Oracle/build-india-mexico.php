<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Rebuild source-adjudicated rows from independently authored fixed vectors.
// The compact table freezes actually measured dev-only Python2.2/JS1.16.0
// booleans; it does not calculate local expectations or invoke a validator.
// Refresh those measurements with tests/IN/compare-oracles.py and
// tests/MX/Rfc/compare-oracles.py, then review against Indian Permanent Account Number structure / Indian GSTIN structural envelope and separate UIN contexts / Mexican RFC technical structure and generic keys.
require dirname(__DIR__, 2).'/vendor/autoload.php';

use Stdnum\Tests\IN\Gstin\TestVectors as GstinVectors;
use Stdnum\Tests\IN\Pan\TestVectors as PanVectors;
use Stdnum\Tests\MX\Rfc\TestVectors as RfcVectors;

// Per input: [python-stdnum2.2 is_valid, stdnum-js1.16.0 validate().isValid].
// Every entry was read from actual captured output, not inferred from PHP.
$observed = json_decode(<<<'JSON'
{"in-pan":{"AAAPA0001A":[true,true],"ZZZTZ9999Z":[true,true],"AAACA0100Z":[true,true],"AAAPA0000A":[false,false],"AAADA0001A":[false,false],"AAAA00001A":[false,false],"27AAAPA0001A1Z0":[false,false]},"in-gstin":{"22AAAAA0000A1Z5":[false,false],"27AAAPA0001A1Z0":[false,false],"27AAAPA0001A1S0":[false,false],"27AAAPA0001A1C0":[false,false],"27AAAPA0001A1D0":[false,false],"27AAAA00001A1D0":[false,false],"0717USA12345NFT":[false,false],"9926USA00001NF0":[false,false],"000000000000000":[false,false],"27AAAPA0001A1Z":[false,false],"27AAAPA0001A1Z00":[false,false],"AA27AAAPA0001A1Z":[false,false],"!7AAAPA0001A1Z0":[false,false],"2!AAAPA0001A1Z0":[false,false],"27!AAPA0001A1Z0":[false,false],"27A!APA0001A1Z0":[false,false],"27AA!PA0001A1Z0":[false,false],"27AAA!A0001A1Z0":[false,false],"27AAAP!0001A1Z0":[false,false],"27AAAPA!001A1Z0":[false,false],"27AAAPA0!01A1Z0":[false,false],"27AAAPA00!1A1Z0":[false,false],"27AAAPA000!A1Z0":[false,false],"27AAAPA0001!1Z0":[false,false],"27AAAPA0001A!Z0":[false,false],"27AAAPA0001A1!0":[false,false],"27AAAPA0001A1Z!":[false,false],"A7AAAPA0001A1Z0":[false,false],"2AAAAPA0001A1Z0":[false,false],"2217AAA00001UIN":[false,false],"2226IND00001ONP":[false,false]},"mx-rfc":{"XEXT990101NI4":[true,true],"EXT990101NI4":[true,true],"XAXX010101000":[true,true],"XEXX010101000":[true,true],"EXTF900101NI1":[true,true],"EXT990101NI1":[true,true],"ÑBC00010100A":[true,true],"ÑBCD00010100A":[true,true],"A&CD00010100A":[true,true],"ABCD00022900A":[true,true],"ABCD01022900A":[false,false],"ABCD00023100A":[false,false],"ABC99043100A":[false,false],"ABC000101000":[true,true],"ABCD991231ZZ9":[true,true],"ÑÑÑ00010100A":[true,true],"&&&&00010100A":[true,true],"ABC00010100B":[true,true],"ABCD00130100A":[false,false],"0BCD00010100A":[false,false],"ABCD00010100Ñ":[false,false],"ABC-000101-00A":[true,true],"ABC00000100A":[false,false],"ABCD00013200A":[false,false],"ABCD00010100&":[false,false],"abc00010100A":[true,true],"ñBC00010100A":[true,true],"ABCD000101000A":[false,false],"ＡBCD00010100A":[false,false],"002180032240946700":[false,false],"ABCD000101HDFXYZ09":[false,false],"AAAPA0001A":[false,false],"27AAAPA0001A1Z5":[false,false]}}
JSON, true, 512, JSON_THROW_ON_ERROR);

$definitions = [
    'in-pan' => [PanVectors::class, 'docs/reference/in.md#in-pan-provenance', 'in_.pan', 'in.pan', 'Independent PAN structure: sourced holder-code/serial domain and opaque issuer control. No assignment, identity or status claim.'],
    'in-gstin' => [GstinVectors::class, 'docs/reference/in.md#in-gstin-provenance', 'in_.gstin', 'in.gstin', 'Independent GSTIN envelope: no state allocation, embedded-PAN identity or checksum assertion. Documented separate UIN/ONP forms are unsupported.'],
    'mx-rfc' => [RfcVectors::class, 'docs/reference/mx.md#mx-rfc-provenance', 'mx.rfc', 'mx.rfc', 'Independent SAT technical RFC structure and documented generics. Date ranges and opaque homoclave/verifier establish no calendar, allocation or fiscal eligibility.'],
];
$check = in_array('--check', $argv, true);
$matches = true;
foreach ($definitions as $stem => [$vectors, $sourceReference, $pythonModule, $jsModule, $note]) {
    $cases = array_merge(
        array_map(static fn (string $input): array => [$input, true], $vectors::ACCEPTED),
        array_map(static fn (string $input): array => [$input, false], $vectors::REJECTED),
        array_map(static fn (string $input): array => [$input, false], defined($vectors.'::UNSUPPORTED') ? $vectors::UNSUPPORTED : []),
    );
    $rows = [];
    foreach ($cases as [$input, $valid]) {
        $external = $observed[$stem][$input] ?? null;
        if (! is_array($external) || count($external) !== 2 || ! is_bool($external[0]) || ! is_bool($external[1])) {
            throw new RuntimeException('A fixed source input has no actual measured oracle verdict.');
        }
        $rows[] = [
            'input' => $input,
            'valid' => $valid,
            'note' => $note,
            'source_reference' => $sourceReference,
            'oracles' => [
                'python' => ['version' => '2.2', 'module' => $pythonModule, 'available' => true, 'valid' => $external[0]],
                'javascript' => ['version' => '1.16.0', 'module' => $jsModule, 'available' => true, 'valid' => $external[1]],
            ],
        ];
    }
    if (count($rows) !== count($observed[$stem])) {
        throw new RuntimeException('The fixed vector and observed oracle populations differ.');
    }
    $json = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    $file = __DIR__.'/fixtures/'.$stem.'.json';
    if ($check) {
        $matches = $matches && is_file($file) && file_get_contents($file) === $json;
    } elseif (file_put_contents($file, $json) !== strlen($json) || file_get_contents($file) !== $json) {
        throw new RuntimeException('Unable to write the Indian/Mexican source-adjudicated corpus.');
    }
    echo count($rows).' '.$stem." source-adjudicated rows with measured oracle labels.\n";
}
if ($check) {
    exit($matches ? 0 : 1);
}
