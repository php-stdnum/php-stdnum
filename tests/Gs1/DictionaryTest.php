<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// General Specifications 26.0 §3.2 lists the overall field and separator;
// the syntax dictionary's named components further partition that field.
it('retains independently specified GS1 field boundaries including non-predefined fixed fields', function (): void {
    $path = __DIR__.'/../../resources/gs1/dictionary.php';
    expect(is_file($path))->toBeTrue();
    $dictionary = require $path;
    expect($dictionary)->toHaveCount(541);
    $fields = [
        '00' => [true, ['N', 18, 18, false]],
        '01' => [true, ['N', 14, 14, false]],
        '3105' => [true, ['N', 6, 6, false]],
        '3939' => [false, ['N', 3, 3, false], ['N', 1, 15, false]],
        '410' => [true, ['N', 13, 13, false]],
        '7007' => [false, ['N', 6, 6, false], ['N', 6, 6, true]],
        '8008' => [false, ['N', 6, 6, false], ['N', 2, 2, false], ['N', 2, 2, true], ['N', 2, 2, true]],
        '8010' => [false, ['Y', 1, 30, false]],
        '8030' => [false, ['Z', 1, 90, false]],
        '8040' => [false, ['N', 15, 15, false]],
        '8043' => [false, ['N', 18, 18, false], ['N', 1, 2, true]],
        '99' => [false, ['X', 1, 90, false]],
    ];
    foreach ($fields as $ai => $field) {
        $row = $dictionary[$ai];
        expect([$row['predefined'], ...array_map(fn (array $c) => array_slice($c, 0, 4), $row['components'])])->toBe($field);
    }
    expect($dictionary['250']['req'])->toBe(['01,8006', '21'])
        ->and($dictionary['3105']['ex'])->toBe(['310n'])
        ->and($dictionary['7007']['components'][1][4])->toBe(['yymmdd']);
    foreach (['3106', '393', '3944', '3960', '8044'] as $unassigned) {
        expect(array_key_exists($unassigned, $dictionary))->toBeFalse();
    }
});
