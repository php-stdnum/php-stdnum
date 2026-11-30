<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

$values = ['', ' ', '#', '0110138202011100377664', str_repeat('0', 22)];
// Read independent source-first CVU fixtures; neither arm selects its inputs.
$independent = json_decode(file_get_contents($head.'/tests/AR/Cvu/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
foreach (['controls', 'positions', 'edges', 'wrong_marker', 'wrong_reserved'] as $section) {
    foreach ($independent[$section] as $value) {
        $values[] = $value;
        $wrongFirst = $value;
        $wrongFirst[7] = (string) (((int) $wrongFirst[7] + 1) % 10);
        $values[] = $wrongFirst;
        $values[] = substr($value, 0, 21).(string) (((int) $value[21] + 1) % 10);
    }
}
for ($length = 0; $length <= 24; $length++) {
    $values[] = str_repeat('0', $length);
}
$anchor = $independent['edges'][0];
foreach (['A', '/', ':', "\0", '١', '１'] as $char) {
    for ($position = 0; $position < 22; $position++) {
        $values[] = substr($anchor, 0, $position).$char.substr($anchor, $position + 1);
    }
}
foreach ([' ', "\t", "\n", '-', '.', 'CBU', 'CVU', 'AR'] as $wrapper) {
    $values[] = $wrapper.$anchor;
    $values[] = $anchor.$wrapper;
}

return $values;
