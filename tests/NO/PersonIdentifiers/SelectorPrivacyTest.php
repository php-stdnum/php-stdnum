<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\NO\DNummer;
use Stdnum\NO\Fodselsnummer;
use Stdnum\NO\Internal\PersonalNumberChecksum;
use Stdnum\NO\Internal\PersonalNumberComponents;
use Stdnum\NO\Internal\PersonalNumberFaker;
use Stdnum\Support\Random;

$wrongOptionCalls = [];
foreach ([Fodselsnummer::class => '01010000110', DNummer::class => '41010000023'] as $class => $value) {
    $wrongOptionCalls[$class.'-constructor-policy'] = [static fn ($wrong) => new $class($value, $wrong)];
    foreach (['parse', 'tryParse', 'isValid', 'check'] as $method) {
        $wrongOptionCalls[$class.'-'.$method.'-policy'] = [static fn ($wrong) => $class::$method($value, $wrong)];
    }
    $wrongOptionCalls[$class.'-native-format'] = [static fn ($wrong) => $class::parse($value)->format($wrong)];
    $wrongOptionCalls[$class.'-Faker-seed'] = [static fn ($wrong) => $class::fake(seed: $wrong)];
    $wrongOptionCalls[$class.'-Faker-now'] = [static fn ($wrong) => $class::fake(seed: 42, now: $wrong)];
}
$wrongOptionCalls['internal-first-control-policy'] = [static fn ($wrong) => PersonalNumberChecksum::firstControls('010100001', $wrong)];
$wrongOptionCalls['internal-checksum-policy'] = [static fn ($wrong) => PersonalNumberChecksum::isValid('01010000110', $wrong)];
$wrongOptionCalls['internal-component-marker'] = [static fn ($wrong) => PersonalNumberComponents::isValid('01010000110', $wrong)];
$wrongOptionCalls['internal-Faker-Random'] = [static fn ($wrong) => PersonalNumberFaker::build($wrong, false)];
$wrongOptionCalls['internal-Faker-marker'] = [static fn ($wrong) => PersonalNumberFaker::build(new Random(42), $wrong)];

it('redacts a personal-number object passed to every Norwegian native and helper selector when PHP throws a TypeError', function (Closure $call): void {
    $wrong = new DNummer('41010000023');
    $previousCapture = ini_set('zend.exception_ignore_args', '0');
    $previousLength = ini_set('zend.exception_string_param_max_len', '1000000');
    try {
        try {
            $call($wrong);
            test()->fail('A wrong personal-number object cannot be coerced to an option.');
        } catch (TypeError $error) {
            expect($error->getMessage())->not->toContain('41010000023');
            $protectedFrames = 0;
            foreach ($error->getTrace() as $frame) {
                if (! str_starts_with($frame['class'] ?? '', 'Stdnum\\NO\\')) {
                    continue;
                }
                foreach ($frame['args'] ?? [] as $argument) {
                    expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                    $protectedFrames++;
                }
            }
            expect($protectedFrames)->toBeGreaterThan(0);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $previousCapture);
        ini_set('zend.exception_string_param_max_len', $previousLength);
    }
})->with($wrongOptionCalls);
