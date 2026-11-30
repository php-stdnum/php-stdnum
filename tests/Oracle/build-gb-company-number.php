<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Reproduce the adjudicated structural corpus from independent source vectors.
// Neither a validator nor a Faker selects rows or supplies expected results.
// No external-oracle measurement or actual assignment is claimed.
require dirname(__DIR__, 2).'/vendor/autoload.php';

use Stdnum\Tests\GB\CompanyNumber\TestVectors;

$rows = [];
foreach (TestVectors::VALID as [$input]) {
    $rows[] = ['input' => $input, 'valid' => true, 'note' => 'Independent Companies House representation specimen or explicit broad structural policy; synthetic, no assignment or external-oracle measurement claimed.'];
}
foreach (TestVectors::invalid() as [$input, $reason]) {
    $rows[] = ['input' => $input, 'valid' => false, 'reason' => $reason->value, 'note' => 'Independent ASCII, width, normalization or declared component-grammar boundary; no external-oracle verdict claimed.'];
}
$json = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
$file = __DIR__.'/fixtures/gb-companynumber.json';
if (in_array('--check', $argv, true)) {
    exit(is_file($file) && file_get_contents($file) === $json ? 0 : 1);
}
if (file_put_contents($file, $json) !== strlen($json)) {
    throw new RuntimeException('Unable to write Companies House representation fixture corpus.');
}
echo count($rows)." Companies House fixture rows written.\n";
