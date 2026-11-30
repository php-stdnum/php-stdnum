<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\IN\Ifsc;
use Stdnum\IN\IfscFormat;
use Stdnum\IN\InvalidIfscException;
use Stdnum\InputRejection;
use Stdnum\Support\InputBound;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

it('preserves all eleven IFSC positions including alphabetic branch identifiers', function (): void {
    // RBI's technical committee illustrates RBIS 0 AHPA01. Bank of Baroda prints its Udaipur branch in its payment instructions.
    foreach (['RBIS0AHPA01', 'BARB0UDAIPU', 'AZZA0000000', 'ZZZZ0Z9A0AZ'] as $canonical) {
        $number = Outcome::of(fn () => Ifsc::parse(strtolower($canonical)));
        expect($number)->toBeInstanceOf(Ifsc::class);
        expect(Outcome::of(fn () => $number->value()))->toBe($canonical)->and($number->compact())->toBe($canonical)
            ->and($number->format())->toBe($canonical)->and($number->format(IfscFormat::Masked))->toBe('***********')
            ->and((string) $number)->toBe($canonical)->and(json_decode(json_encode($number), true))->toBe($canonical)
            ->and(Ifsc::check($canonical))->toBeNull()->and(Ifsc::isValid($canonical))->toBeTrue();
    }
    expect(Ifsc::corroboration())->toBe([]);
});

it('enforces the IFSC bank alphabet and fifth zero independently of branch spelling', function (): void {
    foreach (['1BCD0AB0001', 'A2CD0AB0001', 'AB3D0AB0001', 'ABC40AB0001', 'ABCD1AB0001', 'ABCDOAB0001',
        'ABCD0-00001', 'ÄBCD0A00001', 'ABCD0ABC０01', 'ABCD0ABC 01', 'ABCD00000_1', "ABCD0A00001\n", "ABCD0A0000\0", '', '1234-'] as $input) {
        expect(Ifsc::check($input))->toBe(GenericInvalidReason::InvalidFormat)->and(Ifsc::tryParse($input))->toBeNull()
            ->and(Ifsc::isValid($input))->toBeFalse()->and(fn () => new Ifsc($input))->toThrow(InvalidIfscException::class);
    }
    foreach (['ABCD0AB001', 'ABCD0AB00001', str_repeat('A', InputBound::MAX_INPUT_LENGTH)] as $input) {
        expect(Ifsc::check($input))->toBe(GenericInvalidReason::InvalidLength);
    }
    expect(Ifsc::check(str_repeat('A', InputBound::MAX_INPUT_LENGTH + 1)))->toBe(InputRejection::TooLarge);
});

it('reproduces independent IFSC Faker draws and stays in the lexical routing domain', function (): void {
    // Integer mulberry32 reference in tests/Global/Iban/build-fixtures.py. Draw four A–Z, then six 0–9/A–Z.
    foreach ([0 => 'GAFD0GJMNGK', 42 => 'PLWR06I9MVH', -42 => 'CGFX0DGR5LX', 362 => 'ZOLK02ORA3Q'] as $seed => $expected) {
        expect(Outcome::of(fn () => Ifsc::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact()))->toBe($expected)
            ->and(Outcome::of(fn () => Ifsc::fake(seed: $seed + 4294967296)->compact()))->toBe($expected);
    }
    $hash = hash_init('sha256');
    foreach (range(0, 2047) as $seed) {
        $raw = Outcome::of(fn () => Ifsc::fake(seed: $seed)->compact());
        expect($raw)->toMatch('/\A[A-Z]{4}0[0-9A-Z]{6}\z/');
        hash_update($hash, $raw."\n");
    }
    expect(hash_final($hash))->toBe('e3f6c454437e4042d70e79e3fe872001635917e1bbb0177177da4b5d61a9c143');
});
