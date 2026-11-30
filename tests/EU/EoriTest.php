<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\EU\Eori;
use Stdnum\EU\EoriFormat;
use Stdnum\EU\InvalidEoriException;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;
use Stdnum\Verification\ExistenceVerifiable;

it('accepts source first published EORI illustrations and separately constructed subsets', function (): void {
    expect(class_exists(Eori::class))->toBeTrue();
    $vectors = json_decode(file_get_contents(__DIR__.'/Eori/source-vectors.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($vectors['official'])->toHaveCount(4)->and($vectors['constructed'])->toHaveCount(5);
    foreach (array_merge($vectors['official'], $vectors['constructed']) as $row) {
        $raw = $row['value'];
        expect(Eori::parse($raw)->compact())->toBe($raw)
            ->and(Eori::isValid($raw))->toBeTrue()->and(Eori::check($raw))->toBeNull();
    }
});

it('preserves EORI raw immutable value JSON and fully hides the national body', function (): void {
    expect(class_exists(Eori::class))->toBeTrue();
    foreach (['RO0000000000000', 'PL1234567890ABCDE', 'GB000000000000', 'XI000000000000'] as $raw) {
        $value = new Eori($raw);
        expect($value->value)->toBe($raw)->and($value->value())->toBe($raw)
            ->and($value->compact())->toBe($raw)->and((string) $value)->toBe($raw)
            ->and($value->jsonSerialize())->toBe($raw)->and(json_encode($value))->toBe('"'.$raw.'"')
            ->and($value->format())->toBe($raw)->and($value->format(EoriFormat::Raw))->toBe($raw)
            ->and($value->format(EoriFormat::Masked))->toBe(substr($raw, 0, 2).str_repeat('*', strlen($raw) - 2))
            ->and($value)->not->toBeInstanceOf(ExistenceVerifiable::class)->not->toBeInstanceOf(NationalVatNumber::class);
    }
    $reflection = new ReflectionClass(Eori::class);
    expect($reflection->isFinal())->toBeTrue()->and($reflection->isReadOnly())->toBeTrue()
        ->and(array_map(static fn (UnitEnum $case): string => $case->name, EoriFormat::cases()))->toBe(['Raw', 'Masked'])
        ->and(Eori::corroboration())->toBe([]);
});

it('recognizes all EU issuer prefixes at envelope boundaries without inventing national validity', function (): void {
    expect(class_exists(Eori::class))->toBeTrue();
    $vectors = json_decode(file_get_contents(__DIR__.'/Eori/source-vectors.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($vectors['eu_prefixes'])->toHaveCount(27);
    foreach ($vectors['eu_prefixes'] as $prefix) {
        foreach (['0', 'A', '000000000000000', '0123456789ABCDE'] as $body) {
            expect(Eori::parse($prefix.$body)->compact())->toBe($prefix.$body);
        }
        expect(Eori::check($prefix))->toBe(GenericInvalidReason::InvalidLength)
            ->and(Eori::check($prefix.'0123456789ABCDEF'))->toBe(GenericInvalidReason::InvalidLength);
    }
});

it('keeps GB12 and official checker15 digit forms alongside broader UK guidance', function (): void {
    expect(class_exists(Eori::class))->toBeTrue();
    foreach ([12, 13, 14, 15] as $width) {
        expect(Eori::parse('GB'.str_repeat('0', $width))->compact())->toBe('GB'.str_repeat('0', $width));
    }
    expect(Eori::parse('XI'.str_repeat('0', 12))->compact())->toBe('XI'.str_repeat('0', 12));
    foreach ([0, 1, 9, 11, 16] as $width) {
        expect(Eori::check('GB'.str_repeat('0', $width)))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['GBABCDEFGHIJKL', 'GB12345678900A', 'XI12345678900A'] as $input) {
        expect(Eori::check($input))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('does not impose VAT or national checksum semantics on EORI bodies', function (): void {
    expect(class_exists(Eori::class))->toBeTrue();
    foreach (['RO00000000', 'RO0000000000000', 'ROTUS000000000001', 'DE000000000000000', 'GB123456789000', 'GR123456789', 'ES00000000A'] as $raw) {
        expect(Eori::parse($raw)->compact())->toBe($raw);
    }
    foreach (['getBirthDate', 'getGender', 'getCounty', 'nationalNumber', 'isRegistered', 'isAssigned', 'isUnique', 'verify', 'existenceCountryCode', 'existenceNationalNumber'] as $method) {
        expect(method_exists(Eori::class, $method))->toBeFalse();
    }
});

it('rejects nonissuer prefixes without confusing customs and VAT Greek spelling', function (): void {
    expect(class_exists(Eori::class))->toBeTrue();
    foreach (['EL123456789', 'EU123456789', 'UK123456789000', 'US123', 'CH123', 'NO123', 'IM123', 'ZZ123'] as $input) {
        expect(Eori::check($input))->toBe(GenericInvalidReason::InvalidComponent);
    }
});

it('rejects EORI wrappers Unicode internal whitespace and overbound input safely', function (): void {
    expect(class_exists(Eori::class))->toBeTrue();
    $cases = [
        ['', GenericInvalidReason::InvalidFormat],
        ['123', GenericInvalidReason::InvalidFormat],
        ['G1123', GenericInvalidReason::InvalidFormat],
        ['DE12 3', GenericInvalidReason::InvalidFormat],
        ["DE12\t3", GenericInvalidReason::InvalidFormat],
        ["DE123\0", GenericInvalidReason::InvalidFormat],
        ["DE\u{FF10}123", GenericInvalidReason::InvalidFormat],
        ["DE\u{0660}123", GenericInvalidReason::InvalidFormat],
        ['EORI DE123', GenericInvalidReason::InvalidFormat],
        ['urn:eori:DE123', GenericInvalidReason::InvalidComponent],
        ['https://example.invalid/eori/DE123', GenericInvalidReason::InvalidLength],
        [str_repeat(' ', 129).'DE123', InputRejection::TooLarge],
    ];
    foreach ($cases as [$input, $reason]) {
        expect(Eori::check($input))->toBe($reason)->and(Eori::isValid($input))->toBeFalse()->and(Eori::tryParse($input))->toBeNull();
        foreach (['constructor', 'parse'] as $entry) {
            try {
                $entry === 'constructor' ? new Eori($input) : Eori::parse($input);
                test()->fail('Malformed EORI must throw.');
            } catch (Throwable $error) {
                expect($error::class)->toBe(InvalidEoriException::class)->and($error->reason)->toBe($reason)
                    ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
                if (strlen($input) > 3) {
                    expect($error->getMessage())->not->toContain($input);
                }
            }
        }
    }
});

it('normalizes EORI issuer case and bounded outer ASCII whitespace while preserving body case', function (): void {
    expect(class_exists(Eori::class))->toBeTrue();
    foreach ([['gb123456789000', 'GB123456789000'], ['xi123456789000', 'XI123456789000'], ['pl0123456789aBcDe', 'PL0123456789aBcDe']] as [$input, $expected]) {
        expect(Eori::parse($input)->compact())->toBe($expected);
    }
    $raw = 'PL0123456789aBcDe';
    foreach ([" \t\n\r\v\f".$raw."\f\v\r\n\t ", str_repeat(' ', 128 - strlen($raw)).$raw] as $input) {
        expect(Eori::parse($input)->compact())->toBe($raw);
    }
    expect(Eori::check(str_repeat(' ', 129 - strlen($raw)).$raw))->toBe(InputRejection::TooLarge);
    expect(Eori::check("\u{00A0}".$raw))->toBe(GenericInvalidReason::InvalidFormat);
});

it('keeps the qualified XI15 acceptance separate from ordinary twelve digit generation', function (): void {
    expect(class_exists(Eori::class))->toBeTrue();
    expect(Eori::parse('XI123456789000123')->compact())->toBe('XI123456789000123');
    foreach ([0, 1, 9, 11, 16] as $width) {
        expect(Eori::check('XI'.str_repeat('0', $width)))->toBe(GenericInvalidReason::InvalidLength);
    }
});

it('replays independent EORI issuer and width boundaries', function (): void {
    expect(class_exists(Eori::class))->toBeTrue();
    $fixture = json_decode(file_get_contents(__DIR__.'/Eori/native.generated.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($fixture['rows'])->toHaveCount(8942);
    foreach ($fixture['rows'] as $row) {
        expect(Eori::tryParse($row['input'])?->compact())->toBe($row['compact'])
            ->and(Eori::check($row['input'])?->value)->toBe($row['reason']);
    }
});

it('protects EORI input arguments in wrongtype and invalidinput traces', function (): void {
    expect(class_exists(Eori::class))->toBeTrue();
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-eori-marker-734921';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Eori::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Eori([$marker]) : Eori::$method([$marker]);
                test()->fail('EORI must reject a wrong input type.');
            } catch (TypeError $error) {
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Eori::class));
                expect($frames)->not->toBeEmpty()->and((string) $error)->not->toContain($marker);
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            Eori::parse($marker);
            test()->fail('Malformed EORI must throw.');
        } catch (Stdnum\InvalidNumberException $error) {
            expect((string) $error)->not->toContain($marker);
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
