<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\TravelDocument\Td3\TestData;
use Stdnum\TravelDocument\Td3;
use Stdnum\TravelDocument\Td3\InvalidTd3Exception;
use Stdnum\TravelDocument\Td3\InvalidTd3Reason;
use Stdnum\TravelDocument\Td3\MrzDate;

it('keeps default JSON string debugging export and serialization surfaces free of MRZ data', function (): void {
    $mrz = Td3::parse(TestData::UPPER, TestData::LOWER);
    $objects = [$mrz, clone $mrz, $mrz->getBirthDate(), $mrz->getExpiryDate(), new MrzDate('74<<<<')];
    foreach ($objects as $object) {
        expect($object)->not->toBeInstanceOf(Stringable::class)->and($object)->not->toBeInstanceOf(JsonSerializable::class)
            ->and(get_object_vars($object))->toBeEmpty()->and(json_encode($object, JSON_THROW_ON_ERROR))->toBe('{}');
        ob_start();
        var_dump($object);
        $dump = ob_get_clean();
        expect($dump)->toContain('[REDACTED]');
        foreach ([$dump, print_r($object, true), var_export($object, true)] as $rendered) {
            foreach (['ERIKSSON', 'ANNA', 'MARIA', 'L898902C3', 'ZE184226B', '740812', '340415', '74<<<<', TestData::UPPER, TestData::LOWER] as $sensitive) {
                expect($rendered)->not->toContain($sensitive);
            }
        }
        try {
            $string = (string) $object;
            test()->fail('A sensitive MRZ object must not convert to a raw string.');
        } catch (Error $exception) {
            expect($exception->getMessage())->not->toContain('ERIKSSON')->and($exception->getMessage())->not->toContain('740812');
        }
        try {
            serialize($object);
            test()->fail('Sensitive MRZ objects must refuse native serialization.');
        } catch (LogicException $exception) {
            expect($exception->getMessage())->not->toContain('ERIKSSON')->and($exception->getMessage())->not->toContain('740812');
        }
    }
    // Explicit access is the only way to reveal the source representations.
    expect($mrz->rawLines())->toBe([TestData::UPPER, TestData::LOWER])
        ->and($mrz->getBirthDate()->value())->toBe('740812');
});

it('refuses unserialization including forged object payloads without exposing them', function (): void {
    foreach ([Td3::class, MrzDate::class] as $class) {
        $marker = 'private-passport-payload-190465';
        $payload = 'O:'.strlen($class).':"'.$class.'":1:{s:6:"secret";s:'.strlen($marker).':"'.$marker.'";}';
        try {
            unserialize($payload, ['allowed_classes' => [$class]]);
            test()->fail('Sensitive MRZ objects must not be constructed by unserialization.');
        } catch (LogicException $exception) {
            expect((string) $exception)->not->toContain($marker);
        }
    }
});

it('redacts both typed input parameters even when exception trace arguments are enabled', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-passport-input-190465';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            $reflection = new ReflectionMethod(Td3::class, $method);
            expect($reflection->getParameters())->toHaveCount(2);
            foreach ($reflection->getParameters() as $parameter) {
                expect($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            }
            foreach ([[[$marker], TestData::LOWER], [TestData::UPPER, [$marker]]] as [$upper, $lower]) {
                try {
                    $method === '__construct' ? new Td3($upper, $lower) : Td3::$method($upper, $lower);
                    test()->fail('An MRZ line must remain a typed string.');
                } catch (TypeError $exception) {
                    expect((string) $exception)->not->toContain($marker)->and($exception->getTraceAsString())->not->toContain('ERIKSSON');
                    $frames = array_values(array_filter($exception->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Td3::class));
                    expect($frames)->not->toBeEmpty();
                    foreach ($frames as $frame) {
                        expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class)
                            ->and($frame['args'][1])->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
            }
        }
        expect((new ReflectionMethod(MrzDate::class, '__construct'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        try {
            new MrzDate([$marker]);
            test()->fail('An MRZ date must remain a typed string.');
        } catch (TypeError $exception) {
            expect((string) $exception)->not->toContain($marker);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});

it('never stores rejected line input in exceptions and keeps their default surfaces safe', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    try {
        foreach ([[TestData::UPPER, substr_replace(TestData::LOWER, '7', 43, 1)], [TestData::UPPER, 'private-passport-rejected-190465']] as [$upper, $lower]) {
            try {
                Td3::parse($upper, $lower);
                test()->fail('Invalid MRZ inputs must be rejected.');
            } catch (InvalidTd3Exception $exception) {
                expect($exception->reason)->toBeInstanceOf(InvalidTd3Reason::class)
                    ->and(array_keys(get_object_vars($exception)))->toBe(['reason'])->and($exception->getPrevious())->toBeNull()
                    ->and($exception->getMessage())->not->toBeEmpty();
                ob_start();
                var_dump($exception);
                $dump = ob_get_clean();
                try {
                    $serialized = serialize($exception);
                } catch (Exception $refused) {
                    // PHP refuses to serialize SensitiveParameterValue trace
                    // arguments. Refusal is safe; raw serialization is not.
                    $serialized = $refused->getMessage();
                }
                foreach ([(string) $exception, $exception->getMessage(), $exception->getTraceAsString(), json_encode($exception, JSON_THROW_ON_ERROR), print_r($exception, true), var_export($exception, true), $serialized, $dump] as $rendered) {
                    foreach (['ERIKSSON', 'L898902C3', 'ZE184226B', 'private-passport-rejected-190465', $upper, $lower] as $sensitive) {
                        expect($rendered)->not->toContain($sensitive);
                    }
                }
            }
        }
        try {
            new MrzDate('private-birth-input-190465');
            test()->fail('Invalid date input must be rejected.');
        } catch (InvalidArgumentException $exception) {
            expect($exception->getMessage())->not->toBeEmpty()
                ->and((string) $exception)->not->toContain('private-birth-input-190465')
                ->and(print_r($exception, true))->not->toContain('private-birth-input-190465')
                ->and(var_export($exception, true))->not->toContain('private-birth-input-190465');
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
