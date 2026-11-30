<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AU\Internal\TfnChecksum;
use Stdnum\Tests\AU\Tfn\TestVectors;

it('agrees with each independently frozen decimal control in the private TFN arithmetic helper', function (string $value, int $body, int $control, int $full): void {
    expect(TfnChecksum::checkDigit(substr($value, 0, 8)))->toBe($control)->and(TfnChecksum::passes($value))->toBeTrue()
        ->and(TestVectors::fullSum($value))->toBe($full)->and(TestVectors::fullSum(substr($value, 0, 8)))->toBe($body);
})->with(TestVectors::CHECKSUM);

it('keeps an unusable ten control outside decimal text and checks eight digits without padding', function (): void {
    expect(TfnChecksum::checkDigit('10000001'))->toBeNull()->and(TfnChecksum::passes('100000010'))->toBeFalse()
        ->and(TfnChecksum::passes('12345679'))->toBeTrue()->and(TfnChecksum::passes('012345679'))->toBeFalse();
});

it('protects direct checksum-helper TypeError arguments', function (): void {
    $before = ini_set('zend.exception_ignore_args', '0');
    try {
        foreach (['passes', 'checkDigit'] as $method) {
            expect((new ReflectionMethod(TfnChecksum::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                TfnChecksum::$method(['123456782']);
                test()->fail('A wrongly typed arithmetic helper input must raise TypeError.');
            } catch (TypeError $exception) {
                $found = false;
                foreach ($exception->getTrace() as $frame) {
                    if (($frame['class'] ?? '') === TfnChecksum::class) {
                        $found = true;
                        expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
                expect($found)->toBeTrue()->and($exception->getMessage())->not->toContain('123456782');
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $before);
    }
});
