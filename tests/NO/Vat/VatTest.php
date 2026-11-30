<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\TemporalNationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\NO\InvalidVatException;
use Stdnum\NO\Organisasjonsnummer;
use Stdnum\NO\OrganisasjonsnummerFormat;
use Stdnum\NO\Vat;
use Stdnum\NO\VatFormat;
use Stdnum\Support\Mask;
use Stdnum\Support\Redact;
use Stdnum\Tests\NO\Vat\TestVectors;
use Stdnum\Verification\ExistenceVerifiable;

it('exposes only the marked Norwegian structural VAT capability', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(class_exists(InvalidVatException::class))->toBeTrue()
        ->and(enum_exists(VatFormat::class))->toBeTrue();
    $class = new ReflectionClass(Vat::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Formattable::class, Fakeable::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    foreach ([NationalVatNumber::class, TemporalNationalVatNumber::class, ExistenceVerifiable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeFalse();
    }
    expect(Vat::corroboration())->toBe([Corroboration::Checksum]);
    $metadata = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($metadata->id)->toBe('no.vat')
        ->and($metadata->iso)->toBe(Iso::NO)
        ->and($metadata->kinds())->toBe([Kind::Vat])
        ->and($metadata->name)->toBe('Norwegian VAT identifier')
        ->and($metadata->localName)->toBe('organisasjonsnummer med MVA')
        ->and($metadata->abbreviation)->toBe('MVA');
    expect(array_map(static fn (UnitEnum $format): string => $format->name, VatFormat::cases()))->toBe(['Raw', 'Masked', 'Separated']);
    foreach (['getBirthDate', 'getGender', 'getAge', 'getLegalForm', 'getRegistrationStatus', 'verify', 'fromNationalNumber'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('preserves marked canonical text and exact native formats', function (string $input, string $canonical, string $separated, string $masked): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(Vat::check($input))->toBeNull()->and(Vat::isValid($input))->toBeTrue();
    $tried = Vat::tryParse($input);
    expect($tried)->toBeInstanceOf(Vat::class);
    foreach ([Vat::parse($input), new Vat($input), $tried] as $value) {
        expect($value->value)->toBe($canonical)
            ->and($value->value())->toBe($canonical)
            ->and($value->compact())->toBe($canonical)
            ->and((string) $value)->toBe($canonical)
            ->and($value->jsonSerialize())->toBe($canonical)
            ->and(json_encode($value, JSON_THROW_ON_ERROR))->toBe('"'.$canonical.'"')
            ->and($value->format())->toBe($canonical)
            ->and($value->format(VatFormat::Raw))->toBe($canonical)
            ->and($value->format(VatFormat::Separated))->toBe($separated)
            ->and($value->format(VatFormat::Masked))->toBe($masked)
            ->and(Vat::parse($separated)->value())->toBe($canonical)
            ->and(Vat::parse($value->format(VatFormat::Raw))->value())->toBe($canonical)
            ->and($masked)->not->toContain(substr($canonical, 0, 9))
            ->and(Vat::isValid($masked))->toBeFalse();
    }
})->with(TestVectors::VALID);

it('pins marked Norwegian reason precedence and original failed input', function (string $input, InvalidReason $reason): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(Vat::check($input))->toBe($reason)
        ->and(Vat::isValid($input))->toBeFalse()
        ->and(Vat::tryParse($input))->toBeNull();
    foreach ([static fn () => new Vat($input), static fn () => Vat::parse($input)] as $call) {
        try {
            $call();
            test()->fail('An unsupported marked input must throw its native typed exception.');
        } catch (InvalidVatException $e) {
            expect($e->reason)->toBe($reason)->and($e->value)->toBe($input)->and($e->getPrevious())->toBeNull();
            if ($input !== '' && strlen($input) > 3) {
                expect($e->getMessage())->not->toContain($input);
            }
        }
    }
})->with(TestVectors::invalid());

it('uses the independently frozen organisation equation and distinguishes its control branches', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    // Direct scalar products, independent of OrganisationCheckDigit/Weighted.
    expect(1 * 3 + 2 * 2 + 3 * 7 + 4 * 6 + 5 * 5 + 6 * 4 + 7 * 3 + 8 * 2)->toBe(138);
    expect(138 % 11)->toBe(6)->and(11 - 6)->toBe(5);
    expect(1 * 3 + 4 * 2)->toBe(11)->and(11 % 11)->toBe(0);
    expect(1 * 3 + 1 * 3 + 3 * 2)->toBe(12)->and(12 % 11)->toBe(1);
    // Reversed weights give4, which must not be mistaken for the worked control5.
    expect(1 * 2 + 2 * 3 + 3 * 4 + 4 * 5 + 5 * 6 + 6 * 7 + 7 * 2 + 8 * 3)->toBe(150);
    expect(Vat::check('123456785MVA'))->toBeNull()
        ->and(Vat::check('123456784MVA'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and(Vat::check('000000019MVA'))->toBeNull()
        ->and(Vat::check('100000040MVA'))->toBeNull()
        ->and(Vat::check('000000000MVA'))->toBeNull();
    foreach (range(0, 9) as $digit) {
        expect(Vat::check('10000013'.$digit.'MVA'))->toBe(GenericInvalidReason::InvalidChecksum);
    }
});

it('normalizes exactly the six permitted ASCII whitespace bytes without splitting tokens', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    foreach ([" ", "\t", "\n", "\r", "\v", "\f"] as $space) {
        $input = $space.'nO'.$space.implode($space, str_split('123456785')).$space.'mVa'.$space.'(vAt)'.$space;
        expect(Vat::parse($input)->value())->toBe('123456785MVA');
        foreach (['N'.$space.'O123456785MVA', '123456785M'.$space.'VA', '123456785MVA(V'.$space.'AT)'] as $split) {
            expect(Vat::check($split))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
    foreach (["\x00", "\x1c", "\x7f", "\xc2\xa0", "\xc2\x85", "\xe2\x80\x83", "\xe2\x80\x8b"] as $forbidden) {
        foreach ([$forbidden.'123456785MVA', '123'.$forbidden.'456785MVA', '123456785MVA'.$forbidden] as $input) {
            expect(Vat::check($input))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
});

it('refuses original inputs above 128 bytes before format or width normalization', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $boundary = str_repeat(' ', 116).'123456785MVA';
    expect(strlen($boundary))->toBe(128)->and(Vat::parse($boundary)->value())->toBe('123456785MVA');
    foreach ([str_repeat(' ', 117).'123456785MVA', str_repeat('x', 129), str_repeat('9', 126).'MVA'] as $input) {
        expect(strlen($input))->toBe(129)
            ->and(Vat::check($input))->toBe(InputRejection::TooLarge)
            ->and(Vat::isValid($input))->toBeFalse()
            ->and(Vat::tryParse($input))->toBeNull();
        try {
            Vat::parse($input);
            test()->fail('Oversized original input must be refused.');
        } catch (InvalidVatException $e) {
            expect($e->reason)->toBe(InputRejection::TooLarge)->and($e->value)->toBe(Redact::label($input));
        }
    }
});

it('uses the actual native mask on the nine-digit core and preserves the explicit context', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(Mask::window('123456785', 1, 7))->toBe('1*******5');
    expect(Vat::parse('123456785MVA')->format(VatFormat::Masked))->toBe('1*******5MVA');
    expect(Organisasjonsnummer::parse('123456785')->format(OrganisasjonsnummerFormat::Separated))->toBe('123 456 785')
        ->and(Organisasjonsnummer::check('123456785MVA'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Vat::check('123456785'))->toBe(GenericInvalidReason::InvalidFormat);
});

it('keeps native string inputs and factories sensitive with no temporal option', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
        $parameters = (new ReflectionMethod(Vat::class, $method))->getParameters();
        expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['value']);
        expect($parameters[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    foreach (['invalidFormat', 'invalidLength', 'invalidChecksum'] as $method) {
        $parameter = (new ReflectionMethod(InvalidVatException::class, $method))->getParameters()[0];
        expect($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    foreach (['123456784MVA', ' no 123 456 784 mva (vat) '] as $input) {
        foreach (['invalidFormat', 'invalidLength', 'invalidChecksum'] as $method) {
            $exception = InvalidVatException::$method($input);
            expect($exception->value)->toBe($input)->and($exception->getMessage())->not->toContain($input);
        }
    }
});
