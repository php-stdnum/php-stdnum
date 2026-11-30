<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Reproduce adjudicated structural observations from the frozen pre-code vectors.
// No SIN validator, Faker, production arithmetic or measured external-oracle
// result determines an expectation. No specimen establishes actual assignment.
require dirname(__DIR__, 2).'/vendor/autoload.php';

use Stdnum\Tests\CA\Sin\TestVectors;

$rows = [];
foreach (TestVectors::CHECKSUM as [$value]) {
    $rows[] = ['input' => $value, 'valid' => true, 'note' => 'Independent pre-code synthetic Luhn illustration, with first-eight weights 1,2,1,2,1,2,1,2 and decimal digit sums. Broad structural prefixes include 0/8/9; no actual assignment, holder, status or external-oracle execution is asserted.'];
}
foreach (TestVectors::PRESENTATION as [$input]) {
    $rows[] = ['input' => $input, 'valid' => true, 'note' => 'Frozen 3-3-3 hyphen/space SIN presentation with bounded outer ASCII whitespace as explicit library tolerance. Significant zeros are preserved; no identity or issuance inference.'];
}
foreach (TestVectors::invalid() as [$input, $reason]) {
    $rows[] = ['input' => $input, 'valid' => false, 'reason' => $reason->value, 'note' => 'Frozen independent ASCII/grouping/width/component/control boundary. The all-zero administrative missing-number placeholder is refused separately from arithmetic; no measured third-party-oracle result or existence query is claimed.'];
}
$rows[] = ['input' => str_repeat(' ', 120).'123456782', 'valid' => false, 'reason' => 'input_too_large', 'note' => 'Original 128-byte input bound precedes trimming and every structural rule.'];
$json = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
$file = __DIR__.'/fixtures/ca-sin.json';
if (in_array('--check', $argv, true)) {
    exit(is_file($file) && file_get_contents($file) === $json ? 0 : 1);
}
if (file_put_contents($file, $json) !== strlen($json)) {
    throw new RuntimeException('Unable to write the Canadian SIN structural fixture corpus.');
}
echo count($rows)." Canadian SIN source-adjudicated fixture rows written.\n";
