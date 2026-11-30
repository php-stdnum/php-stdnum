<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Cusip;
use Stdnum\Global\CusipFormat;
use Stdnum\Global\Internal\CusipChecksum;
use Stdnum\Global\InvalidCusipException;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function cusipNativeFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['identity'])->toBe('global.cusip');

    return $fixture;
}

beforeEach(function (): void {
    expect(class_exists(Cusip::class))->toBeTrue();
});

it('preserves immutable CUSIP text issuer issue and control getters', function (): void {
    $raw = '392690QT3';
    expect(Cusip::corroboration())->toBe([Corroboration::Checksum])
        ->and(is_subclass_of(Cusip::class, SemanticExtractor::class))->toBeTrue()
        ->and(Cusip::check($raw))->toBeNull()->and(Cusip::isValid($raw))->toBeTrue();
    foreach ([new Cusip($raw), Cusip::parse($raw), Cusip::tryParse($raw)] as $number) {
        expect($number)->toBeInstanceOf(Cusip::class)->and($number->value)->toBe($raw)
            ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
            ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
            ->and($number->getIssuerIdentifier())->toBe('392690')->and($number->getIssueIdentifier())->toBe('QT')
            ->and($number->getBody())->toBe('392690QT')->and($number->getCheckDigit())->toBe('3')
            ->and($number->format())->toBe($raw)->and($number->format(CusipFormat::Raw))->toBe($raw)
            ->and($number->format(CusipFormat::Masked))->toBe('*********');
    }
    $reflection = new ReflectionClass(Cusip::class);
    expect($reflection->isReadOnly())->toBeTrue()->and($reflection->isFinal())->toBeTrue()
        ->and(array_map(static fn (UnitEnum $case): string => $case->name, CusipFormat::cases()))->toBe(['Raw', 'Masked']);
});

it('accepts CGS published CUSIP examples independently of any Faker', function (): void {
    $rows = cusipNativeFixture()['official'];
    expect($rows)->toBe(['303075105', '023135106', '008911703', '837649128', '392690QT3']);
    foreach ($rows as $raw) {
        expect(Cusip::check($raw))->toBeNull()->and(Cusip::parse($raw)->compact())->toBe($raw)
            ->and(CusipChecksum::checkDigit(substr($raw, 0, 8)))->toBe((int) $raw[8]);
    }
});

it('qualifies every CUSIP character conversion at every sourced body position', function (): void {
    $fixture = cusipNativeFixture();
    expect($fixture['positions'])->toHaveCount(297)->and($fixture['edges'])->toHaveCount(4);
    foreach ($fixture['positions'] as $row) {
        expect($row['value'][$row['position']])->toBe($row['character'])
            ->and(Cusip::check($row['value']))->toBeNull()
            ->and(CusipChecksum::checkDigit(substr($row['value'], 0, 8)))->toBe((int) $row['value'][8]);
    }
    foreach ($fixture['edges'] as $raw) {
        expect(Cusip::parse($raw)->compact())->toBe($raw);
    }
});

it('preserves historical numeric CUSIP forms every leading digit and significant zeros', function (): void {
    $rows = cusipNativeFixture()['legacy'];
    expect($rows)->toHaveCount(12);
    foreach ($rows as $raw) {
        expect(Cusip::check($raw))->toBeNull()->and(Cusip::parse($raw)->compact())->toBe($raw)
            ->and(Cusip::parse($raw)->getIssuerIdentifier())->toBe(substr($raw, 0, 6))
            ->and(Cusip::parse($raw)->getIssueIdentifier())->toBe(substr($raw, 6, 2))
            ->and(Cusip::parse($raw)->getCheckDigit())->toBe($raw[8]);
    }
    expect(Cusip::parse('000000000')->getIssuerIdentifier())->toBe('000000')
        ->and(Cusip::parse('000000000')->getIssueIdentifier())->toBe('00')
        ->and(Cusip::parse('000000000')->getCheckDigit())->toBe('0');
});

it('covers all CUSIP check digits and rejects every changed final digit', function (): void {
    $rows = cusipNativeFixture()['controls'];
    expect($rows)->toHaveCount(10);
    foreach ($rows as $digit => $raw) {
        expect($raw[8])->toBe((string) $digit)->and(Cusip::check($raw))->toBeNull();
        foreach (range(0, 9) as $control) {
            expect(Cusip::check(substr($raw, 0, 8).$control))->toBe($control === $digit ? null : GenericInvalidReason::InvalidChecksum);
        }
    }
});

