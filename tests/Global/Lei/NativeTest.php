<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidLeiException;
use Stdnum\Global\Lei;
use Stdnum\Global\LeiFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function requireLeiType(): void
{
    // Absence is a real assertion failure, never a substitute class/bootstrap.
    expect(class_exists(Lei::class))->toBeTrue();
}

function leiNativeExpected(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['id'])->toBe('global.lei')
        ->and($data['synthetic_positives'])->toHaveCount(42)->and($data['residues'])->toHaveCount(97)
        ->and($data['legacy_equivalents'])->toHaveCount(3);

    return $data;
}

it('keeps the published GLEIF identity anchor and canonical native API without status inference', function (): void {
    requireLeiType();
    $raw = leiNativeExpected()['published_anchor']['value'];
    $number = new Lei($raw);
    expect($raw)->toBe('506700GE1G29325QX363')->and($number->value)->toBe($raw)
        ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
        ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
        ->and(json_encode($number))->toBe('"'.$raw.'"')->and($number->format())->toBe($raw)
        ->and($number->format(LeiFormat::Raw))->toBe($raw)
        ->and($number->format(LeiFormat::Masked))->toBe('5******************3')
        ->and(Lei::parse($raw)->compact())->toBe($raw)->and(Lei::tryParse($raw)?->compact())->toBe($raw)
        ->and(Lei::isValid($raw))->toBeTrue()->and(Lei::check($raw))->toBeNull()
        ->and(Lei::corroboration())->toBe([Corroboration::Checksum]);
    $reflection = new ReflectionClass($number);
    expect($reflection->isReadOnly())->toBeTrue()->and($reflection->isFinal())->toBeTrue();
    foreach (['isIssued', 'isRegistered', 'isActive', 'status', 'entityStatus', 'registrationStatus', 'countryCode', 'legalForm', 'managingLou', 'isPerson', 'isCompany', 'verify'] as $method) {
        expect(method_exists($number, $method))->toBeFalse();
    }
    expect(array_map(static fn (UnitEnum $case): string => $case->name, LeiFormat::cases()))->toBe(['Raw', 'Masked']);
});

it('accepts independently expanded decimal alphabetic and leading-zero bodies without issuer lookup', function (): void {
    requireLeiType();
    foreach (leiNativeExpected()['synthetic_positives'] as $row) {
        expect(Lei::check($row['value']))->toBeNull()->and(Lei::parse($row['value'])->compact())->toBe($row['value']);
    }
});

it('covers every forward residue including exact 02 and 98 control boundaries in original order', function (): void {
    requireLeiType();
    $pairs = [];
    foreach (leiNativeExpected()['residues'] as $remainder => $row) {
        expect($row['remainder'])->toBe($remainder)->and(substr($row['value'], -2))->toBe(sprintf('%02d', 98 - $remainder))
            ->and(Lei::check($row['value']))->toBeNull();
        $pairs[] = substr($row['value'], -2);
    }
    expect(array_unique($pairs))->toHaveCount(97)->and($pairs)->toContain('02', '98');
});

it('retains modulo-valid historical control spellings without asserting their issue date', function (): void {
    requireLeiType();
    foreach (leiNativeExpected()['legacy_equivalents'] as $row) {
        expect(Lei::parse($row['value'])->compact())->toBe($row['value'])->and(Lei::check($row['value']))->toBeNull();
    }
});

it('normalizes only ASCII lowercase and bounded outer ASCII whitespace', function (string $input): void {
    requireLeiType();
    expect(Lei::parse($input)->compact())->toBe('506700GE1G29325QX363');
})->with([
    'ASCII lowercase' => ['506700ge1g29325qx363'],
    'six outer ASCII whitespace bytes' => [" \t\r\n\v\f506700ge1g29325qx363\f\v\n\r\t "],
    'exact original 128-byte bound' => [str_repeat(' ', 108).'506700GE1G29325QX363'],
]);

