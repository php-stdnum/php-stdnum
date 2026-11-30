<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Reproduce adjudicated structural observations from the frozen pre-code vectors.
// No TFN validator, Faker, production arithmetic or measured external-oracle
// result determines an expectation. No specimen establishes actual assignment.
require dirname(__DIR__, 2).'/vendor/autoload.php';

use Stdnum\Tests\AU\Tfn\TestVectors;

$rows = [];
foreach (TestVectors::CHECKSUM as [$value]) {
    $rows[] = ['input' => $value, 'valid' => true, 'note' => 'Independent pre-code synthetic nine-digit MOD11 illustration using positional weights 1,4,3,7,5,8,6,9,10. Arithmetic is corroborated, not issuer assignment or universal historical formation proof; no personal/generated authority query or measured external-oracle execution is asserted.'];
}
foreach (TestVectors::HISTORICAL_WIDTH as [$value]) {
    $rows[] = ['input' => $value, 'valid' => true, 'note' => 'Independent synthetic eight-digit first-eight positional MOD11 illustration. Direct supplied-width acceptance is corroborated by public implementations; complete historical issuer applicability remains open. No padding or assignment claim.'];
}
foreach (TestVectors::PRESENTATION as [$input]) {
    $rows[] = ['input' => $input, 'valid' => true, 'note' => 'Frozen exact 3-3-3 spaces or project 3-3-2 eight-digit presentation, with bounded outer ASCII whitespace as library tolerance. Significant zeros and exact supplied width are preserved; eight digits are not padded and no identity or issuance is inferred.'];
}
foreach (TestVectors::invalid() as [$input, $reason]) {
    $rows[] = ['input' => $input, 'valid' => false, 'reason' => $reason->value, 'note' => 'Frozen independent ASCII/grouping/width/component/control boundary. Current reporting substitutes and explicit eight-zero library sentinel are refused separately from arithmetic; no measured third-party-oracle result or existence query is claimed.'];
}
$rows[] = ['input' => str_repeat(' ', 120).'123456782', 'valid' => false, 'reason' => 'input_too_large', 'note' => 'Original 128-byte input bound precedes trimming and every structural rule.'];
$json = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
$file = __DIR__.'/fixtures/au-tfn.json';
if (in_array('--check', $argv, true)) {
    exit(is_file($file) && file_get_contents($file) === $json ? 0 : 1);
}
if (file_put_contents($file, $json) !== strlen($json)) {
    throw new RuntimeException('Unable to write the Australian TFN structural fixture corpus.');
}
echo count($rows)." Australian TFN source-adjudicated fixture rows written.\n";
