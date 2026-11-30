<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

function gs1KeyNativeFixture(int $width): array
{
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['official_gln'])->toHaveCount(3)
        ->and($data['official_sscc'])->toHaveCount(5)->and($data['cases'])->toHaveCount(2);
    $rows = array_values(array_filter($data['cases'], static fn (array $row): bool => $row['width'] === $width));
    expect($rows)->toHaveCount(1)->and($rows[0]['controls'])->toHaveCount(10)
        ->and($rows[0]['positional'])->toHaveCount(($width - 1) * 4);

    return ['case' => $rows[0], 'official' => $data[$width === 13 ? 'official_gln' : 'official_sscc'], 'generic' => $data['official_18_digit_control']];
}

function gs1KeyIndependentSum(#[SensitiveParameter] string $value): int
{
    $sum = 0;
    foreach (str_split($value) as $index => $digit) {
        $sum += (int) $digit * ((strlen($value) - $index) % 2 === 0 ? 3 : 1);
    }

    return $sum;
}
