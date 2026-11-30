<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\CA\InvalidPassportException;
use Stdnum\CA\Passport;
use Stdnum\CA\PassportFormat;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Iso;
use Stdnum\Kind;

// Authored before the validator. IRCC qnum=1446 names the Canadian Passport No.
// and the May 2023 L + six digits + LL family. The earlier LL + six digits is
// corroborated, not issuer-qualified allocation: Microsoft's explicit DLP
// description and the Canadian ordinary-passport specimens (Canadian passport numbers).
// Values are constructed patterns or explicitly identified official specimens;
// no holder's passport is copied.

it('exposes an immutable sensitive Canadian national number without document or holder inference', function (): void {
    $class = new ReflectionClass(Passport::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, SensitiveIdentifier::class, Fakeable::class, Formattable::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    expect($class->getProperties(ReflectionProperty::IS_PUBLIC))->toBeEmpty()->and(Passport::corroboration())->toBe([]);
    $attribute = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($attribute->id)->toBe('ca.passport')->and($attribute->iso)->toBe(Iso::CA)
        ->and($attribute->kinds())->toBe([Kind::Document, Kind::Person]);
    expect(array_column(PassportFormat::cases(), 'name'))->toBe(['Raw', 'Masked']);
    foreach (['verify', 'getNationality', 'getBirthDate', 'getExpiryDate', 'isExpired', 'getIssuingOffice', 'getSeries', 'getCheckDigit', 'getDocumentClass'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('completes every public surface for independent current and historical Canadian patterns', function (): void {
    foreach (['A000000AA', 'Z999999ZZ', 'I012345OO', 'O000001II', 'A123456BC',
        'AA000000', 'ZZ999999', 'IO012345', 'OI000001', 'AB123456'] as $value) {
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
        expect($unexpected)->toBeNull()->and($observed)->toBe([[null, true], ...array_fill(
            0,
            3,
            [$value, $value, $value, $value, $mask, $value, $value, json_encode($value, JSON_THROW_ON_ERROR)]
        )]);
    }
});

it('accepts the official illustrative current and marked historical Canadian regular-book specimens', function (): void {
    // IRCC new-passport-features annotated data page: P123456AA.
    // CBSA Guide for Transporters, Part 10.1, marked SPECIMEN: ZE000774.
    // Dates printed on illustrations do not establish issuance cutoffs.
    foreach (['P123456AA', 'ZE000774'] as $value) {
        expect(Passport::parse($value)->value())->toBe($value)->and(Passport::check($value))->toBeNull();
    }
});

it('preserves every letter and leading zero without inventing Canadian allocation restrictions', function (): void {
    // IRCC says letters, without an authoritative reduced alphabet or prefix map.
    // A-Z is the lexical envelope; acceptance is not an issuance claim.
    foreach (range('A', 'Z') as $letter) {
        foreach ([$letter.'000000AA', 'A000000'.$letter.'A', 'A000000A'.$letter,
            $letter.'A000000', 'A'.$letter.'000000'] as $value) {
            expect(Passport::parse($value)->value())->toBe($value);
        }
    }
    foreach (range(0, 9) as $digit) {
        foreach (range(1, 6) as $position) {
            $value = substr_replace('A000000AA', (string) $digit, $position, 1);
            expect(Passport::parse($value)->compact())->toBe($value);
            $value = substr_replace('AA000000', (string) $digit, $position + 1, 1);
            expect(Passport::parse($value)->compact())->toBe($value);
        }
    }
    expect(method_exists(InvalidPassportException::class, 'invalidChecksum'))->toBeFalse();
});

it('rejects Canadian digit and letter position errors without substituting an MRZ check digit', function (): void {
    foreach (['000000000', 'A00000000', 'AA0000000', 'AAA00000', 'A00000AAA', 'A000000A0',
        '0000000AA', '000000AA', 'A0000000', 'A00000AA', 'AA00000A', 'A000000AB0'] as $input) {
        $expected = strlen($input) > 9 ? GenericInvalidReason::InvalidLength : GenericInvalidReason::InvalidFormat;
        $unexpected = null;
        $observed = null;
        try {
            $observed = [Passport::check($input), Passport::isValid($input), Passport::tryParse($input)];
        } catch (Throwable $error) {
            $unexpected = $error::class;
        }
        expect($unexpected)->toBeNull()->and($observed)->toBe([$expected, false, null]);
    }
});

it('rejects Canadian unsupported widths after the alphabet guard and before shape checks', function (): void {
    foreach (['A', 'A00000A', 'AA00000', 'A000000AAA', 'AA00000000', str_repeat('A', 128)] as $input) {
        expect(Passport::check($input))->toBe(GenericInvalidReason::InvalidLength);
        foreach ([static fn () => new Passport($input), static fn () => Passport::parse($input)] as $call) {
            try {
                $call();
                test()->fail('Unsupported Canadian passport width must throw.');
            } catch (InvalidPassportException $error) {
                expect($error->reason)->toBe(GenericInvalidReason::InvalidLength)->and($error->value)->toBe('[redacted]');
            }
        }
    }
    expect(Passport::check(str_repeat('A', 129)))->toBe(InputRejection::TooLarge)
        ->and(Passport::check(str_repeat('?', 129)))->toBe(InputRejection::TooLarge)
        ->and(Passport::check(''))->toBe(GenericInvalidReason::InvalidFormat);
});

it('requires bare uppercase Canadian text without OCR repair separators or Unicode folding', function (): void {
    foreach (['a000000AA', 'A000000aa', 'aa000000', 'A000000A<', 'A000O00AA', 'AO0000AA',
        'A000000АA', 'Ａ000000AA', 'A٠٠٠٠٠٠AA', 'AA１２３４５６', 'CA:A000000AA',
        'A000000AA*', 'P<CAN'.str_repeat('<', 39)."\n".str_repeat('<', 44)] as $input) {
        expect(Passport::check($input))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach ([' ', '-', '.', '/', ',', "\t", "\n", "\r", "\0", "\x7f", "\xc2\xa0", "\xe2\x80\x8b"] as $separator) {
        foreach ([$separator.'A000000AA', 'A000000AA'.$separator, 'A000'.$separator.'000AA', 'AA'.$separator.'000000'] as $input) {
            expect(Passport::check($input))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
});
