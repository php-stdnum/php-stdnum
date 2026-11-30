<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidSsccException;
use Stdnum\Global\Sscc;
use Stdnum\Global\SsccFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;
use Stdnum\Verification\ExistenceVerifiable;

require_once __DIR__.'/Gs1Keys/TestSupport.php';

it('preserves Sscc native digits and exact immutable Raw Masked contracts', function (): void {
    expect(class_exists(Sscc::class))->toBeTrue();
    $raw = gs1KeyNativeFixture(18)['case']['leading_zero'];
    $value = new Sscc($raw);
    expect($value->value)->toBe($raw)->and($value->value())->toBe($raw)
        ->and($value->compact())->toBe($raw)->and((string) $value)->toBe($raw)
        ->and($value->jsonSerialize())->toBe($raw)->and(json_encode($value))->toBe('"'.$raw.'"')
        ->and($value->format())->toBe($raw)->and($value->format(SsccFormat::Raw))->toBe($raw)
        ->and($value->format(SsccFormat::Masked))->toBe($raw[0].str_repeat('*', 18 - 2).substr($raw, -1))
        ->and(Sscc::parse($raw)->compact())->toBe($raw)->and(Sscc::tryParse($raw)?->compact())->toBe($raw)
        ->and(Sscc::isValid($raw))->toBeTrue()->and(Sscc::check($raw))->toBeNull()
        ->and(Sscc::corroboration())->toBe([Corroboration::Checksum]);
    $reflection = new ReflectionClass(Sscc::class);
    expect($reflection->isFinal())->toBeTrue()->and($reflection->isReadOnly())->toBeTrue()
        ->and(array_map(static fn (UnitEnum $case): string => $case->name, SsccFormat::cases()))->toBe(['Raw', 'Masked'])
        ->and(interface_exists(ExistenceVerifiable::class))->toBeTrue()
        ->and($value)->not->toBeInstanceOf(ExistenceVerifiable::class)->not->toBeInstanceOf(NationalVatNumber::class);
    foreach (['companyPrefix', 'locationReference', 'partyReference', 'serialReference', 'owner', 'country', 'isAssigned', 'isRegistered', 'isUnique', 'verify', 'toGtin13'] as $method) {
        expect(method_exists(Sscc::class, $method))->toBeFalse();
    }
});

it('accepts only attributed official Sscc illustrations with independently verified controls', function (): void {
    expect(class_exists(Sscc::class))->toBeTrue();
    foreach (gs1KeyNativeFixture(18)['official'] as $row) {
        expect(gs1KeyIndependentSum($row['value']) % 10)->toBe(0)
            ->and(Sscc::parse($row['value'])->compact())->toBe($row['value']);
    }
});

it('accepts all ten Sscc controls and detects every wrong final control', function (): void {
    expect(class_exists(Sscc::class))->toBeTrue();
    $seen = [];
    foreach (gs1KeyNativeFixture(18)['case']['controls'] as $row) {
        expect(substr($row['value'], -1))->toBe((string) $row['digit'])
            ->and(gs1KeyIndependentSum($row['value']) % 10)->toBe(0)
            ->and(Sscc::check($row['value']))->toBeNull();
        $seen[] = $row['digit'];
        foreach (range(0, 9) as $digit) {
            if ($digit !== $row['digit']) {
                expect(Sscc::check(substr($row['value'], 0, -1).$digit))->toBe(GenericInvalidReason::InvalidChecksum);
            }
        }
    }
    expect($seen)->toBe(range(0, 9));
});

it('qualifies every Sscc body position independently of production arithmetic', function (): void {
    expect(class_exists(Sscc::class))->toBeTrue();
    foreach (gs1KeyNativeFixture(18)['case']['positional'] as $row) {
        expect(gs1KeyIndependentSum($row['value']) % 10)->toBe(0)
            ->and(Sscc::parse($row['value'])->compact())->toBe($row['value']);
        for ($i = 0; $i < 18; $i++) {
            $wrong = $row['value'];
            $wrong[$i] = (string) (((int) $wrong[$i] + 1) % 10);
            expect(Sscc::check($wrong))->toBe(GenericInvalidReason::InvalidChecksum);
        }
    }
});

it('keeps Sscc leading allzero and allocation shaped digits without guessing partitions', function (): void {
    expect(class_exists(Sscc::class))->toBeTrue();
    $case = gs1KeyNativeFixture(18)['case'];
    foreach (array_merge([$case['leading_zero'], $case['all_zero'], $case['all_nine_body']], $case['prefix_samples']) as $raw) {
        expect(Sscc::parse($raw)->compact())->toBe($raw)->and(strlen($raw))->toBe(18)
            ->and(gs1KeyIndependentSum($raw) % 10)->toBe(0);
    }
});

it('accepts bounded outer ASCII whitespace for Sscc without internal normalization', function (): void {
    expect(class_exists(Sscc::class))->toBeTrue();
    $raw = str_repeat('0', 18);
    foreach ([" \t\n\r\v\f".$raw."\f\v\r\n\t ", str_repeat(' ', 128 - 18).$raw] as $input) {
        expect(Sscc::parse($input)->compact())->toBe($raw);
    }
});

