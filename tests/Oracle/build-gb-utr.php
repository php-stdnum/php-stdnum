<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Reproduce adjudicated structural observations from frozen source-first vectors.
// No production UTR parser, checksum helper, Faker or external-oracle output is
// called to decide a fixture expectation. HMRC technical illustrations and the
// synthetic equation/grammar cases are not issued-taxpayer evidence.
require dirname(__DIR__, 2).'/vendor/autoload.php';

use Stdnum\Tests\GB\Utr\TestVectors;

$rows = [];
foreach (TestVectors::CHECKSUM as $name => [$core]) {
    $note = $name === 'HMRC-technical-illustration'
        ? 'HMRC reference-checker README and checker specifications at revision9947ea00053ebfd91b8a7968262baabc25f345b1 publish2234567890 as a UTR technical illustration. No actual issuance or taxpayer association is asserted.'
        : 'Independent pre-code arithmetic illustration from the exact HMRC body-weight/modulus/remainder lookup; not collected personal data, issued-taxpayer evidence or a measured external-oracle verdict.';
    $rows[] = ['input' => $core, 'valid' => true, 'note' => $note];
}
foreach (TestVectors::PRESENTATION as [$input]) {
    $rows[] = ['input' => $input, 'valid' => true, 'note' => 'Frozen HMRC-supported ten-digit UTR visual-space or one boundaryK presentation; ASCII details and five-plus-five editable output are library policy. Canonicalization does not infer Self Assessment status or holder type.'];
}
foreach (TestVectors::invalid() as [$input, $reason]) {
    $rows[] = ['input' => $input, 'valid' => false, 'reason' => $reason->value, 'note' => 'Frozen independent checksum, ASCII, K, width or explicitly unsupported13-digit presentation boundary. No arbitrary first/last-three truncation, authority lookup or measured external-oracle verdict is claimed.'];
}
$json = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
$file = __DIR__.'/fixtures/gb-utr.json';
if (in_array('--check', $argv, true)) {
    exit(is_file($file) && file_get_contents($file) === $json ? 0 : 1);
}
if (file_put_contents($file, $json) !== strlen($json)) {
    throw new RuntimeException('Unable to write GB UTR structural fixture corpus.');
}
echo count($rows)." GB UTR fixture rows written.\n";
