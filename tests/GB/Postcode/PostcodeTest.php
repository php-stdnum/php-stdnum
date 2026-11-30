<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GB\InvalidPostcodeException;
use Stdnum\GB\Postcode;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('preserves the GB postal examples and their exact printed groups', function (string $display): void {
    $raw = str_replace([' ', '-'], '', $display);
    foreach ([$display, $raw, strtolower($display)] as $input) {
        $code = Postcode::parse($input);
        expect($code->value)->toBe($raw)
            ->and($code->value())->toBe($raw)
            ->and($code->compact())->toBe($raw)
            ->and((string) $code)->toBe($raw)
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe($raw)
            ->and($code->format())->toBe($raw)
            ->and($code->format(PostalFormat::Raw))->toBe($raw)
            ->and($code->format(PostalFormat::Separated))->toBe($display)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
            ->and(Postcode::isValid($input))->toBeTrue()
            ->and(Postcode::check($input))->toBeNull();
    }
})->with(['M1 1AA', 'M60 1NW', 'CR2 6XH', 'DN55 1PT', 'W1P 1BB', 'EC1A 1BB', 'GIR 0AA', 'XM4 5HQ', 'SW1P 3UX', 'SA99 1AA', 'JE2 3AA', 'IM1 1AA', 'GY1 1AA', 'BF1 0AA', 'BT1 1AA', 'W1V 1AA', 'W1X 1AA', 'AJ1 1AA', 'EC1Y 1AA', 'W1M 9LE', 'W1N 9LG', 'W1R 9WB', 'W1Y 9PF']);

it('rejects unsupported GB postal forms through every entry point', function (string $value): void {
    expect(Postcode::tryParse($value))->toBeNull()
        ->and(Postcode::isValid($value))->toBeFalse()
        ->and(Postcode::check($value))->not->toBeNull()
        ->and(fn () => Postcode::parse($value))->toThrow(InvalidPostcodeException::class);
})->with(['', 'QV1 1AA', 'V1 1AA', 'X1 1AA', 'BI1 1AA', 'BZ1 1AA', 'W2R 1AA', 'W1L 1AA', 'B1N 9LG', 'W1M 0CI', 'EC1Z 1BB', 'M1 1AC', 'M1 1IA', 'M1 1KA', 'M1 1MA', 'M1 1OA', 'M1 1VA', 'GIR 1AA', 'GIR 0AB', 'XM4 5HR', 'XM5 5HQ', 'M 1AA', 'M123 1AA', 'ASC N1ZZ', 'ASCN 1ZZ', 'BFPO 123', 'M1  1AA', "M1\t1AA", 'M 11AA', ' M1 1AA', "M1 1AA\n", 'Ｍ1 1AA']);

it('bounds raw GB postal input and preserves its synthetic seeded sequence', function (): void {
    expect(Postcode::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge);
    foreach ([5 => 'M67FR', -42 => 'M02FY', 0 => 'M20FD', 42 => 'M64XS', 99 => 'M28PS', 4294967296 => 'M20FD'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected);
    }
});

it('applies the documented UK position alphabets independently of allocation', function (): void {
    foreach (range('A', 'Z') as $letter) {
        $inward = ! str_contains('CIKMOV', $letter);
        expect(Postcode::isValid($letter.'1 1AA'))->toBe(! str_contains('QVX', $letter))
            ->and(Postcode::isValid('B'.$letter.'1 1AA'))->toBe(! str_contains('IZ', $letter))
            ->and(Postcode::isValid('B1'.$letter.' 1AA'))->toBe(str_contains('ABCDEFGHJKPSTUVWX', $letter))
            ->and(Postcode::isValid('EC1'.$letter.' 1AA'))->toBe(str_contains('ABEHMNPRVWXY', $letter))
            ->and(Postcode::isValid('M1 1'.$letter.'A'))->toBe($inward)
            ->and(Postcode::isValid('M1 1A'.$letter))->toBe($inward);
    }
});

it('distinguishes an invalid GB postal alphabet from an invalid compact width', function (): void {
    foreach (['0', '1', '9', 'a', str_repeat('0', 4), str_repeat('0', 8), str_repeat('1', 64), str_repeat('0', 64), str_repeat('7', 64)] as $input) {
        expect(Postcode::check($input))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['', ' ', '!', '-0', str_repeat('0', 5), str_repeat('0', 6), str_repeat('0', 7), '０', ' A', 'A  '] as $input) {
        expect(Postcode::check($input))->toBe(GenericInvalidReason::InvalidFormat);
    }
});
