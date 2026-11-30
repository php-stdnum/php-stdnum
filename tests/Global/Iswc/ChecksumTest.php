<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Internal\IswcChecksum;

it('completes ISWC weighted MOD10 with prefix contribution one and left ascending weights', function (): void {
    $rows = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($rows['controls'])->toHaveCount(10)->and($rows['positional'])->toHaveCount(36);
    foreach (array_merge(array_column($rows['controls'], 'value'), $rows['positional'], $rows['boundaries'], ['T0345246801']) as $raw) {
        expect(IswcChecksum::checkDigit(substr($raw, 1, 9)))->toBe($raw[10])
            ->and(IswcChecksum::isValid($raw))->toBeTrue();
        foreach (range(0, 9) as $digit) {
            if ((string) $digit !== $raw[10]) {
                expect(IswcChecksum::isValid(substr($raw, 0, -1).$digit))->toBeFalse();
            }
        }
    }
    // Arithmetic completion does not establish eligibility of the all-zero body.
    expect(IswcChecksum::checkDigit('000000000'))->toBe('9')
        ->and(IswcChecksum::checkDigit('000000001'))->toBe('0')
        ->and(IswcChecksum::checkDigit('034524680'))->toBe('1')
        ->and(IswcChecksum::checkDigit('345246800'))->toBe('3')
        ->and(IswcChecksum::isValid('T0345246800'))->toBeFalse();
});

it('protects all actual checksum helper TypeError arguments', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-iswc-checksum-819274';
    try {
        foreach (['checkDigit', 'isValid'] as $method) {
            expect((new ReflectionMethod(IswcChecksum::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            $error = null;
            try {
                IswcChecksum::$method([$marker]);
            } catch (TypeError $caught) {
                $error = $caught;
            }
            expect($error)->toBeInstanceOf(TypeError::class)->and((string) $error)->not->toContain($marker);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === IswcChecksum::class));
            expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
