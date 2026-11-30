<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Gln;
use Stdnum\Global\GlnFormat;
use Stdnum\Global\InvalidGlnException;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;
use Stdnum\Verification\ExistenceVerifiable;

require_once __DIR__.'/Gs1Keys/TestSupport.php';

it('preserves Gln native digits and exact immutable Raw Masked contracts', function (): void {
    expect(class_exists(Gln::class))->toBeTrue();
    $raw = gs1KeyNativeFixture(13)['case']['leading_zero'];
    $value = new Gln($raw);
    expect($value->value)->toBe($raw)->and($value->value())->toBe($raw)
        ->and($value->compact())->toBe($raw)->and((string) $value)->toBe($raw)
        ->and($value->jsonSerialize())->toBe($raw)->and(json_encode($value))->toBe('"'.$raw.'"')
        ->and($value->format())->toBe($raw)->and($value->format(GlnFormat::Raw))->toBe($raw)
        ->and($value->format(GlnFormat::Masked))->toBe($raw[0].str_repeat('*', 13 - 2).substr($raw, -1))
        ->and(Gln::parse($raw)->compact())->toBe($raw)->and(Gln::tryParse($raw)?->compact())->toBe($raw)
        ->and(Gln::isValid($raw))->toBeTrue()->and(Gln::check($raw))->toBeNull()
        ->and(Gln::corroboration())->toBe([Corroboration::Checksum]);
    $reflection = new ReflectionClass(Gln::class);
    expect($reflection->isFinal())->toBeTrue()->and($reflection->isReadOnly())->toBeTrue()
        ->and(array_map(static fn (UnitEnum $case): string => $case->name, GlnFormat::cases()))->toBe(['Raw', 'Masked'])
        ->and(interface_exists(ExistenceVerifiable::class))->toBeTrue()
        ->and($value)->not->toBeInstanceOf(ExistenceVerifiable::class)->not->toBeInstanceOf(NationalVatNumber::class);
    foreach (['companyPrefix', 'locationReference', 'partyReference', 'serialReference', 'owner', 'country', 'isAssigned', 'isRegistered', 'isUnique', 'verify', 'toGtin13'] as $method) {
        expect(method_exists(Gln::class, $method))->toBeFalse();
    }
});

it('accepts only attributed official Gln illustrations with independently verified controls', function (): void {
    expect(class_exists(Gln::class))->toBeTrue();
    foreach (gs1KeyNativeFixture(13)['official'] as $row) {
        expect(gs1KeyIndependentSum($row['value']) % 10)->toBe(0)
            ->and(Gln::parse($row['value'])->compact())->toBe($row['value']);
    }
});

it('accepts all ten Gln controls and detects every wrong final control', function (): void {
    expect(class_exists(Gln::class))->toBeTrue();
    $seen = [];
    foreach (gs1KeyNativeFixture(13)['case']['controls'] as $row) {
        expect(substr($row['value'], -1))->toBe((string) $row['digit'])
            ->and(gs1KeyIndependentSum($row['value']) % 10)->toBe(0)
            ->and(Gln::check($row['value']))->toBeNull();
        $seen[] = $row['digit'];
        foreach (range(0, 9) as $digit) {
            if ($digit !== $row['digit']) {
                expect(Gln::check(substr($row['value'], 0, -1).$digit))->toBe(GenericInvalidReason::InvalidChecksum);
            }
        }
    }
    expect($seen)->toBe(range(0, 9));
});

it('qualifies every Gln body position independently of production arithmetic', function (): void {
    expect(class_exists(Gln::class))->toBeTrue();
    foreach (gs1KeyNativeFixture(13)['case']['positional'] as $row) {
        expect(gs1KeyIndependentSum($row['value']) % 10)->toBe(0)
            ->and(Gln::parse($row['value'])->compact())->toBe($row['value']);
        for ($i = 0; $i < 13; $i++) {
            $wrong = $row['value'];
            $wrong[$i] = (string) (((int) $wrong[$i] + 1) % 10);
            expect(Gln::check($wrong))->toBe(GenericInvalidReason::InvalidChecksum);
        }
    }
});

