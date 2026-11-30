<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

$values = ['', ' ', '#'];
// Read independently authored source-first fixtures, not either arm's verdicts.
$fixture = static fn (string $path): array => json_decode(file_get_contents($head.'/'.$path), true, flags: JSON_THROW_ON_ERROR);
// Czech controls were independently calculated before production; every
// candidate terminal digit is observed, not only values the new parser accepts.
foreach ($fixture('tests/CZ/Ico/native.generated.json') as $row) {
    foreach (str_split('0123456789') as $digit) {
        $values[] = $row['body'].$digit;
    }
}
// Source-first Slovenian arithmetic and unit-reference probes. These strings
// are synthetic except the explicitly published AJPES corporate specimens.
foreach (['0000019', '0000060', '1234552', '9999990', '5048664'] as $entity) {
    $values[] = $entity;
    foreach (['000', '001', '004', '026', '028', '999', 'A00', 'Z99', 'a00', 'z99'] as $suffix) {
        $values[] = $entity.$suffix;
    }
}
foreach (['000000', '123456'] as $body) {
    foreach (str_split('0123456789') as $digit) {
        $values[] = $body.$digit;
        $values[] = $body.$digit.'000';
        $values[] = $body.$digit.'A00';
    }
}
// No competent Estonian checksum/leading-domain rule was acquired. Preserve
// every decimal character at every position without asserting issuance.
for ($position = 0; $position < 8; $position++) {
    foreach (str_split('0123456789') as $digit) {
        $values[] = substr_replace('00000000', $digit, $position, 1);
    }
}
// Synthetic cross-format/country/personal/VAT neighbours. Population is fixed
// independently of which parser accepts a value. No issued personal ID is used.
foreach (['47117061', '70000310', '0000019A00'] as $anchor) {
    $values[] = $anchor;
    foreach ([' ', "\t", "\n", '-', '.', 'CZ', 'EE', 'SI', '00'] as $wrapper) {
        $values[] = $wrapper.$anchor;
        $values[] = $anchor.$wrapper;
    }
    foreach (['0', '9', 'A', '-', '/', "\0", '١', '１'] as $character) {
        for ($position = 0; $position < strlen($anchor); $position++) {
            $values[] = substr_replace($anchor, $character, $position, 1);
        }
    }
    $values[] = str_repeat(' ', 128 - strlen($anchor)).$anchor;
    $values[] = str_repeat(' ', 129 - strlen($anchor)).$anchor;
}
array_push(
    $values,
    '47117061',
    'CZ47117061',
    '70000310',
    'EE70000310',
    '60000008',
    '60000000',
    '00000000000',
    'A0000000000',
    '0000019',
    '0000019000',
    '0000019001',
    '0000019A00',
    '00000190A0',
    '000001900A',
    'SI0000019',
    '5048664000',
    '5048664004',
    '5048664026',
    '5048664028'
);
foreach (range(0, 16) as $length) {
    $values[] = str_repeat('0', $length);
}

return $values;
