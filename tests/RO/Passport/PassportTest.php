<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\RO\InvalidPassportException;
use Stdnum\RO\Passport;
use Stdnum\RO\PassportFormat;

beforeEach(function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
});

// Source-first independent expectations, authored before this validator.
// DGP2019 printed17 illustrates050000028; Microsoft explicitly describes eight
// or nine digits for its DLP definition, not an exhaustive issuance grammar.
// Only the isolated illustrative number is retained; no holder/MRZ data is copied.

it('exposes an immutable sensitive Romanian number with format-only corroboration', function (): void {
    $class = new ReflectionClass(Passport::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Fakeable::class, Formattable::class, SensitiveIdentifier::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    expect($class->getProperties(ReflectionProperty::IS_PUBLIC))->toBeEmpty()
        ->and(Passport::corroboration())->toBe([]);
    $type = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($type->id)->toBe('ro.passport')->and($type->iso)->toBe(Iso::RO)
        ->and($type->kinds())->toBe([Kind::Document, Kind::Person])
        ->and(array_column(PassportFormat::cases(), 'name'))->toBe(['Raw', 'Masked']);
    foreach (['verify', 'getCheckDigit', 'getDocumentClass', 'getNationality', 'getBirthDate', 'getExpiryDate', 'isExpired', 'getIssuingOffice'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('completes every Romanian public parse and presentation surface for independent eight and nine digit vectors', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $positive = array_values(array_filter($fixture['cases'], static fn (array $case): bool => $case['valid']));
    expect($fixture['schema_version'])->toBe(1)->and($fixture['lexical_widths'])->toBe([8, 9])
        ->and($positive)->toHaveCount(176);
    foreach ($positive as $case) {
        $value = $case['input'];
        $unexpected = null;
        $observed = [];
        try {
            $observed[] = [Passport::check($value), Passport::isValid($value)];
            foreach ([new Passport($value), Passport::parse($value), Passport::tryParse($value)] as $number) {
                $observed[] = [$number?->value(), $number?->compact(), $number?->format(PassportFormat::Raw),
                    $number?->format(), $number?->format(PassportFormat::Masked), (string) $number,
                    $number?->jsonSerialize(), json_encode($number, JSON_THROW_ON_ERROR)];
            }
        } catch (Throwable $error) {
            $unexpected = $error::class;
        }
        $mask = str_repeat('*', strlen($value));
        $expected = [$value, $value, $value, $value, $mask, $value, $value, json_encode($value, JSON_THROW_ON_ERROR)];
        expect($unexpected)->toBeNull()->and($observed)->toBe([[null, true], $expected, $expected, $expected]);
    }
});

it('returns bounded nonthrowing Romanian reasons and redacted typed failures for independent malformed vectors', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $negative = array_values(array_filter($fixture['cases'], static fn (array $case): bool => ! $case['valid']));
    expect($negative)->toHaveCount(70);
    foreach ($negative as $case) {
        $value = $case['input'];
        $reason = $case['reason'] === 'input_too_large' ? InputRejection::TooLarge : GenericInvalidReason::from($case['reason']);
        $unexpected = null;
        $observed = null;
        try {
            $observed = [Passport::check($value), Passport::isValid($value), Passport::tryParse($value)];
        } catch (Throwable $error) {
            $unexpected = $error::class;
        }
        expect($unexpected)->toBeNull()->and($observed)->toBe([$reason, false, null]);
        foreach ([static fn () => new Passport($value), static fn () => Passport::parse($value)] as $call) {
            try {
                $call();
                test()->fail('Outside the qualified Romanian representation a typed reason is required.');
            } catch (InvalidPassportException $error) {
                expect($error->reason)->toBe($reason)->and($error->value)->toBe('[redacted]')
                    ->and($error->getPrevious())->toBeNull();
            }
        }
    }
});

it('retains the DGP illustrative nine positions independently of its separate ICAO control', function (): void {
    // Independently apply ICAO's repeated7,3,1 to this isolated teaching number.
    // 0*7+5*3+0*1+0*7+0*3+0*1+0*7+2*3+8*1 =29; MRZ control9.
    $number = '050000028';
    $sum = 0;
    foreach (str_split($number) as $position => $digit) {
        $sum += (int) $digit * [7, 3, 1][$position % 3];
    }
    expect($sum)->toBe(29)->and($sum % 10)->toBe(9)
        ->and(Passport::parse($number)->value())->toBe($number)
        ->and(Passport::check($number.'9'))->toBe(GenericInvalidReason::InvalidLength);
    // The national ninth digit8 is not the ICAO control1 of the first8 digits.
    expect((15 + 6) % 10)->toBe(1)->and($number[8])->toBe('8');
    foreach (range(0, 9) as $final) {
        expect(Passport::parse('05000002'.$final)->compact())->toBe('05000002'.$final)
            ->and(Passport::parse('0500000'.$final)->compact())->toBe('0500000'.$final);
    }
    expect(method_exists(InvalidPassportException::class, 'invalidChecksum'))->toBeFalse();
});

it('preserves leading zeros and never repairs Romanian whitespace OCR punctuation or Unicode', function (): void {
    foreach (['00000000', '000000000', '00000001', '000000001', '01234567', '012345678'] as $value) {
        expect(Passport::parse($value)->value())->toBe($value)->and(Passport::parse($value)->compact())->toBe($value);
    }
    foreach (['01234567', '012345678'] as $base) {
        foreach (range(0, strlen($base) - 1) as $position) {
            foreach (['A', 'a', 'O', 'I', 'l', '<', '-', '.', '/', ' ', "\t", "\n", "\0", "\x7f"] as $character) {
                expect(Passport::check(substr_replace($base, $character, $position, 1)))->toBe(GenericInvalidReason::InvalidFormat);
            }
        }
        foreach ([" ", "\t", "\n", "\r", "\v", "\f", "\xc2\xa0", "\xe2\x80\x83", "\xe2\x80\x8b", "\0"] as $space) {
            expect(Passport::check($space.$base))->toBe(GenericInvalidReason::InvalidFormat)
                ->and(Passport::check($base.$space))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
});

it('refuses oversized Romanian input before lexical inspection without copying its payload', function (): void {
    expect(Passport::check(str_repeat('0', 128)))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge)
        ->and(Passport::check(str_repeat('?', 129)))->toBe(InputRejection::TooLarge);
    $input = str_repeat('a 7-', 2_500_000);
    memory_reset_peak_usage();
    $before = memory_get_peak_usage();
    expect(Passport::check($input))->toBe(InputRejection::TooLarge)
        ->and(memory_get_peak_usage() - $before)->toBeLessThan(1_048_576);
});
