<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Rebuild lexical observations only from independently frozen pre-code vectors.
// No native validator, checksum helper, Faker or external oracle is invoked.
// These constructed format examples prove neither issuance nor non-assignment.
require dirname(__DIR__, 2).'/vendor/autoload.php';

use Stdnum\Tests\CA\Itn\TestVectors as ItnVectors;
use Stdnum\Tests\CA\Ttn\TestVectors as TtnVectors;

$check = in_array('--check', $argv, true);
$matches = true;
foreach (['itn' => ItnVectors::class, 'ttn' => TtnVectors::class] as $identifier => $vectors) {
    $rows = [];
    foreach ($vectors::VALID as [$input]) {
        $rows[] = ['input' => $input, 'valid' => true, 'note' => 'Independent frozen CRA lexical-format example. No checksum, assignment, existence, status, eligibility or measured third-party-oracle result is asserted.'];
    }
    foreach ($vectors::INVALID as [$input, $reason]) {
        $rows[] = ['input' => $input, 'valid' => false, 'reason' => $reason->value, 'note' => 'Independent frozen ASCII-character, width or identifier-specific prefix boundary. No personal number or constructed value was queried at CRA.'];
    }
    $json = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    $file = __DIR__.'/fixtures/ca-'.$identifier.'.json';
    if ($check) {
        $matches = $matches && is_file($file) && file_get_contents($file) === $json;
    } elseif (file_put_contents($file, $json) !== strlen($json) || file_get_contents($file) !== $json) {
        throw new RuntimeException('Unable to write the Canadian personal tax format fixture corpus.');
    }
    echo count($rows).' Canadian '.strtoupper($identifier)." source-adjudicated format rows.\n";
}
if ($check) {
    exit($matches ? 0 : 1);
}
