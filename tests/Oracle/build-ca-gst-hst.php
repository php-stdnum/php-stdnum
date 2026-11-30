<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Rebuild FORMAT observations solely from the frozen pre-production vectors.
// No native validator, checksum, Faker or external oracle determines a verdict.
// CRA's complete account illustration names GST/HST; constructed strings do not
// assert account allocation, simplified/ordinary status or actual registration.
require dirname(__DIR__, 2).'/vendor/autoload.php';

use Stdnum\Tests\CA\GstHst\TestVectors;

$rows = [];
foreach (TestVectors::VALID as [$input]) {
    $rows[] = ['input' => $input, 'valid' => true, 'note' => 'Independently frozen complete BN9+RT+reference4 format. No checksum, allocation, holder, current registration or ordinary/simplified status claim.'];
}
foreach (TestVectors::INVALID as [$input, $reason]) {
    $rows[] = ['input' => $input, 'valid' => false, 'reason' => $reason->value, 'note' => 'Independently frozen complete-account envelope or numeric-width boundary. No generated identifier was submitted to CRA.'];
}
$json = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
$file = __DIR__.'/fixtures/ca-gsthst.json';
$check = in_array('--check', $argv, true);
if (! $check && (file_put_contents($file, $json) !== strlen($json) || file_get_contents($file) !== $json)) {
    throw new RuntimeException('Unable to write the complete Canadian GST/HST format fixture corpus.');
}
echo count($rows)." Canadian GST/HST source-adjudicated format rows.\n";
if ($check) {
    exit(is_file($file) && file_get_contents($file) === $json ? 0 : 1);
}
