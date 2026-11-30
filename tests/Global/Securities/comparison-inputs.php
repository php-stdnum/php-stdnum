<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

$values = ['', ' ', '#', 'B1F3M59', 'B1F3M58', '0263494', '0000000'];
// Read independently authored source-first vectors, never validator/Faker output.
require_once $head.'/tests/Global/Cfi/TestVectors.php';
require_once $head.'/tests/Global/Mic/TestVectors.php';
foreach ([
    \Stdnum\Tests\Global\Cfi\TestVectors::LEXICAL,
    \Stdnum\Tests\Global\Cfi\TestVectors::FAKER,
    \Stdnum\Tests\Global\Mic\TestVectors::FICTIONAL,
    \Stdnum\Tests\Global\Mic\TestVectors::REGISTER_SPECIMENS,
    \Stdnum\Tests\Global\Mic\TestVectors::LEXICAL,
    \Stdnum\Tests\Global\Mic\TestVectors::FAKER,
] as $rows) {
    array_push($values, ...array_values($rows));
}
// SIX's source-qualified ordinary-share subset has 4*2*3*3 combinations.
// Enumerate it independently; its membership is not selected by either parser.
$profile = [];
foreach (str_split('VNRE') as $voting) {
    foreach (str_split('TU') as $restriction) {
        foreach (str_split('OPF') as $payment) {
            foreach (str_split('BRN') as $form) {
                $profile[] = 'ES'.$voting.$restriction.$payment.$form;
            }
        }
    }
}
if (count($profile) !== 72 || count(array_unique($profile)) !== 72) {
    throw new RuntimeException('The independent ordinary-share profile is incomplete.');
}
array_push($values, ...$profile);
foreach (['ESVUFR', 'ESXXXX', 'MMXXXX', 'XXXXXX', 'ABCD', 'ABCO', 'XNAS', 'XNGS', 'XTK1', '360T', '0000', '000000'] as $anchor) {
    $values[] = $anchor;
    $values[] = strtolower($anchor);
    foreach ([' ', "\t", "\n", '-', '.', 'CFI', 'MIC'] as $wrapper) {
        $values[] = $wrapper.$anchor;
        $values[] = $anchor.$wrapper;
    }
}
// Alphabet/digit boundaries at each position, plus genuinely out-of-alphabet
// characters; no category/group list is inferred from these lexical inputs.
foreach (['ESVUFR', 'ABCD'] as $anchor) {
    foreach (str_split('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ') as $character) {
        for ($position = 0; $position < strlen($anchor); $position++) {
            $values[] = substr_replace($anchor, $character, $position, 1);
        }
    }
    foreach ([' ', '-', '.', '_', '/', ':', "\0", '١', '１', 'Ａ'] as $character) {
        for ($position = 0; $position < strlen($anchor); $position++) {
            $values[] = substr_replace($anchor, $character, $position, 1);
        }
    }
    $values[] = str_repeat(' ', 128 - strlen($anchor)).$anchor;
    $values[] = str_repeat(' ', 129 - strlen($anchor)).$anchor;
}
foreach (range(0, 8) as $length) {
    $values[] = str_repeat('0', $length);
    $values[] = str_repeat('A', $length);
}

return $values;
