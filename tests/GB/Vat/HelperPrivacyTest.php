<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GB\Internal\VatChecksum;

it('protects GB checksum helper input parts even when helper preconditions are violated', function (): void {
    expect(class_exists(VatChecksum::class))->toBeTrue();
    foreach (['isValid', 'calculate'] as $method) {
        expect((new ReflectionMethod(VatChecksum::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    $before = ini_set('zend.exception_ignore_args', '0');
    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    try {
        VatChecksum::isValid('CONTROL');
        test()->fail('A direct helper misuse must expose a checked failing trace.');
    } catch (ErrorException $exception) {
        $frames = 0;
        foreach ($exception->getTrace() as $frame) {
            if (str_starts_with($frame['class'] ?? '', 'Stdnum\\') && isset($frame['args'][0])) {
                $frames++;
                expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        }
        expect($frames)->toBeGreaterThan(0);
    } finally {
        restore_error_handler();
        ini_set('zend.exception_ignore_args', $before);
    }
});
