<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Reproduce the curated corpus from independent vectors frozen before production.
// No validator/Faker selects rows or supplies an expected verdict; no external
// oracle measurement is claimed by this source-derived corpus.
require dirname(__DIR__, 2).'/vendor/autoload.php';

use Stdnum\Tests\CH\Vat\TestVectors;

$rows = [];
foreach (TestVectors::VALID as [$input]) {
    $rows[] = ['input' => $input, 'valid' => true, 'note' => 'Frozen independent UID scalar products with ESTV marked VAT layout; structural policy, no issuance or external-oracle measurement claimed.'];
}
foreach (TestVectors::invalid() as [$input, $reason]) {
    $rows[] = ['input' => $input, 'valid' => false, 'reason' => $reason->value, 'note' => 'Frozen independent structural arithmetic or explicit marked-parser scope boundary; no external-oracle verdict claimed.'];
}
$json = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
$file = __DIR__.'/fixtures/ch-vat.json';
if (in_array('--check', $argv, true)) {
    exit(is_file($file) && file_get_contents($file) === $json ? 0 : 1);
}
if (file_put_contents($file, $json) !== strlen($json)) {
    throw new RuntimeException('Unable to write Swiss VAT fixture corpus.');
}
echo count($rows)." Swiss VAT fixture rows written.\n";
