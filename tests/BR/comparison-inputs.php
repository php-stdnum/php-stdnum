<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

$values = ['', ' ', '#'];
// Read independently authored source-first fixtures, not either arm's verdicts.
require_once $head.'/tests/BR/Cpf/TestVectors.php';
foreach (Stdnum\Tests\BR\Cpf\TestVectors::CHECKSUM as $row) {
    $values[] = $row[0];
    foreach (str_split('0123456789') as $digit) {
        $values[] = substr($row[0], 0, 10).$digit;
        $values[] = substr($row[0], 0, 9).$digit.$row[0][10];
    }
}
foreach (Stdnum\Tests\BR\Cpf\TestVectors::PRESENTATION as $row) {
    $values[] = $row[0];
}
foreach (Stdnum\Tests\BR\Cpf\TestVectors::invalid() as $row) {
    $values[] = $row[0];
}
$cnpj = json_decode(file_get_contents($head.'/tests/BR/Cnpj/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
if (count($cnpj) !== 560) {
    throw new RuntimeException('The independent CNPJ source-first fixture population changed.');
}
foreach ($cnpj as $row) {
    $values[] = $row['value'];
}
// Published RFB illustrations plus independently constructed sparse-body collision
// witnesses; no real-person data, company dataset or parser-selected membership.
foreach (['00000000604', '00000000000604', '12ABC34501DE35', '00000000E08G12'] as $anchor) {
    $values[] = $anchor;
    foreach ([' ', "\t", "\n", '-', '.', 'BR', '00'] as $wrapper) {
        $values[] = $wrapper.$anchor;
        $values[] = $anchor.$wrapper;
    }
    foreach (['0', '9', 'A', 'a', '-', '/', "\0", '١', '１'] as $character) {
        for ($position = 0; $position < strlen($anchor); $position++) {
            $values[] = substr_replace($anchor, $character, $position, 1);
        }
    }
    $values[] = str_repeat(' ', 128 - strlen($anchor)).$anchor;
    $values[] = str_repeat(' ', 129 - strlen($anchor)).$anchor;
}
array_push(
    $values,
    '000.000.001-91',
    '00.000.000/0001-91',
    '12.ABC.345/01DE-35',
    '00.000.000/E08G-12',
    '00000000000191',
    '00000001000055',
    '12abc34501de35',
    '12ABC34501DE3A',
    'BR00000000191',
    'BR12ABC34501DE35'
);
foreach (range(0, 16) as $length) {
    $values[] = str_repeat('0', $length);
}

return $values;
