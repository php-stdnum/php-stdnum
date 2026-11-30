<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

$values = ['', ' ', '#', 'B1F3M59', 'B1F3M58', '0263494', '0000000'];
// Independent source specimens and scheme boundaries, selected without either parser.
// Febelfin AOS1.2 worked example; SIX AnnexA/B QR illustrations.
foreach (['010806817183', '000000000097', '000000000505',
    '000008207791225857421286694', '210000000003139471430009017',
    '000000000000000000000000000', '1878583', '18 78583', 'RF712348231'] as $anchor) {
    $values[] = $anchor;
    foreach ([' ', "\t", "\n", '-', '.', '+++', 'OGM', 'QR'] as $wrapper) {
        $values[] = $wrapper.$anchor;
        $values[] = $anchor.$wrapper;
    }
    foreach (str_split('0123456789AZ') as $character) {
        for ($position = 0; $position < strlen($anchor); $position++) {
            $values[] = substr_replace($anchor, $character, $position, 1);
        }
    }
    foreach ([' ', '-', '.', '/', '+', "\0", '١', '１'] as $character) {
        for ($position = 0; $position < strlen($anchor); $position++) {
            $values[] = substr_replace($anchor, $character, $position, 1);
        }
    }
    $values[] = str_repeat(' ', 128 - strlen($anchor)).$anchor;
    $values[] = str_repeat(' ', 129 - strlen($anchor)).$anchor;
}
$values[] = '+++010/8068/17183+++';
$values[] = '00 00082 07791 22585 74212 86694';
$values[] = '21 00000 00003 13947 14300 09017';
foreach (range(0, 29) as $length) {
    $values[] = str_repeat('0', $length);
}

return $values;
