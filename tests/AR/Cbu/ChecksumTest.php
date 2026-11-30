<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AR\Internal\CbuChecksum;

beforeEach(function (): void {
    expect(class_exists(CbuChecksum::class))->toBeTrue();
});

it('reproduces independent CBU controls for each fixed width body', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_merge($fixture['controls'], $fixture['positions'], $fixture['edges'], ['0110138202011100377664']);
    foreach ($rows as $raw) {
        expect(CbuChecksum::checkDigit(substr($raw, 0, 7)))->toBe((int) $raw[7])
            ->and(CbuChecksum::checkDigit(substr($raw, 8, 13)))->toBe((int) $raw[21]);
    }
    expect(CbuChecksum::checkDigit('0205134291005'))->toBe(6);
});

it('refuses malformed CBU construction bodies before arithmetic', function (): void {
    foreach (['', '0', '123456', '12345678', '123456789012', '12345678901234',
        '０110138', '٠110138', '011013A', '011013 ', "011013\0", "0110138\n",
        '020111003776A', '020111003776 ', "020111003776\0", "0201110037766\n", str_repeat('0', 129),
    ] as $body) {
        expect(fn (): int => CbuChecksum::checkDigit($body))->toThrow(InvalidArgumentException::class);
    }
    expect((new ReflectionMethod(CbuChecksum::class, 'checkDigit'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
});
