<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Isbn10;
use Stdnum\Global\Isbn13;

it('accepts precisely three minimally retained publisher observations independently of generated specimens', function (): void {
    $data = json_decode(file_get_contents(__DIR__.'/observed-books.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['observations'])->toHaveCount(3)
        ->and(array_column($data['observations'], 'isbn'))->toBe(['0662533313', '9781961584600', '9798385161850']);
    foreach ($data['observations'] as $row) {
        $class = $row['type'] === 'global.isbn10' ? Isbn10::class : Isbn13::class;
        expect(class_exists($class))->toBeTrue();
        $value = $row['isbn'];
        $sum = 0;
        foreach (str_split($value) as $index => $digit) {
            $sum += (int) $digit * (strlen($value) === 10 ? 10 - $index : ($index % 2 === 0 ? 1 : 3));
        }
        expect($sum % (strlen($value) === 10 ? 11 : 10))->toBe(0)
            ->and($class::parse($value)->compact())->toBe($value);
    }
});
