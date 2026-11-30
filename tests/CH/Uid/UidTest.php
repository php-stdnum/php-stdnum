<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\CH\Ahv;
use Stdnum\CH\InvalidUidException;
use Stdnum\CH\Uid;
use Stdnum\CH\UidFormat;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Redact;
use Stdnum\Tests\CH\Uid\TestVectors;
use Stdnum\Verification\ExistenceVerifiable;

it('exposes the Swiss UID structural company capability and complete immutable contract', function (): void {
    expect(class_exists(Uid::class))->toBeTrue();
    expect(class_exists(InvalidUidException::class))->toBeTrue()->and(enum_exists(UidFormat::class))->toBeTrue();
    $class = new ReflectionClass(Uid::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Formattable::class, Fakeable::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    foreach ([NationalVatNumber::class, ExistenceVerifiable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeFalse();
    }
    expect(Uid::corroboration())->toBe([Corroboration::Checksum]);
    $metadata = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($metadata->id)->toBe('ch.uid')->and($metadata->iso)->toBe(Iso::CH)->and($metadata->kinds())->toBe([Kind::Company]);
    expect(array_map(static fn (UnitEnum $format): string => $format->name, UidFormat::cases()))->toBe(['Raw', 'Masked', 'Separated']);
    foreach (['getBirthDate', 'getGender', 'getLegalForm', 'getRegistrationStatus', 'getVatStatus', 'verify', 'fromNationalNumber'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('preserves the CHE marked value, leading zeros and exact native presentations', function (string $input, string $canonical, string $separated, string $masked): void {
    expect(class_exists(Uid::class))->toBeTrue();
    expect(Uid::check($input))->toBeNull()->and(Uid::isValid($input))->toBeTrue();
    $tried = Uid::tryParse($input);
    expect($tried)->toBeInstanceOf(Uid::class);
    foreach ([new Uid($input), Uid::parse($input), $tried] as $number) {
        expect($number->value)->toBe($canonical)->and($number->value())->toBe($canonical)
            ->and($number->compact())->toBe($canonical)->and((string) $number)->toBe($canonical)
            ->and($number->jsonSerialize())->toBe($canonical)->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$canonical.'"')
            ->and($number->format())->toBe($canonical)->and($number->format(UidFormat::Raw))->toBe($canonical)
            ->and($number->format(UidFormat::Separated))->toBe($separated)->and($number->format(UidFormat::Masked))->toBe($masked)
            ->and(Uid::parse($separated)->value())->toBe($canonical)->and(Uid::parse($number->format())->value())->toBe($canonical)
            ->and(Uid::isValid($masked))->toBeFalse();
    }
})->with(TestVectors::VALID);

it('uses the frozen UID grammar and reason precedence with the original input', function (string $input, InvalidReason $reason): void {
    expect(class_exists(Uid::class))->toBeTrue();
    expect(Uid::check($input))->toBe($reason)->and(Uid::isValid($input))->toBeFalse()->and(Uid::tryParse($input))->toBeNull();
    foreach ([static fn () => new Uid($input), static fn () => Uid::parse($input)] as $call) {
        try {
            $call();
            test()->fail('Unsupported UID text must throw its typed failure.');
        } catch (InvalidUidException $e) {
            expect($e->reason)->toBe($reason)->and($e->value)->toBe($input)->and($e->getPrevious())->toBeNull();
            if (strlen($input) > 4) {
                expect($e->getMessage())->not->toContain($input);
            }
        }
    }
})->with(TestVectors::invalid());

it('matches all independent source scalar products and exceptional decimal-control branches', function (string $body, int $expectedSum, int $expectedResidue, ?int $control): void {
    expect(class_exists(Uid::class))->toBeTrue();
    $sum = (int) $body[0] * 5 + (int) $body[1] * 4 + (int) $body[2] * 3 + (int) $body[3] * 2
        + (int) $body[4] * 7 + (int) $body[5] * 6 + (int) $body[6] * 5 + (int) $body[7] * 4;
    expect($sum)->toBe($expectedSum)->and($sum % 11)->toBe($expectedResidue);
    foreach (range(0, 9) as $digit) {
        expect(Uid::check('CHE'.$body.$digit))->toBe($digit === $control ? null : GenericInvalidReason::InvalidChecksum);
    }
})->with(TestVectors::ARITHMETIC);

it('normalizes only ASCII CHE case and the six outer ASCII whitespace bytes', function (): void {
    expect(class_exists(Uid::class))->toBeTrue();
    foreach ([" ", "\t", "\n", "\r", "\v", "\f"] as $space) {
        expect(Uid::parse($space.'cHe123456788'.$space)->value())->toBe('CHE123456788');
        foreach (['C'.$space.'HE123456788', 'CHE'.$space.'123456788', 'CHE-123.'.$space.'456.788', 'CHE123456'.$space.'788'] as $input) {
            expect(Uid::check($input))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
    foreach (["\x00", "\x1c", "\x7f", "\xc2\xa0", "\xc2\x85", "\xe2\x80\x83", "\xe2\x80\x8b"] as $forbidden) {
        foreach ([$forbidden.'CHE123456788', 'CHE123456788'.$forbidden, 'CHE123'.$forbidden.'456788'] as $input) {
            expect(Uid::check($input))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
});

it('applies the 128 byte bound to the original input before grammar or trimming', function (): void {
    expect(class_exists(Uid::class))->toBeTrue();
    $boundary = str_repeat(' ', 116).'CHE123456788';
    expect(strlen($boundary))->toBe(128)->and(Uid::parse($boundary)->value())->toBe('CHE123456788');
    foreach ([str_repeat(' ', 117).'CHE123456788', str_repeat('X', 129), 'CHE'.str_repeat('9', 126)] as $input) {
        expect(strlen($input))->toBe(129)->and(Uid::check($input))->toBe(InputRejection::TooLarge)
            ->and(Uid::isValid($input))->toBeFalse()->and(Uid::tryParse($input))->toBeNull();
        try {
            Uid::parse($input);
            test()->fail('Original oversized input must be refused.');
        } catch (InvalidUidException $exception) {
            expect($exception->reason)->toBe(InputRejection::TooLarge)->and($exception->value)->toBe(Redact::label($input));
        }
    }
});

it('marks UID input paths and exception factories sensitive without adding a temporal parser option', function (): void {
    expect(class_exists(Uid::class))->toBeTrue();
    foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
        $parameters = (new ReflectionMethod(Uid::class, $method))->getParameters();
        expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['value']);
        expect($parameters[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    foreach (['invalidFormat', 'invalidLength', 'invalidChecksum'] as $method) {
        expect((new ReflectionMethod(InvalidUidException::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        $exception = InvalidUidException::$method(' cHe-123.456.789 ');
        expect($exception->value)->toBe(' cHe-123.456.789 ')->and($exception->getMessage())->not->toContain('123.456');
    }
});

it('keeps the canonical input out of captured library trace arguments', function (): void {
    expect(class_exists(Uid::class))->toBeTrue();
    $before = ini_set('zend.exception_ignore_args', '0');
    try {
        Uid::parse(' cHe-123.456.789 ');
        test()->fail('A changed control must throw.');
    } catch (InvalidUidException $exception) {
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

it('refuses a different registered Swiss identifier object without coercion', function (): void {
    expect(class_exists(Uid::class))->toBeTrue();
    $uid = Uid::parse('CHE000000017');
    $ahv = Ahv::parse('7560000000002');
    $uidCodec = new IdentifierCodec('ch.uid');
    expect($uidCodec->parse($uid)->compact())->toBe('CHE000000017');
    foreach ([static fn () => $uidCodec->parse($ahv), static fn () => (new IdentifierCodec('ch.ahv'))->parse($uid)] as $call) {
        try {
            $call();
            test()->fail('A different registered object must be refused.');
        } catch (InputTypeException $exception) {
            expect($exception->reason)->toBe('wrong_identifier_type');
        }
    }
});
