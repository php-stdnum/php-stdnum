<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\US\InvalidPassportException;
use Stdnum\US\Passport;
use Stdnum\US\PassportFormat;

it('masks passport diagnostics and round-trips native objects', function (): void {
    foreach (['E00007734', '123456789', 'B9876543'] as $raw) {
        $number = Passport::parse($raw);
        expect(get_object_vars($number))->toBeEmpty()->and($number->format())->toBe($number->compact())
            ->and($number->format(PassportFormat::Raw))->toBe($raw);
        ob_start();
        var_dump($number);
        $dump = ob_get_clean();
        foreach ([print_r($number, true), var_export($number, true), $dump] as $rendered) {
            expect($rendered)->not->toContain($raw);
        }
        expect(unserialize(serialize($number))->compact())->toBe($number->compact());
    }
    $class = Passport::class;
    try {
        unserialize('O:'.strlen($class).':"'.$class.'":0:{}', ['allowed_classes' => [$class]]);
        test()->fail('A sensitive passport must not bypass validation through unserialization.');
    } catch (LogicException $exception) {
        expect($exception->getMessage())->not->toBeEmpty();
    }
});

it('redacts rejected national passport input from exception fields messages and default object views', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    try {
        foreach (['invalid-passport-input-914061', 'a12345678', str_repeat('E', 129)] as $raw) {
            try {
                Passport::parse($raw);
                test()->fail('Invalid supplied passport text must fail.');
            } catch (InvalidPassportException $exception) {
                expect($exception->value)->toBe('[redacted]')->and($exception->getMessage())->not->toBeEmpty()
                    ->and($exception->getPrevious())->toBeNull();
                ob_start();
                var_dump($exception);
                $dump = ob_get_clean();
                foreach ([(string) $exception, json_encode($exception, JSON_THROW_ON_ERROR), print_r($exception, true), var_export($exception, true), $dump] as $rendered) {
                    expect($rendered)->not->toContain($raw);
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});

it('marks every passport input parameter sensitive including wrong type failures', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-passport-wrong-type-914061';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check', 'format', 'fake'] as $method) {
            foreach ((new ReflectionMethod(Passport::class, $method))->getParameters() as $parameter) {
                expect($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            }
        }
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            try {
                $method === '__construct' ? new Passport([$marker]) : Passport::$method([$marker]);
                test()->fail('Passport input must remain a typed string.');
            } catch (TypeError $exception) {
                expect((string) $exception)->not->toContain($marker);
                $frames = array_values(array_filter($exception->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Passport::class));
                expect($frames)->not->toBeEmpty();
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            Passport::parse('E00007734')->format([$marker]);
            test()->fail('Passport format must remain an enum.');
        } catch (TypeError $exception) {
            expect((string) $exception)->not->toContain($marker);
        }
        foreach (['seed', 'now'] as $parameter) {
            try {
                Passport::fake(...[$parameter => [$marker]]);
                test()->fail('Passport Faker arguments must retain their declared types.');
            } catch (TypeError $exception) {
                expect((string) $exception)->not->toContain($marker);
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
