<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Rebuild format observations only from the independent pre-production vectors.
// No native validator, Faker, checksum helper or third-party oracle is invoked.
// The GC/CRA illustration is lexical evidence, not a registered-number witness.
require dirname(__DIR__, 2).'/vendor/autoload.php';

use Stdnum\Tests\CA\BusinessNumber\TestVectors;

$rows = [];
foreach (TestVectors::VALID as [$input]) {
    $rows[] = ['input' => $input, 'valid' => true, 'note' => 'Independent frozen nine-digit BN format example. No checksum, assignment, business identity, account existence or registration status is asserted.'];
}
foreach (TestVectors::INVALID as [$input, $reason]) {
    $rows[] = ['input' => $input, 'valid' => false, 'reason' => $reason->value, 'note' => 'Independent frozen BN ASCII-character or width boundary. No program account is converted and no constructed identifier was submitted to CRA.'];
}
$json = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
$file = __DIR__.'/fixtures/ca-businessnumber.json';
$check = in_array('--check', $argv, true);
if (! $check && (file_put_contents($file, $json) !== strlen($json) || file_get_contents($file) !== $json)) {
    throw new RuntimeException('Unable to write the Canadian Business Number format fixture corpus.');
}
echo count($rows)." Canadian BN source-adjudicated format rows.\n";
if ($check) {
    exit(is_file($file) && file_get_contents($file) === $json ? 0 : 1);
}
