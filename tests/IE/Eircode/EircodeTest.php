<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\IE\Eircode;
use Stdnum\IE\InvalidEircodeException;
use Stdnum\InputRejection;
use Stdnum\InvalidNumberException;
use Stdnum\Postal\PostalFormat;

// Eircode's published examples A65 F4E2 and T37 F8HK plus synthetic spelling
// and exceptional-key cases (ECAD guide §1.6, operator FAQ, Irish Eircode).
it('preserves the Eircode routing key and unique identifier', function (string $input, string $raw, string $printed): void {
    expect(class_exists(Eircode::class))->toBeTrue();
    expect(Eircode::check($input))->toBeNull();
    $value = Eircode::parse($input);
    expect($value->value())->toBe($raw)
        ->and($value->compact())->toBe($raw)
        ->and((string) $value)->toBe($raw)
        ->and($value->jsonSerialize())->toBe($raw)
        ->and($value->format())->toBe($raw)
        ->and($value->format(PostalFormat::Separated))->toBe($printed)
        ->and($value->format(PostalFormat::Masked))->toBe('*******');
})->with([
    ['A65 F4E2', 'A65F4E2', 'A65 F4E2'],
    ['t37f8hk', 'T37F8HK', 'T37 F8HK'],
    ['d6w AP9Y', 'D6WAP9Y', 'D6W AP9Y'],
    ['DoO oo0O', 'D000000', 'D00 0000'],
]);

it('enforces the Eircode positional alphabet including the one exceptional district', function (): void {
    expect(class_exists(Eircode::class))->toBeTrue();
    foreach (range('A', 'Z') as $letter) {
        $allowed = str_contains('ACDEFHKNPRTVWXY', $letter);
        expect(Eircode::isValid($letter.'01 0000'))->toBe($allowed)
            ->and(Eircode::isValid('A'.$letter.'1 0000'))->toBe($letter === 'O')
            ->and(Eircode::isValid('A6'.$letter.' 0000'))->toBe($letter === 'O')
            ->and(Eircode::isValid('D6'.$letter.' 0000'))->toBe(in_array($letter, ['O', 'W'], true));
        for ($i = 0; $i < 4; $i++) {
            $unique = substr_replace('0000', $letter, $i, 1);
            expect(Eircode::isValid('A65 '.$unique))->toBe($allowed || $letter === 'O');
        }
    }
    foreach (['D5W 0ABC', 'D5W 1234', 'D7W 1234', 'A6W 1234', 'O01 0000', '123 1234', 'A65  1234', ' A651234', 'A65-1234', "A65\t1234", "A651234\n", 'Ａ65 1234', '', '123 123'] as $bad) {
        expect(Eircode::check($bad))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(fn () => Eircode::parse($bad))->toThrow(InvalidEircodeException::class);
    }
    foreach (['A', 'A65123', 'A6512345'] as $bad) {
        expect(Eircode::check($bad))->toBe(GenericInvalidReason::InvalidLength);
    }
    expect(Eircode::check(str_repeat('A', 129)))->toBe(InputRejection::TooLarge);
});

it('generates the documented Eircode subset with four independent suffix draws', function (): void {
    expect(class_exists(Eircode::class))->toBeTrue();
    foreach ([0 => 'A656053', 42 => 'A65HCVK', -42 => 'A65255W', 362 => 'A65YEAA'] as $seed => $expected) {
        expect(fn () => Eircode::fake(seed: $seed))->not->toThrow(InvalidNumberException::class);
        expect(Eircode::fake(seed: $seed)->value())->toBe($expected)
            ->and(Eircode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->value())->toBe($expected)
            ->and(Eircode::fake(seed: $seed + 4294967296)->value())->toBe($expected);
    }
});