it('rejects exact malformed widths characters fields and controls with safe flat reasons', function (string $input, mixed $reason): void {
    requireLeiType();
    expect(Lei::check($input))->toBe($reason)->and(Lei::isValid($input))->toBeFalse()->and(Lei::tryParse($input))->toBeNull();
    foreach (['constructor', 'parse'] as $entry) {
        try {
            $entry === 'constructor' ? new Lei($input) : Lei::parse($input);
            test()->fail('Malformed LEI must throw its typed exception.');
        } catch (InvalidLeiException $error) {
            expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($input))
                ->and($error->getPrevious())->toBeNull();
            if (strlen($input) > 3) {
                expect($error->getMessage())->not->toContain($input);
            }
        }
    }
})->with([
    'empty' => ['', GenericInvalidReason::InvalidFormat],
    'blank' => [" \t\r\n\v\f", GenericInvalidReason::InvalidFormat],
    'width nineteen' => ['506700GE1G29325QX36', GenericInvalidReason::InvalidLength],
    'width twenty one' => ['506700GE1G29325QX3630', GenericInvalidReason::InvalidLength],
    'width one' => ['0', GenericInvalidReason::InvalidLength],
    'wrong pair' => ['506700GE1G29325QX364', GenericInvalidReason::InvalidChecksum],
    'complete modulo zero is wrong' => ['506700GE1G29325QX362', GenericInvalidReason::InvalidChecksum],
    'reserved field changed without new control' => ['506701GE1G29325QX363', GenericInvalidReason::InvalidChecksum],
    'all-zero check field' => ['00000000000000000000', GenericInvalidReason::InvalidChecksum],
    'letter control first' => ['506700GE1G29325QX3A3', GenericInvalidReason::InvalidFormat],
    'letter control last' => ['506700GE1G29325QX36A', GenericInvalidReason::InvalidFormat],
    'two letter controls' => ['506700GE1G29325QX3AZ', GenericInvalidReason::InvalidFormat],
    'internal space' => ['506700GE1G 9325QX363', GenericInvalidReason::InvalidFormat],
    'internal tab' => ["506700GE1G\t9325QX363", GenericInvalidReason::InvalidFormat],
    'grouped display' => ['5067 00 GE1G29325QX3 63', GenericInvalidReason::InvalidFormat],
    'punctuation' => ['506700GE1G29325QX3-3', GenericInvalidReason::InvalidFormat],
    'NUL outer' => ["\0".'506700GE1G29325QX363', GenericInvalidReason::InvalidFormat],
    'NBSP outer' => ["\u{00A0}".'506700GE1G29325QX363', GenericInvalidReason::InvalidFormat],
    'fullwidth digit' => ["\u{FF15}".'06700GE1G29325QX363', GenericInvalidReason::InvalidFormat],
    'Cyrillic letter' => ['506700G' . "\u{0415}" . '1G29325QX363', GenericInvalidReason::InvalidFormat],
    'bound before trimming' => [str_repeat(' ', 109).'506700GE1G29325QX363', InputRejection::TooLarge],
    'bound before grammar' => [str_repeat('-', 129), InputRejection::TooLarge],
]);

it('protects invalid LEI native and TypeError frames with actual argument capture enabled', function (): void {
    requireLeiType();
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    try {
        foreach (['parse', 'tryParse', 'isValid', 'check'] as $method) {
            $reflection = new ReflectionMethod(Lei::class, $method);
            expect($reflection->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                Lei::$method(['private-lei-marker-842719']);
                test()->fail('Native LEI entry points refuse an array.');
            } catch (TypeError $error) {
                foreach ($error->getTrace() as $frame) {
                    if (($frame['class'] ?? '') === Lei::class) {
                        expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
                expect((string) $error)->not->toContain('private-lei-marker-842719');
            }
        }
        try {
            Lei::parse('506700GE1G29325QX364');
            test()->fail('Wrong LEI controls must throw.');
        } catch (InvalidLeiException $error) {
            expect((string) $error)->not->toContain('506700GE1G29325QX364');
            foreach ($error->getTrace() as $frame) {
                if (in_array($frame['class'] ?? '', [Lei::class, InvalidLeiException::class], true) && ($frame['function'] ?? '') !== '__construct') {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