it('keeps Gln leading allzero and allocation shaped digits without guessing partitions', function (): void {
    expect(class_exists(Gln::class))->toBeTrue();
    $case = gs1KeyNativeFixture(13)['case'];
    foreach (array_merge([$case['leading_zero'], $case['all_zero'], $case['all_nine_body']], $case['prefix_samples']) as $raw) {
        expect(Gln::parse($raw)->compact())->toBe($raw)->and(strlen($raw))->toBe(13)
            ->and(gs1KeyIndependentSum($raw) % 10)->toBe(0);
    }
});

it('accepts bounded outer ASCII whitespace for Gln without internal normalization', function (): void {
    expect(class_exists(Gln::class))->toBeTrue();
    $raw = str_repeat('0', 13);
    foreach ([" \t\n\r\v\f".$raw."\f\v\r\n\t ", str_repeat(' ', 128 - 13).$raw] as $input) {
        expect(Gln::parse($input)->compact())->toBe($raw);
    }
});

it('rejects malformed Gln characters widths wrappers and controls with exact reasons', function (): void {
    expect(class_exists(Gln::class))->toBeTrue();
    $raw = str_repeat('0', 13);
    $cases = [
        ['', GenericInvalidReason::InvalidFormat], [" \t\n\r\v\f", GenericInvalidReason::InvalidFormat],
        ['0', GenericInvalidReason::InvalidLength], [substr($raw, 1), GenericInvalidReason::InvalidLength],
        [$raw.'0', GenericInvalidReason::InvalidLength], [str_repeat('0', 18), GenericInvalidReason::InvalidLength],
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
        [str_repeat(' ', 129 - 13).$raw, InputRejection::TooLarge],
        [str_repeat('-', 129), InputRejection::TooLarge],
        ['Gln '.$raw, GenericInvalidReason::InvalidFormat],
        ['(414)'.$raw, GenericInvalidReason::InvalidFormat],
        ['414'.$raw, GenericInvalidReason::InvalidLength],
        [']C1414'.$raw, GenericInvalidReason::InvalidFormat],
        ['https://id.gs1.org/414/'.$raw, GenericInvalidReason::InvalidFormat],
        ['urn:epc:id:sgln:0614141.12345.0', GenericInvalidReason::InvalidFormat],
    ];
    foreach ($cases as [$input, $reason]) {
        expect(Gln::check($input))->toBe($reason)->and(Gln::isValid($input))->toBeFalse()->and(Gln::tryParse($input))->toBeNull();
        foreach (['constructor', 'parse'] as $entry) {
            try {
                $entry === 'constructor' ? new Gln($input) : Gln::parse($input);
                test()->fail('Malformed Gln must throw.');
            } catch (Throwable $error) {
                expect($error::class)->toBe(InvalidGlnException::class)->and($error->reason)->toBe($reason)
                    ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
                if (strlen($input) > 3) {
                    expect($error->getMessage())->not->toContain($input);
                }
            }
        }
    }
});

it('protects Gln arguments in actual validation and wrongtype traces', function (): void {
    expect(class_exists(Gln::class))->toBeTrue();
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-Gln-marker-734921';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Gln::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Gln([$marker]) : Gln::$method([$marker]);
                test()->fail('Gln must reject a wrong type.');
            } catch (TypeError $error) {
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Gln::class));
                expect($frames)->not->toBeEmpty()->and((string) $error)->not->toContain($marker);
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            Gln::parse(' '.str_repeat('0', 13 - 1).'1 ');
            test()->fail('Wrong Gln check digit must throw.');
        } catch (Stdnum\InvalidNumberException $error) {
            expect((string) $error)->not->toContain(str_repeat('0', 13 - 1).'1');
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


it('keeps the identical GLN and GTIN13 value as distinct typed identities', function (): void {
    expect(class_exists(Gln::class))->toBeTrue();
    $raw = '9521234500018';
    expect(Gln::parse($raw)::class)->toBe(Gln::class)
        ->and(Stdnum\Global\Gtin13::parse($raw)::class)->toBe(Stdnum\Global\Gtin13::class)
        ->and(Gln::parse($raw)->compact())->toBe(Stdnum\Global\Gtin13::parse($raw)->compact());
    foreach (range(410, 417) as $ai) {
        expect(Gln::check('('.$ai.')'.$raw))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Gln::check((string) $ai.$raw))->toBe(GenericInvalidReason::InvalidLength);
    }
    expect(Gln::check('(414)'.$raw.'(254)543LF'))->toBe(GenericInvalidReason::InvalidFormat);
});