it('limits CUSIP private placement compatible symbols to the issuer qualified final body positions', function (): void {
    $rows = cusipNativeFixture()['forbidden_symbol_positions'];
    expect($rows)->toHaveCount(15);
    foreach ($rows as $raw) {
        // Recomputed controls ensure this is the positional rule, not a checksum refusal.
        expect(Cusip::check($raw))->toBe(GenericInvalidReason::InvalidFormat);
        expect(fn (): int => CusipChecksum::checkDigit(substr($raw, 0, 8)))->toThrow(InvalidArgumentException::class);
    }
    foreach (range(5, 7) as $position) {
        foreach (str_split('*@#') as $symbol) {
            $rows = array_values(array_filter(cusipNativeFixture()['positions'], static fn (array $row): bool => $row['position'] === $position && $row['character'] === $symbol));
            expect($rows)->toHaveCount(1)->and(Cusip::parse($rows[0]['value'])->compact())->toBe($rows[0]['value']);
        }
    }
});

it('records CINS structural overlap without importing country allocation or ISIN semantics', function (): void {
    $rows = cusipNativeFixture()['cins_overlap'];
    expect($rows)->toBe(['G0052B105', 'G3165B103']);
    foreach ($rows as $raw) {
        expect(Cusip::check($raw))->toBeNull()->and(Cusip::parse($raw)->getIssuerIdentifier())->toBe(substr($raw, 0, 6));
    }
    expect(Cusip::check('CA0089117034'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Cusip::check('US0231351067'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Cusip::check('B1F3M59'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(method_exists(Cusip::class, 'toIsin'))->toBeFalse()
        ->and(method_exists(Cusip::class, 'getCountry'))->toBeFalse();
});

it('bounds internal CUSIP arithmetic without silently normalizing other alphabets', function (): void {
    foreach (['', '1', '1234567', '123456789', '12345a78', "12345678\n", '１２３４５６７８', '1234567?', '12345-78', '1234*678', '1234@678', '1234#678', str_repeat('0', 129)] as $body) {
        expect(fn (): int => CusipChecksum::checkDigit($body))->toThrow(InvalidArgumentException::class);
    }
});

it('rejects CUSIP grammar width case presentation and control errors safely', function (): void {
    $format = GenericInvalidReason::InvalidFormat;
    $length = GenericInvalidReason::InvalidLength;
    foreach ([
        ['', $format], [' ', $format], ['@', $format], ['#', $format], ['*', $format], ['3', $length], ['30307510', $length], ['3030751055', $length],
        ['392690qt3', $format], ['392690Qt3', $format], [' 303075105', $format], ['303075105 ', $format],
        ["\t303075105", $format], ["303075105\n", $format], ['303075-10-5', $format], ['303075 10 5', $format],
        ['30307510５', $format], ['３03075105', $format], ['30307510٥', $format], ["303075105\0", $format],
        ["303075105\u{00A0}", $format], ['30307510A', $format], ['30307510*', $format], ['30307510?', $format],
        ['303075104', GenericInvalidReason::InvalidChecksum], ['000000001', GenericInvalidReason::InvalidChecksum],
        [str_repeat('0', 128), $length], [str_repeat('0', 129), InputRejection::TooLarge], [str_repeat(' ', 129), InputRejection::TooLarge],
    ] as [$input, $reason]) {
        expect(Cusip::check($input))->toBe($reason)->and(Cusip::isValid($input))->toBeFalse()->and(Cusip::tryParse($input))->toBeNull();
        foreach (['constructor', 'parse'] as $entry) {
            try {
                $entry === 'constructor' ? new Cusip($input) : Cusip::parse($input);
                test()->fail('Invalid CUSIP must throw its typed exception.');
            } catch (InvalidCusipException $error) {
                expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($input))
                    ->and($error->getPrevious())->toBeNull();
                if (strlen($input) > 3) {
                    expect($error->getMessage())->not->toContain($input);
                }
            }
        }
    }
});

it('protects CUSIP native string and format arguments before PHP type errors', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-cusip-input-396120';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Cusip::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Cusip([$marker]) : Cusip::$method([$marker]);
                test()->fail('CUSIP input must remain a typed string.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Cusip::class));
                expect($frames)->not->toBeEmpty();
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            Cusip::parse('303075105')->format([$marker]);
            test()->fail('Wrong CUSIP format must throw.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Cusip::class));
            expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
