<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

$values = ['', ' ', '#', '002180032240946700', '002180000000000012', '002180000000000164', '002180000000000009', '002180000000000313'];
$control = static function (string $body): string {
    // Three independent position columns, rather than the runtime weighted loop.
    $columns = [0, 0, 0];
    foreach (str_split($body) as $i => $digit) {
        $columns[$i % 3] += (int) $digit;
    }

    return (string) ((1000 - 3 * $columns[0] - 7 * $columns[1] - $columns[2]) % 10);
};
for ($position = 0; $position < 17; $position++) {
    for ($digit = 0; $digit < 10; $digit++) {
        $body = str_repeat('0', 17);
        $body[$position] = (string) $digit;
        $value = $body.$control($body);
        $values[] = $value;
        $values[] = $body.(string) (((int) $value[17] + 1) % 10);
    }
}
for ($length = 0; $length <= 20; $length++) {
    $values[] = str_repeat('0', $length);
}
$anchor = '002180032240946700';
foreach (['A', '/', ':', "\0", '١', '１'] as $char) {
    for ($position = 0; $position < 18; $position++) {
        $values[] = substr($anchor, 0, $position).$char.substr($anchor, $position + 1);
    }
}
foreach ([' ', "\t", "\n", '-', '.', 'CLABE', 'MX'] as $wrapper) {
    $values[] = $wrapper.$anchor;
    $values[] = $anchor.$wrapper;
}

return $values;
