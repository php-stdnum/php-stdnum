<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

it('redacts actual incorrectly typed ISAN helper selector arguments in TypeError traces', function (string $class, string $method): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'audiovisual-selector-input-983721';
    try {
        $caught = null;
        try {
            $class::$method('B159D8FA01240000K', $marker);
        } catch (TypeError $error) {
            $caught = $error;
        }
        expect($caught)->toBeInstanceOf(TypeError::class);
        $frames = array_values(array_filter($caught->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === $class && ($frame['function'] ?? '') === $method));
        expect($frames)->toHaveCount(1)->and($frames[0]['args'][1])->toBeInstanceOf(SensitiveParameterValue::class)
            ->and((string) $caught)->not->toContain($marker);
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
})->with([
    'normalization version selector' => [Stdnum\Global\Internal\IsanStructure::class, 'normalize'],
    'checksum version selector' => [Stdnum\Global\Internal\IsanChecksum::class, 'isValid'],
]);
