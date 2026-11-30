<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\IR\InvalidPostcodeException;
use Stdnum\IR\Postcode;
use Stdnum\Postal\PostalFormat;

it('preserves the Iranian postcode and its supported presentation', function (): void {
    // Published examples and synthetic boundaries are identified in Iranian postcode.
    expect(class_exists(Postcode::class))->toBeTrue();
    $code = Postcode::parse('1631713911');
    expect($code->value())->toBe('1631713911')
        ->and($code->compact())->toBe('1631713911')
        ->and($code->format())->toBe('1631713911')
        ->and($code->format(PostalFormat::Separated))->toBe('1631713911')
        ->and($code->format(PostalFormat::Masked))->toBe('**********')
        ->and((string) $code)->toBe('1631713911')
        ->and($code->jsonSerialize())->toBe('1631713911');
    foreach (['1619614153', '1897634675', '0000000123', '9999999999'] as $value) {
        expect(Postcode::check($value))->toBeNull();
    }
    // The university publishes the same postcode on its Persian and English contact pages.
    expect(Postcode::parse('۱۸۱۵۱۶۳۱۱۱')->compact())->toBe('1815163111')
        ->and(Postcode::parse('۰۱۲۳۴۵۶۷۸۹')->compact())->toBe('0123456789');
    expect(Postcode::corroboration())->toBe([]);
});

it('reports typed Iranian postcode rejection boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['16-31713911', '163171391A', '71515-393', '1۶۳۱۷۱۳۹۱۱', '٠١٢٣٤٥٦٧٨٩', '', '1631713911 ', '１２３４', "1631713911\n"]],
        [GenericInvalidReason::InvalidLength, ['163171391', '16317139110', '16317', '۱۲۳۴۵۶۷۸۹']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $inputs]) {
        foreach ($inputs as $input) {
            expect(Postcode::check($input))->toBe($reason)
                ->and(Postcode::tryParse($input))->toBeNull()
                ->and(Postcode::isValid($input))->toBeFalse();
            expect(fn () => Postcode::parse($input))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('reproduces the independently calculated Iranian postcode Faker anchors', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '1631712664', 42 => '1631716011', -42 => '1631710886', 14056 => '1631710000', 1951 => '1631719999'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->value())->toBe($expected);
    }
});
