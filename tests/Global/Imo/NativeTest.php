<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Imo;
use Stdnum\Global\ImoFormat;
use Stdnum\Global\Internal\ImoChecksum;
use Stdnum\Global\InvalidImoException;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

require_once __DIR__.'/TestSupport.php';

beforeEach(function (): void {
    expect(class_exists(Imo::class))->toBeTrue();
});

it('accepts the independent Revenue ship example with a complete immutable value contract', function (): void {
    foreach (array_merge(imoNativeFixture()['official'], imoNativeFixture()['boundaries']) as $value) {
        $number = new Imo($value);
        expect($number->value)->toBe($value)->and($number->value())->toBe($value)->and($number->compact())->toBe($value)
            ->and((string) $number)->toBe($value)->and($number->jsonSerialize())->toBe($value)
            ->and(json_encode($number))->toBe('"'.$value.'"')->and($number->format())->toBe($value)
            ->and($number->format(ImoFormat::Raw))->toBe($value)->and($number->format(ImoFormat::Masked))->toBe('*******')
            ->and($number->format(ImoFormat::Printed))->toBe('IMO '.$value)
            ->and($number->getBody())->toBe(substr($value, 0, 6))->and($number->getCheckDigit())->toBe($value[6])
            ->and(Imo::parse($value)->compact())->toBe($value)->and(Imo::tryParse($value)?->compact())->toBe($value)
            ->and(Imo::check($value))->toBeNull()->and(Imo::isValid($value))->toBeTrue();
        expect((new ReflectionClass($number))->isFinal())->toBeTrue()->and((new ReflectionClass($number))->isReadOnly())->toBeTrue();
    }
    expect(Imo::corroboration())->toBe([Corroboration::Checksum]);
});

