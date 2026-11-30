<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\CH\InvalidVatException;
use Stdnum\CH\Uid;
use Stdnum\CH\Vat;
use Stdnum\CH\VatFormat;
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
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Redact;
use Stdnum\Tests\CH\Vat\TestVectors;
use Stdnum\Verification\ExistenceVerifiable;

it('exposes the distinct immutable Swiss marked VAT structural contract', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(class_exists(InvalidVatException::class))->toBeTrue()->and(enum_exists(VatFormat::class))->toBeTrue();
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
    expect($metadata->id)->toBe('ch.vat')->and($metadata->iso)->toBe(Iso::CH)->and($metadata->kinds())->toBe([Kind::Vat]);
    expect(array_map(static fn (UnitEnum $format): string => $format->name, VatFormat::cases()))->toBe(['Raw', 'Masked', 'Separated']);
    foreach (['getBirthDate', 'getGender', 'getAge', 'getLegalForm', 'getRegistrationStatus', 'getVatStatus', 'getUid', 'verify', 'fromNationalNumber', 'fromUid'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('normalizes official Swiss VAT tax languages to canonical marked MWST and roundtrips editable formats', function (string $input, string $canonical, string $separated, string $masked): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(Vat::check($input))->toBeNull()->and(Vat::isValid($input))->toBeTrue();
    $tried = Vat::tryParse($input);
    expect($tried)->toBeInstanceOf(Vat::class);
    foreach ([new Vat($input), Vat::parse($input), $tried] as $number) {
        expect($number->value)->toBe($canonical)->and($number->value())->toBe($canonical)
            ->and($number->compact())->toBe($canonical)->and((string) $number)->toBe($canonical)
            ->and($number->jsonSerialize())->toBe($canonical)->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$canonical.'"')
            ->and($number->format())->toBe($canonical)->and($number->format(VatFormat::Raw))->toBe($canonical)
            ->and($number->format(VatFormat::Separated))->toBe($separated)->and($number->format(VatFormat::Masked))->toBe($masked)
            ->and(Vat::parse($separated)->value())->toBe($canonical)->and(Vat::parse($number->format())->value())->toBe($canonical)
            ->and(Vat::isValid($masked))->toBeFalse();
    }
})->with(TestVectors::VALID);

it('pins Swiss VAT reason identity and precedence independently of its implementation', function (string $input, InvalidReason $reason): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(Vat::check($input))->toBe($reason)->and(Vat::isValid($input))->toBeFalse()->and(Vat::tryParse($input))->toBeNull();
    foreach ([static fn () => new Vat($input), static fn () => Vat::parse($input)] as $call) {
        try {
            $call();
            test()->fail('Unsupported marked Swiss VAT text must throw its typed failure.');
        } catch (InvalidVatException $e) {
            expect($e->reason)->toBe($reason)->and($e->value)->toBe($input)->and($e->getPrevious())->toBeNull();
            if (strlen($input) > 4) {
                expect($e->getMessage())->not->toContain($input);
            }
        }
    }
})->with(TestVectors::invalid());

it('retains independently frozen UID scalar products and both exceptional control residues in VAT context', function (string $body, int $expectedSum, int $expectedResidue, ?int $control): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $sum = (int) $body[0] * 5 + (int) $body[1] * 4 + (int) $body[2] * 3 + (int) $body[3] * 2
        + (int) $body[4] * 7 + (int) $body[5] * 6 + (int) $body[6] * 5 + (int) $body[7] * 4;
    expect($sum)->toBe($expectedSum)->and($sum % 11)->toBe($expectedResidue);
    foreach (range(0, 9) as $digit) {
        expect(Vat::check('CHE'.$body.$digit.'MWST'))->toBe($digit === $control ? null : GenericInvalidReason::InvalidChecksum);
    }
})->with(TestVectors::ARITHMETIC);

