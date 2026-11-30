<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\US\Internal\RtnChecksum;

it('pins every independently computed routing control through the internal construction boundary', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($fixture['controls'] as $raw) {
        expect(RtnChecksum::checkDigit(substr($raw, 0, 8)))->toBe((int) $raw[8]);
    }
});

it('refuses malformed routing construction bodies before weighted arithmetic', function (): void {
    foreach (['', '0', '1234567', '123456789', '0764A125', '0764 125', '０7640125', "0764012\0", "07640125\n"] as $body) {
        expect(fn (): int => RtnChecksum::checkDigit($body))->toThrow(InvalidArgumentException::class);
    }
    expect((new ReflectionMethod(RtnChecksum::class, 'checkDigit'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
});
