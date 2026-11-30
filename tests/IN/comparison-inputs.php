<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

$values = ['', ' ', '#'];
// Both specimen sides are read from the independent authors' source-first
// constants. No validator or Faker selects membership. This recipe itself is
// the reproducible builder of the ephemeral150-probe artifact.
require_once __DIR__.'/Pan/TestVectors.php';
require_once __DIR__.'/Gstin/TestVectors.php';
require_once $head.'/tests/MX/Rfc/TestVectors.php';
$probes = [
    ...Stdnum\Tests\IN\Pan\TestVectors::ACCEPTED, ...Stdnum\Tests\IN\Pan\TestVectors::REJECTED,
    ...Stdnum\Tests\IN\Gstin\TestVectors::ACCEPTED, ...Stdnum\Tests\IN\Gstin\TestVectors::REJECTED,
    ...Stdnum\Tests\IN\Gstin\TestVectors::UNSUPPORTED,
    ...Stdnum\Tests\MX\Rfc\TestVectors::ACCEPTED, ...Stdnum\Tests\MX\Rfc\TestVectors::REJECTED,
    'DEB00010100A', // Independent RFC/EORI cross-border lexical collision.
];
$anchors = [Stdnum\Tests\IN\Pan\TestVectors::ACCEPTED[0], Stdnum\Tests\IN\Gstin\TestVectors::ACCEPTED[0], Stdnum\Tests\MX\Rfc\TestVectors::ACCEPTED[0]];
foreach ($anchors as $anchor) {
    $probes[] = str_repeat(' ', 128 - strlen($anchor)).$anchor;
    $probes[] = str_repeat(' ', 129 - strlen($anchor)).$anchor;
    $probes[] = ' '.$anchor.' ';
    $probes[] = strtolower($anchor);
    $probes[] = "\0".$anchor;
    $probes[] = $anchor."\0";
}
foreach (range(0, 14) as $position) {
    foreach ($anchors as $anchor) {
        if ($position < strlen($anchor)) {
            foreach (['#', '0', 'a', 'Ñ'] as $character) {
                $probes[] = substr_replace($anchor, $character, $position, 1);
            }
        }
    }
}
$probes = array_slice(array_values(array_unique($probes)), 0, 150);
if (count($probes) !== 150) {
    throw new RuntimeException('The independent batch probe population must contain exactly150 unique values.');
}
array_push($values, ...$probes);

return $values;
