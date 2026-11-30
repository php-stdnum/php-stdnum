<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

$values = ['', ' ', '#', 'B1F3M59', 'B1F3M58', '0263494', '0000000'];
// Read the independent source-first SEDOL fixture population. Neither arm's
// validator or Faker decides which inputs the comparison will observe.
$independent = json_decode(file_get_contents($head.'/tests/Global/Sedol/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
if ($independent['schema_version'] !== 1 || $independent['identity'] !== 'global.sedol'
    || count($independent['positions']) !== 176 || count($independent['controls']) !== 10
    || count($independent['legacy']) !== 13 || count($independent['edges']) !== 4) {
    throw new RuntimeException('The independent SEDOL input population is incomplete.');
}
foreach (['official_positive', 'official_negative', 'controls', 'legacy', 'edges'] as $section) {
    foreach ($independent[$section] as $value) {
        $values[] = $value;
        $values[] = substr($value, 0, 6).(string) (((int) $value[6] + 1) % 10);
    }
}
foreach ($independent['positions'] as $row) {
    $values[] = $row['value'];
    $values[] = substr($row['value'], 0, 6).(string) (((int) $row['value'][6] + 1) % 10);
}
$anchor = 'B1F3M59';
$values[] = $anchor;
$values[] = strtolower($anchor);
for ($length = 0; $length <= 9; $length++) {
    $values[] = str_repeat('0', $length);
}
foreach (['A', 'E', 'I', 'O', 'U', '/', ':', "\0", '١', '１'] as $char) {
    for ($position = 0; $position < 7; $position++) {
        $values[] = substr($anchor, 0, $position).$char.substr($anchor, $position + 1);
    }
}
foreach ([' ', "\t", "\n", '-', '.', 'SEDOL', 'GB'] as $wrapper) {
    $values[] = $wrapper.$anchor;
    $values[] = $anchor.$wrapper;
}

return $values;
