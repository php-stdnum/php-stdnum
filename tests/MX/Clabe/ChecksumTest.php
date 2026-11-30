<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\MX\Internal\ClabeChecksum;

beforeEach(function (): void {
    expect(class_exists(ClabeChecksum::class))->toBeTrue();
});

it('reproduces all independently enumerated CLABE controls at construction boundary', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach (array_merge($fixture['controls'], $fixture['positional'], ['002180032240946700']) as $raw) {
        expect(ClabeChecksum::checkDigit(substr($raw, 0, 17)))->toBe((int) $raw[17]);
    }
});

it('refuses malformed CLABE construction bodies before weighted arithmetic', function (): void {
    foreach (['', '0', '0021800322409467', '002180032240946700', '0021800322409467A', '0021800322409467 ', '０0218003224094670', "0021800322409467\0", "00218003224094670\n", str_repeat('0', 129)] as $body) {
        expect(fn (): int => ClabeChecksum::checkDigit($body))->toThrow(InvalidArgumentException::class);
    }
    expect((new ReflectionMethod(ClabeChecksum::class, 'checkDigit'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
});
