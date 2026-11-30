<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Internal\Gs1KeyChecksum;

require_once __DIR__.'/TestSupport.php';

it('qualifies both GS1 key checksum parities with independent wholecode sums', function (): void {
    expect(class_exists(Gs1KeyChecksum::class))->toBeTrue();
    foreach ([13, 18] as $width) {
        $case = gs1KeyNativeFixture($width)['case'];
        foreach (array_merge($case['controls'], $case['positional']) as $row) {
            $value = $row['value'];
            expect(gs1KeyIndependentSum($value) % 10)->toBe(0)
                ->and(Gs1KeyChecksum::checkDigit(substr($value, 0, -1)))->toBe((int) substr($value, -1))
                ->and(Gs1KeyChecksum::isValid($value))->toBeTrue()
                ->and(Gs1KeyChecksum::isValid(substr($value, 0, -1).(((int) substr($value, -1) + 1) % 10)))->toBeFalse();
        }
    }
});

it('refuses malformed or other GS1 widths outside this key checksum helper domain', function (): void {
    expect(class_exists(Gs1KeyChecksum::class))->toBeTrue();
    foreach (['', '0', str_repeat('0', 11), str_repeat('0', 13), str_repeat('0', 16), str_repeat('0', 18), str_repeat('0', 11).'A', str_repeat('0', 16).'A', ' '.str_repeat('0', 12), str_repeat('0', 11).'０', str_repeat('0', 16).'٠'] as $body) {
        expect(fn () => Gs1KeyChecksum::checkDigit($body))->toThrow(InvalidArgumentException::class);
    }
    foreach (['', '0', str_repeat('0', 12), str_repeat('0', 14), str_repeat('0', 17), str_repeat('0', 19), str_repeat('0', 12).'A', str_repeat('0', 17).'A', str_repeat('0', 12).'０', str_repeat('0', 17).'٠'] as $value) {
        expect(Gs1KeyChecksum::isValid($value))->toBeFalse();
    }
});

it('protects GS1 key arithmetic arguments in actual wrongtype traces', function (string $method): void {
    expect(class_exists(Gs1KeyChecksum::class))->toBeTrue();
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-gs1-key-943729';
    try {
        try {
            Gs1KeyChecksum::$method([$marker]);
            test()->fail('Wrong GS1 arithmetic argument must throw.');
        } catch (TypeError $error) {
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Gs1KeyChecksum::class));
            expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class)
                ->and((string) $error)->not->toContain($marker);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
})->with(['checkDigit', 'isValid']);
