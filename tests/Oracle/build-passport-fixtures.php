<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Export independent national-format expectations, never runtime verdicts.
// GB's artifact supplies its cases. Other countries repeat
// independent specimens and boundary constructions from their own native tests.
// No validator, Faker, online service or measured external oracle is called.
$gbSource = json_decode(file_get_contents(dirname(__DIR__).'/GB/Passport/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
$gb = [];
foreach ($gbSource['cases'] as $case) {
    if ($case['reason'] === 'input_too_large') {
        continue;
    }
    $case['note'] = 'Independent UK nine-digit structural fixture; synthetic, no assignment or external-oracle measurement claimed.';
    $gb[] = $case;
}

$us = [];
$append = static function (string $input, bool $valid, ?string $reason, string $note) use (&$us): void {
    // Keep the first provenance note when a boundary repeats a published example.
    $key = base64_encode($input);
    if (isset($us[$key])) {
        if ($us[$key]['valid'] !== $valid || $us[$key]['reason'] !== $reason) {
            throw new RuntimeException('Conflicting independently authored passport expectations.');
        }

        return;
    }
    $us[$key] = ['input' => $input, 'valid' => $valid, 'reason' => $reason, 'note' => $note];
};
foreach ([
    'E00007734' => 'US Department of State next-generation passport-book SPECIMEN for fictional HAPPY TRAVELER; not an issued-holder record.',
    '123456789' => 'US Department of State 8 FAM 505.2-14 illustrative passport reference; not an issued-holder record.',
    'B9876543' => 'Pennsylvania Guide for I-9 Verifiers, 2023-07-28 page 5, illustrative historical passport number; preserve it without E-Verify conversion.',
] as $input => $note) {
    $append((string) $input, true, null, $note);
}
$constructed = 'Synthetic grammar boundary; no checksum, allocation, passport-card distinction or external-oracle verdict claimed.';
foreach (['000000000', '999999999', 'A00000000', 'Z99999999', 'A0000000', 'Z9999999', 'C00000000', 'I00000000', 'O00000000'] as $input) {
    $append($input, true, null, $constructed);
}
foreach (str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ') as $prefix) {
    foreach ([7, 8] as $digits) {
        $append($prefix.str_repeat('0', $digits), true, null, $constructed);
    }
}
foreach (['000000000', 'A00000000', 'A0000000'] as $base) {
    for ($position = ctype_digit($base[0]) ? 0 : 1; $position < strlen($base); $position++) {
        foreach (str_split('0123456789') as $digit) {
            $append(substr_replace($base, $digit, $position, 1), true, null, $constructed);
        }
    }
}
$negative = 'Independent width, field or strict original-input boundary; shared reason ordering follows Validation and typed failures, not an authority existence check.';
foreach (['0', '123456', '1234567', 'A123456', 'A123456789', '1234567890', str_repeat('0', 128)] as $input) {
    $append($input, false, 'invalid_length', $negative);
}
foreach (['', ' ', "\t", ' A12345678', "A12345678\n", 'A12-345678', 'A12/345678',
    'A12.345678', 'A12,345678', 'a123456789', 'Ａ12345678', 'A１２３４５６７８',
    '12345678', 'a12345678', 'a1234567', 'AA1234567', '12345678A', '1234567A',
    'A123456<', 'A123456*', 'A123456?', 'A123456-', 'A123456/', 'A123456.', 'A123456,',
    'A123456 ', "A123456\t", "A123456\0", "A123456\n", "A123456\r",
    'Ａ123456', 'A１２34', 'A١٢٣45', "A12345\u{00A0}"] as $input) {
    $append($input, false, 'invalid_format', $negative);
}

$national = [
    'ca-passport.json' => [
        'valid' => ['P123456AA', 'ZE000774', 'A000000AA', 'Z999999ZZ', 'I012345OO', 'O000001II', 'AA000000', 'ZZ999999', 'IO012345', 'AB123456'],
        'invalid_format' => ['', 'a000000AA', 'A000000aa', '000000000', 'A00000000', 'AA0000000', 'A000000A0', 'AA00000A', ' A000000AA', 'A000-000AA', 'A000000A<', 'Ａ000000AA'],
        'invalid_length' => ['A', 'AA00000', 'A000000AAA'],
    ],
    'de-passport.json' => [
        'valid' => ['C01X0006H', 'C12345678', 'F00000000', 'GCFGHJKLM', 'KZZZZZZZZ', '000000000', '000123456', '999999999', 'A0000000', 'Z0000000'],
        'invalid_format' => ['', 'c12345678', 'C1234567O', 'A12345678', 'C1234567A', 'O1234567', ' C12345678', 'C123-45678', 'C1234567<', 'Ｃ12345678'],
        'invalid_length' => ['C', 'C123456', 'C123456789'],
    ],
    'au-passport.json' => [
        'valid' => ['PA1234567', 'A0000000', 'Z9999999', 'D0123456', 'AA0000000', 'ZZ9999999', 'PA0000000', 'PO0000001'],
        'invalid_format' => ['', 'pa1234567', '00000000', 'PA123456A', 'AAA123456', ' PA1234567', 'PA123-4567', 'PA123456<', 'ＰA1234567'],
        'invalid_length' => ['A', 'PA1234', 'PA12345678'],
    ],
];
$outputs = ['gb-passport.json' => $gb, 'us-passport.json' => array_values($us)];
$roSource = json_decode(file_get_contents(dirname(__DIR__).'/RO/Passport/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
$outputs['ro-passport.json'] = [];
foreach ($roSource['cases'] as $case) {
    if ($case['reason'] === 'input_too_large') {
        continue;
    }
    $outputs['ro-passport.json'][] = [
        'input' => $case['input'],
        'valid' => $case['valid'],
        'reason' => $case['reason'],
        'note' => $case['source'].'; independent FORMAT_ONLY expectation, not an issued-holder or external-oracle verdict.',
    ];
}
foreach ($national as $name => $groups) {
    $outputs[$name] = [];
    foreach ($groups as $reason => $inputs) {
        foreach ($inputs as $input) {
            $outputs[$name][] = [
                'input' => $input,
                'valid' => $reason === 'valid',
                'reason' => $reason === 'valid' ? null : $reason,
                'note' => 'Published passport example or constructed boundary for this country. No holder, allocation or external-oracle verdict.',
            ];
        }
    }
}

// Independent country expectations were authored before their native validators.
// The supplementary PL official model example was added independently afterward.
foreach (['BR', 'JP', 'FR', 'IT', 'NL', 'IE', 'PL', 'BE', 'ES', 'FI', 'PT', 'LT', 'CY', 'EE', 'SE', 'DK', 'GR', 'AT', 'HU', 'LU', 'SI', 'BG', 'HR', 'CZ', 'SK', 'LV', 'MD', 'UA', 'RS', 'NO', 'CH', 'LI', 'AL', 'BA', 'ME', 'BY', 'RU', 'TR', 'GE', 'AD', 'SM', 'AM', 'AZ', 'KZ', 'UZ', 'IN', 'CN', 'MX', 'KR', 'PH', 'PK', 'NG', 'AR', 'VN', 'ZA', 'CO', 'MY', 'TH', 'SG', 'NZ', 'TW', 'CL', 'IR', 'PE', 'QA'] as $country) {
    $source = json_decode(file_get_contents(dirname(__DIR__).'/'.$country.'/Passport/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $name = strtolower($country).'-passport.json';
    $outputs[$name] = [];
    foreach ($source['cases'] as $case) {
        if ($case['reason'] === 'input_too_large') {
            continue;
        }
        $outputs[$name][] = [
            'input' => $case['input'],
            'valid' => $case['valid'],
            'reason' => $case['reason'],
            'note' => 'Synthetic or published '.$country.' passport example or lexical boundary. No holder, allocation or external-oracle verdict.',
        ];
    }
}

foreach ($outputs as $name => $rows) {
    $json = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    $file = __DIR__.'/fixtures/'.$name;
    if (in_array('--check', $argv, true)) {
        if (! is_file($file) || file_get_contents($file) !== $json) {
            throw new RuntimeException('Passport fixture artifact drift: '.$name);
        }
    } elseif (file_put_contents($file, $json) !== strlen($json)) {
        throw new RuntimeException('Unable to write the passport fixture artifact: '.$name);
    }
    echo $name.': '.count($rows).' source-adjudicated rows'.(in_array('--check', $argv, true) ? ' verified' : ' written').".\n";
}
