<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

$values = ['', ' ', '#'];
// Read independently authored source-first fixtures, not either arm's verdicts.
$fixture = static fn (string $path): array => json_decode(file_get_contents($head.'/'.$path), true, flags: JSON_THROW_ON_ERROR);
$regon = $fixture('tests/PL/Regon/native.generated.json');
array_push($values, ...$regon['positional9'], ...$regon['positional14'], ...$regon['endpoints'], ...$regon['invalid_parent_valid_local_control']);
foreach (array_merge($regon['controls9'], $regon['controls14']) as $row) {
    foreach (str_split('0123456789') as $digit) {
        $values[] = $row['body'].$digit;
    }
}
foreach ($fixture('tests/FI/Ytunnus/native.generated.json') as $row) {
    foreach (str_split('0123456789') as $digit) {
        $values[] = $row['body'].$digit;
        $values[] = $row['body'].'-'.$digit;
    }
}
$orgnr = $fixture('tests/SE/Orgnr/native.generated.json');
array_push($values, ...$orgnr['examples'], ...$orgnr['controls'], ...$orgnr['thirds'], ...$orgnr['leading'], ...$orgnr['edges']);
// Synthetic cross-format/country/personal/VAT neighbours. Population is fixed
// independently of which parser accepts a value. No issued personal ID is used.
foreach (['12345678512347', '1234567-1', '1234567897'] as $anchor) {
    $values[] = $anchor;
    foreach ([' ', "\t", "\n", '-', '.', 'PL', 'FI', 'SE', '16'] as $wrapper) {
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
    '123456785',
    '12345678512347',
    '12345671',
    '1234567-1',
    'FI12345671',
    '1234567-8',
    '003712345671',
    '12345671001',
    '1234567897',
    '123456-7897',
    '161234567897',
    '16123456-7897',
    '191234567897',
    'SE123456789701',
    '123456789701'
);
foreach (range(0, 16) as $length) {
    $values[] = str_repeat('0', $length);
}

return $values;