it('adjudicates the IMO illustration using the independently published weighted arithmetic', function (): void {
    expect(7 * 7 + 6 * 6 + 5 * 5 + 4 * 4 + 3 * 3 + 2 * 2)->toBe(139)
        ->and(imoIndependentControl('765432'))->toBe(9)
        ->and(8 * 7 + 7 * 6 + 1 * 5 + 2 * 4 + 3 * 3 + 4 * 2)->toBe(128)
        ->and(imoIndependentControl('871234'))->toBe(8)
        ->and(Imo::check('IMO8712345'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and(Imo::check('8712345'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and(Imo::parse('8712348')->compact())->toBe('8712348');
});

it('covers every decimal at every body position and all ten independent controls', function (): void {
    $fixture = imoNativeFixture();
    expect(implode('', array_map(static fn (string $value): string => $value[6], $fixture['controls'])))->toBe('0123456789');
    foreach (array_merge($fixture['positions'], $fixture['controls']) as $value) {
        expect((int) $value[6])->toBe(imoIndependentControl(substr($value, 0, 6)))
            ->and(Imo::check($value))->toBeNull()->and(ImoChecksum::checkDigit(substr($value, 0, 6)))->toBe((int) $value[6])
            ->and(ImoChecksum::isValid($value))->toBeTrue();
    }
});

it('rejects every changed control and six observable body faults without claiming every substitution is detected', function (): void {
    foreach (imoNativeFixture()['controls'] as $value) {
        foreach (range(0, 9) as $digit) {
            if ((string) $digit === $value[6]) {
                continue;
            }
            $mutant = substr($value, 0, 6).$digit;
            expect(Imo::check($mutant))->toBe(GenericInvalidReason::InvalidChecksum)
                ->and(Imo::tryParse($mutant))->toBeNull()->and(Imo::isValid($mutant))->toBeFalse()
                ->and(ImoChecksum::isValid($mutant))->toBeFalse();
        }
    }
    foreach (range(0, 5) as $position) {
        $mutant = '7654329';
        $mutant[$position] = (string) ((int) $mutant[$position] + 1);
        expect(imoIndependentControl(substr($mutant, 0, 6)))->not->toBe(9)
            ->and(Imo::check($mutant))->toBe(GenericInvalidReason::InvalidChecksum);
    }
    // Weight5 has a ten-residue collision after changing a digit by2.
    expect(imoIndependentControl('767432'))->toBe(9)->and(Imo::check('7674329'))->toBeNull();
});

it('preserves significant zeros without inferring an assignment or an allocation range', function (): void {
    foreach (imoNativeFixture()['boundaries'] as $value) {
        expect(Imo::parse('IMO '.$value)->value())->toBe($value)
            ->and(Imo::parse($value)->getBody())->toBe(substr($value, 0, 6));
    }
    expect(Imo::parse('0000000')->getBody())->toBe('000000')->and(Imo::parse('0000012')->getCheckDigit())->toBe('2');
});

it('supports only the IMO prefix and explicit ASCII presentation tolerances', function (): void {
    foreach (['7654329', 'IMO7654329', 'IMO 7654329', 'imo7654329', 'iMo   7654329', 'IMO'.str_repeat(' ', 118).'7654329'] as $value) {
        expect(Imo::parse($value)->compact())->toBe('7654329');
    }
    foreach ([" ", "\t", "\n", "\r", "\v", "\f"] as $padding) {
        expect(Imo::parse($padding.'IMO 7654329'.$padding)->compact())->toBe('7654329')
            ->and(Imo::parse($padding.'7654329'.$padding)->compact())->toBe('7654329');
    }
    foreach (['1', '765432', '76543299', '12345678', '07654329', 'IMO 12345678', str_repeat('0', 128)] as $value) {
        expect(Imo::check($value))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['', ' ', 'IMO', 'IMO ', 'IMO-7654329', 'IMO:7654329', "IMO\t7654329", "IMO\n7654329", '7 654329', '765432 9',
        'IMO Company 7654329', 'IMO Registered Owner 7654329', 'MMSI7654329', 'ENI07654329',
        '７６５４３２９', '٧٦٥٤٣٢٩', '765432A', '+7654329', "7654329\0", "\u{00A0}7654329", "7654329\u{00A0}",
        "\u{2003}7654329", "7654329\u{200B}", "\u{FEFF}IMO 7654329"] as $value) {
        expect(Imo::check($value))->toBe(GenericInvalidReason::InvalidFormat)->and(Imo::tryParse($value))->toBeNull();
    }
});

it('applies the input budget before trimming and keeps typed errors safe', function (): void {
    foreach ([['7654320', GenericInvalidReason::InvalidChecksum], ['imo 7654320', GenericInvalidReason::InvalidChecksum],
        ['765432', GenericInvalidReason::InvalidLength], ['private-imo-6328461', GenericInvalidReason::InvalidFormat]] as [$value, $reason]) {
        try {
            Imo::parse($value);
            test()->fail('Invalid IMO ship number must throw.');
        } catch (InvalidImoException $error) {
            expect($error->reason)->toBe($reason)->and($error->value)->toBe($value)->and($error->getMessage())->not->toContain($value);
        }
    }
    foreach ([str_repeat('0', 129), 'IMO'.str_repeat(' ', 119).'7654329', str_repeat(' ', 122).'7654329'] as $value) {
        expect(strlen($value))->toBe(129)->and(Imo::check($value))->toBe(InputRejection::TooLarge);
        try {
            new Imo($value);
            test()->fail('Oversized IMO ship number must throw.');
        } catch (InvalidImoException $error) {
            expect($error->reason)->toBe(InputRejection::TooLarge)->and($error->value)->toBe(Redact::label($value))
                ->and($error->getMessage())->not->toContain(substr($value, 0, 40));
        }
    }
});

it('bounds the direct IMO checksum helper to its ASCII formation domain', function (): void {
    foreach (['', '0', '76543', '7654329', '76543299', '76543A', '７６５４３２', '٧٦٥٤٣٢', ' 765432', "765432\0"] as $body) {
        expect(fn () => ImoChecksum::checkDigit($body))->toThrow(InvalidArgumentException::class);
    }
    foreach (['', '765432', '76543299', '765432A', '７６５４３２９', '٧٦٥٤٣٢٩', ' 7654329', "7654329\0", 'IMO7654329'] as $value) {
        expect(ImoChecksum::isValid($value))->toBeFalse();
    }
});

it('protects actual wrongly typed public and arithmetic arguments in traces', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-imo-1632847';
    try {
        foreach ([[Imo::class, 'parse'], [Imo::class, 'tryParse'], [Imo::class, 'isValid'], [Imo::class, 'check'],
            [ImoChecksum::class, 'checkDigit'], [ImoChecksum::class, 'isValid']] as [$class, $method]) {
            expect((new ReflectionMethod($class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $class::$method([$marker]);
                test()->fail('Wrong IMO argument must throw.');
            } catch (TypeError $error) {
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === $class));
                expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class)
                    ->and((string) $error)->not->toContain($marker);
            }
        }
        expect((new ReflectionMethod(Imo::class, '__construct'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        expect((new ReflectionMethod(Imo::class, 'format'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
