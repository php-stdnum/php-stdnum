<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Iso7064Mod97_10;

it('validates numbers whose ISO 7064 Mod 97,10 remainder is 1', function (string $number): void {
    expect(Iso7064Mod97_10::isValid($number))->toBeTrue();
})->with([
    // Constructed: a payload plus its two check digits, computed independently of
    // this library (98 - (payload * 100 mod 97)).
    'constructed 9999225635706935696290' => ['9999225635706935696290'],
    'constructed, leading zero 04309805905877750299951' => ['04309805905877750299951'],
]);

it('rejects numbers whose remainder is not 1', function (string $number): void {
    expect(Iso7064Mod97_10::isValid($number))->toBeFalse();
})->with([
    '9999225635706935696291' => ['9999225635706935696291'],
    '04309805905877750299952' => ['04309805905877750299952'],
]);

it('rejects empty and non-base-36 input', function (): void {
    expect(Iso7064Mod97_10::isValid(''))->toBeFalse()
        ->and(Iso7064Mod97_10::isValid('12-34'))->toBeFalse()
        ->and(Iso7064Mod97_10::isValid('12 34'))->toBeFalse();
});

it('rejects the ASCII bytes immediately outside each decimal and letter range', function (string $byte): void {
    expect(Iso7064Mod97_10::checkDigits($byte))->toBe('');
})->with(['/', ':', '@', '[', '`', '{']);

it('computes the two check digits that complete a payload', function (string $payload, string $check): void {
    expect(Iso7064Mod97_10::checkDigits($payload))->toBe($check);
})->with([
    '99992256357069356962 -> 90' => ['99992256357069356962', '90'],
    '1746579702613481 -> 31' => ['1746579702613481', '31'],
    '69821908698654724877456800 -> 35' => ['69821908698654724877456800', '35'],
]);

it('round-trips: a payload plus its two check digits validates', function (string $payload): void {
    $full = $payload.Iso7064Mod97_10::checkDigits($payload);

    expect(Iso7064Mod97_10::isValid($full))->toBeTrue();
})->with([
    ['99992256357069356962'],
    ['1746579702613481'],
]);

it('handles base-36 letters (case-insensitive), as the Dutch VAT number needs', function (): void {
    // The post-2020 NL btw-id checks Mod 97,10 over "NL" + the number; the
    // government-published example NL000099998B57 has remainder 1.
    expect(Iso7064Mod97_10::isValid('NL000099998B57'))->toBeTrue()
        ->and(Iso7064Mod97_10::isValid('nl000099998b57'))->toBeTrue()   // case-insensitive base 36
        ->and(Iso7064Mod97_10::isValid('NL123456789B90'))->toBeFalse();
});

it('emits the canonical 98 - remainder at both wrap seams', function (string $payload, string $expected): void {
    // ISO/IEC 7064 MOD 97-10, as reproduced under ANSI/ISO permission in
    // 12 CFR Part 1003 Appendix C: append "00", take modulo 97, and subtract the
    // result from 98. It does NOT reduce that difference modulo 97.
    //
    // `(98 - remainder) % 97` collapses exactly two of the 97 remainder classes:
    // remainder 0 -> 98 becomes 01, remainder 1 -> 97 becomes 00. Both collapsed
    // forms still satisfy whole-number congruence, which is why a
    // generate-then-validate round trip ratifies them and cannot catch this.
    expect(Iso7064Mod97_10::checkDigits($payload))->toBe($expected);
})->with([
    'remainder 0 yields 98' => ['0', '98'],
    'remainder 1 yields 97' => ['65', '97'],
]);

it('accepts its own canonical check digits at the seams', function (string $payload): void {
    expect(Iso7064Mod97_10::isValid($payload.Iso7064Mod97_10::checkDigits($payload)))->toBeTrue();
})->with(['0', '65', '1', '12345', 'ABC']);

it('validates the congruent alternative of each canonical seam check (01/00/99) and rejects a non-congruent one', function (): void {
    // Validation is remainder 1, so at the seams the congruent alternatives of a
    // canonical 98 / 97 / 02 all validate; generation canonicality and validity are
    // separate questions.
    foreach ([['98', '01'], ['97', '00'], ['02', '99']] as [$canonical, $congruent]) {
        $payload = null;
        for ($n = 0; $n < 10000 && $payload === null; $n++) {
            if (Iso7064Mod97_10::checkDigits(sprintf('%06d', $n)) === $canonical) {
                $payload = sprintf('%06d', $n);
            }
        }
        expect($payload)->not->toBeNull("no six-digit payload below 10000 has canonical check digits {$canonical}");

        $wrong = sprintf('%02d', ((int) $canonical + 1) % 100);
        expect(Iso7064Mod97_10::isValid($payload.$canonical))->toBeTrue()
            ->and(Iso7064Mod97_10::isValid($payload.$congruent))->toBeTrue("{$payload}{$congruent} is congruent to the canonical {$canonical} and must validate")
            ->and(Iso7064Mod97_10::isValid($payload.$wrong))->toBeFalse("{$payload}{$wrong} is not congruent and must not validate");
    }
});

it('misses a digit-to-letter substitution (decimal letter expansion) but catches every same-class single substitution', function (): void {
    // A letter expands to two decimal digits and a digit to one, so a substitution
    // across classes changes the expanded width and can go undetected.
    expect(Iso7064Mod97_10::checkDigits('A000000Z'))->toBe('85')
        ->and(Iso7064Mod97_10::checkDigits('A0L0000Z'))->toBe('85')
        ->and(Iso7064Mod97_10::isValid('A000000Z85'))->toBeTrue()
        ->and(Iso7064Mod97_10::isValid('A0L0000Z85'))->toBeTrue();

    $payload = 'A000000Z';
    $missed = [];
    for ($i = 0; $i < strlen($payload); $i++) {
        $class = ctype_digit($payload[$i]) ? '0123456789' : 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        foreach (str_split($class) as $replacement) {
            $mutated = substr_replace($payload, $replacement, $i, 1);
            if ($mutated !== $payload && Iso7064Mod97_10::isValid($mutated.'85')) {
                $missed[] = $mutated;
            }
        }
    }
    expect($missed)->toBe([]);
});