it('limits Swiss VAT whitespace tolerance to outer ASCII bytes and intact tokens', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    foreach ([" ", "\t", "\n", "\r", "\v", "\f"] as $space) {
        expect(Vat::parse($space.'cHe123456788tVa'.$space)->value())->toBe('CHE123456788MWST');
        foreach (['C'.$space.'HE123456788MWST', 'CHE123456788M'.$space.'WST', 'CHE-123.'.$space.'456.788 MWST'] as $input) {
            expect(Vat::check($input))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
    foreach (["\x00", "\x1c", "\x7f", "\xc2\xa0", "\xc2\x85", "\xe2\x80\x83", "\xe2\x80\x8b"] as $forbidden) {
        foreach ([$forbidden.'CHE123456788MWST', 'CHE123456788MWST'.$forbidden, 'CHE123456788'.$forbidden.'MWST'] as $input) {
            expect(Vat::check($input))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
});

it('bounds original Swiss VAT input before whitespace and envelope normalization', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $boundary = str_repeat(' ', 112).'CHE123456788MWST';
    expect(strlen($boundary))->toBe(128)->and(Vat::parse($boundary)->value())->toBe('CHE123456788MWST');
    foreach ([str_repeat(' ', 113).'CHE123456788MWST', str_repeat('X', 129), 'CHE'.str_repeat('9', 122).'MWST'] as $input) {
        expect(strlen($input))->toBe(129)->and(Vat::check($input))->toBe(InputRejection::TooLarge)
            ->and(Vat::isValid($input))->toBeFalse()->and(Vat::tryParse($input))->toBeNull();
        try {
            Vat::parse($input);
            test()->fail('Original oversized Swiss VAT input must be refused.');
        } catch (InvalidVatException $exception) {
            expect($exception->reason)->toBe(InputRejection::TooLarge)->and($exception->value)->toBe(Redact::label($input));
        }
    }
});

it('marks Swiss VAT input paths and exception factories sensitive with no temporal parser option', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
        $parameters = (new ReflectionMethod(Vat::class, $method))->getParameters();
        expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['value']);
        expect($parameters[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    foreach (['invalidFormat', 'invalidLength', 'invalidChecksum'] as $method) {
        expect((new ReflectionMethod(InvalidVatException::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        $exception = InvalidVatException::$method(' cHe-123.456.789 tVa ');
        expect($exception->value)->toBe(' cHe-123.456.789 tVa ')->and($exception->getMessage())->not->toContain('123.456');
    }
});

it('keeps marked Swiss VAT input out of captured library trace arguments', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $before = ini_set('zend.exception_ignore_args', '0');
    try {
        Vat::parse(' cHe-123.456.789 tVa ');
        test()->fail('A changed VAT control must throw.');
    } catch (InvalidVatException $exception) {
        $libraryFrames = 0;
        foreach ($exception->getTrace() as $frame) {
            if (! str_starts_with($frame['class'] ?? '', 'Stdnum\\') || ! isset($frame['args'][0])) {
                continue;
            }
            $libraryFrames++;
            expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
        expect($libraryFrames)->toBeGreaterThan(0);
    } finally {
        ini_set('zend.exception_ignore_args', $before);
    }
});

it('refuses exact UID and VAT object substitution while accepting their respective text contexts', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $uid = Uid::parse('CHE000000017');
    $vat = Vat::parse('CHE000000017MWST');
    $uidCodec = new IdentifierCodec('ch.uid');
    $vatCodec = new IdentifierCodec('ch.vat');
    expect($uidCodec->parse($uid)->compact())->toBe('CHE000000017');
    expect($vatCodec->parse($vat)->compact())->toBe('CHE000000017MWST');
    expect(Uid::check('CHE000000017MWST'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Vat::check('CHE000000017'))->toBe(GenericInvalidReason::InvalidFormat);
    foreach ([static fn () => $uidCodec->parse($vat), static fn () => $vatCodec->parse($uid)] as $call) {
        try {
            $call();
            test()->fail('A different exact registered Swiss identifier object must be refused.');
        } catch (InputTypeException $exception) {
            expect($exception->reason)->toBe('wrong_identifier_type')->and($exception->getPrevious())->toBeNull();
        }
    }
});