it('rejects malformed Sscc characters widths wrappers and controls with exact reasons', function (): void {
    expect(class_exists(Sscc::class))->toBeTrue();
    $raw = str_repeat('0', 18);
    $cases = [
        ['', GenericInvalidReason::InvalidFormat], [" \t\n\r\v\f", GenericInvalidReason::InvalidFormat],
        ['0', GenericInvalidReason::InvalidLength], [substr($raw, 1), GenericInvalidReason::InvalidLength],
        [$raw.'0', GenericInvalidReason::InvalidLength], [str_repeat('0', 13), GenericInvalidReason::InvalidLength],
        [substr($raw, 1).'1', GenericInvalidReason::InvalidChecksum],
        [' '.substr($raw, 1).'1 ', GenericInvalidReason::InvalidChecksum],
        [substr($raw, 1).'A', GenericInvalidReason::InvalidFormat],
        ['0 '.substr($raw, 1), GenericInvalidReason::InvalidFormat],
        ['0-'.substr($raw, 1), GenericInvalidReason::InvalidFormat],
        ["0\t".substr($raw, 1), GenericInvalidReason::InvalidFormat],
        [$raw."\0", GenericInvalidReason::InvalidFormat],
        ["\u{00A0}".$raw, GenericInvalidReason::InvalidFormat],
        [substr($raw, 1)."\u{FF10}", GenericInvalidReason::InvalidFormat],
        [substr($raw, 1)."\u{0660}", GenericInvalidReason::InvalidFormat],
        [substr($raw, 1)."\u{06F0}", GenericInvalidReason::InvalidFormat],
        [str_repeat(' ', 129 - 18).$raw, InputRejection::TooLarge],
        [str_repeat('-', 129), InputRejection::TooLarge],
        ['Sscc '.$raw, GenericInvalidReason::InvalidFormat],
        ['(00)'.$raw, GenericInvalidReason::InvalidFormat],
        ['00'.$raw, GenericInvalidReason::InvalidLength],
        [']C100'.$raw, GenericInvalidReason::InvalidFormat],
        ['https://id.gs1.org/00/'.$raw, GenericInvalidReason::InvalidFormat],
        ['urn:epc:id:sscc:0614141.12345.0', GenericInvalidReason::InvalidFormat],
    ];
    foreach ($cases as [$input, $reason]) {
        expect(Sscc::check($input))->toBe($reason)->and(Sscc::isValid($input))->toBeFalse()->and(Sscc::tryParse($input))->toBeNull();
        foreach (['constructor', 'parse'] as $entry) {
            try {
                $entry === 'constructor' ? new Sscc($input) : Sscc::parse($input);
                test()->fail('Malformed Sscc must throw.');
            } catch (Throwable $error) {
                expect($error::class)->toBe(InvalidSsccException::class)->and($error->reason)->toBe($reason)
                    ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
                if (strlen($input) > 3) {
                    expect($error->getMessage())->not->toContain($input);
                }
            }
        }
    }
});

it('protects Sscc arguments in actual validation and wrongtype traces', function (): void {
    expect(class_exists(Sscc::class))->toBeTrue();
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-Sscc-marker-734921';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Sscc::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Sscc([$marker]) : Sscc::$method([$marker]);
                test()->fail('Sscc must reject a wrong type.');
            } catch (TypeError $error) {
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Sscc::class));
                expect($frames)->not->toBeEmpty()->and((string) $error)->not->toContain($marker);
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            Sscc::parse(' '.str_repeat('0', 18 - 1).'1 ');
            test()->fail('Wrong Sscc check digit must throw.');
        } catch (Stdnum\InvalidNumberException $error) {
            expect((string) $error)->not->toContain(str_repeat('0', 18 - 1).'1');
            foreach ($error->getTrace() as $frame) {
                if (str_starts_with($frame['class'] ?? '', 'Stdnum\\') && ($frame['args'] ?? []) !== []) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});


it('accepts every SSCC extension digit without imposing a companyprefix partition', function (): void {
    expect(class_exists(Sscc::class))->toBeTrue();
    $fixture = gs1KeyNativeFixture(18);
    expect($fixture['case']['extension_values'])->toHaveCount(10);
    foreach ($fixture['case']['extension_values'] as $extension => $raw) {
        expect($raw[0])->toBe((string) $extension)
            ->and(Sscc::parse($raw)->compact())->toBe($raw)->and(gs1KeyIndependentSum($raw) % 10)->toBe(0);
    }
    expect(array_column($fixture['official'], 'company_prefix_length'))->toBe([7, 8, 9, 10, 11]);
    $generic = $fixture['generic'];
    expect($generic['value'])->toBe('376104250021234569')
        ->and(gs1KeyIndependentSum(substr($generic['value'], 0, -1).'0'))->toBe($generic['body_sum'])
        ->and(Sscc::check($generic['value']))->toBeNull();
});
