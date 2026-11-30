<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\MissingResourceException;
use Stdnum\US\Naics2022;

require dirname(__DIR__, 3).'/vendor/autoload.php';

// Independently derived from the official Census workbooks using sorted ASCII codes.
$expectedKeys = '121ab753f587ddd399e1b16e40c2f11df1170878f1951c1bf9f5bfcd4a62afb7';
$expectedTitles = '1ea311d4e011143d3e117f567d0f30f2bcbcce198dc1632d5d56cb248f258a66';
$withoutLabels = ($argv[1] ?? null) === '--without-labels';
if ($withoutLabels) {
    try {
        Naics2022::parse('111110')->label();
        throw new RuntimeException('The isolated run must have no optional title resource.');
    } catch (MissingResourceException $error) {
        if (! str_contains($error->getMessage(), 'naics-2022-labels.php')) {
            throw $error;
        }
    }
}
$keys = [];
$titles = hash_init('sha256');
for ($i = 0; $i < 1_000_000; $i++) {
    $code = sprintf('%06d', $i);
    $reason = Naics2022::check($code);
    if ($reason === null) {
        $value = Naics2022::parse($code);
        $keys[] = $value->compact();
        if (! $withoutLabels) {
            hash_update($titles, $code."\t".$value->label()."\n");
        }
    } elseif ($reason !== GenericInvalidReason::InvalidComponent) {
        throw new RuntimeException("Unexpected six-digit rejection at $code");
    }
}
if (count($keys) !== 1012 || hash('sha256', implode("\n", $keys)."\n") !== $expectedKeys) {
    throw new RuntimeException('Accepted codes differ from the US 2022 national catalog.');
}
if (! $withoutLabels && hash_final($titles) !== $expectedTitles) {
    throw new RuntimeException('The public US 2022 national industry titles differ from Census.');
}
$generated = [];
// An independent mulberry32 walk of the sorted official workbook covers all rows by seed 7719.
for ($seed = 0; $seed <= 7719; $seed++) {
    $generated[Naics2022::fake(seed: $seed)->compact()] = true;
}
ksort($generated, SORT_STRING);
if (array_map('strval', array_keys($generated)) !== $keys) {
    throw new RuntimeException('The 7,720 seed witnesses failed to reach the full national catalog.');
}
echo '1,000,000 spellings, 1,012 US national industries and 1,012 reachable members verified',
$withoutLabels ? ' without the title resource.' : ' with all official titles.', PHP_EOL;
