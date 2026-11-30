<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\Contract\BranchCorroborated;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GB\CompanyNumber;
use Stdnum\GB\InvalidVatException;
use Stdnum\GB\Nino;
use Stdnum\GB\Vat;
use Stdnum\GB\VatFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Redact;
use Stdnum\Tests\GB\Vat\TestVectors;
use Stdnum\Verification\ExistenceVerifiable;

it('declares national GB structural VAT and conditional corroboration without existence capability', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(class_exists(InvalidVatException::class))->toBeTrue()->and(enum_exists(VatFormat::class))->toBeTrue();
    $class = new ReflectionClass(Vat::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, BranchCorroborated::class, Fakeable::class, Formattable::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    expect($class->implementsInterface(NationalVatNumber::class))->toBeFalse()->and($class->implementsInterface(ExistenceVerifiable::class))->toBeFalse();
    expect(Vat::corroboration())->toBe([Corroboration::Checksum]);
    $metadata = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($metadata->id)->toBe('gb.vat')->and($metadata->iso)->toBe(Iso::GB)->and($metadata->kinds())->toBe([Kind::Vat]);
    expect(array_map(static fn (UnitEnum $format): string => $format->name, VatFormat::cases()))->toBe(['Raw', 'Masked', 'Separated']);
    foreach (['getStatus', 'getRegistrationStatus', 'getHolder', 'getLegalForm', 'verify'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('accepts independently sourced GB VAT grammar and preserves canonical branch identity', function (string $input, string $canonical, string $masked, string $separated, bool $numeric): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(Vat::check($input))->toBeNull()->and(Vat::isValid($input))->toBeTrue();
    $tried = Vat::tryParse($input);
    expect($tried)->toBeInstanceOf(Vat::class);
    foreach ([new Vat($input), Vat::parse($input), $tried] as $number) {
        expect($number->value)->toBe($canonical)->and($number->value())->toBe($canonical)->and($number->compact())->toBe($canonical)
            ->and((string) $number)->toBe($canonical)->and($number->jsonSerialize())->toBe($canonical)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$canonical.'"')
            ->and($number->format())->toBe($canonical)->and($number->format(VatFormat::Raw))->toBe($canonical)
            ->and($number->format(VatFormat::Masked))->toBe($masked)->and($number->format(VatFormat::Separated))->toBe($separated)
            ->and(Vat::parse($separated)->value())->toBe($canonical)->and(Vat::check($masked))->not->toBeNull()
            ->and($number->corroborations())->toBe($numeric ? [Corroboration::Checksum] : []);
    }
})->with(TestVectors::VALID);

it('pins GB VAT rejection reason precedence with the original input and no unsafe cause', function (string $input, InvalidReason $reason): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(Vat::check($input))->toBe($reason)->and(Vat::isValid($input))->toBeFalse()->and(Vat::tryParse($input))->toBeNull();
    foreach ([static fn () => new Vat($input), static fn () => Vat::parse($input)] as $call) {
        try {
            $call();
            test()->fail('GB VAT outside the scoped grammar must throw its typed failure.');
        } catch (InvalidVatException $exception) {
            expect($exception->reason)->toBe($reason)->and($exception->value)->toBe($input)->and($exception->getPrevious())->toBeNull();
            if (strlen($input) > 4) {
                expect($exception->getMessage())->not->toContain($input);
            }
        }
    }
})->with(TestVectors::invalid());

it('checks the first seven numeric positions with independent asymmetric MOD97 equations', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    // BMF:32+21+24+0+12+3+8=100; control94 =>194=2*97.
    expect(32 + 21 + 24 + 0 + 12 + 3 + 8 + 94)->toBe(194);
    expect(Vat::isValid('434031494'))->toBeTrue();
    // Supplied independent pair:40+42+12+10+12+15+18=149.
    expect(40 + 42 + 12 + 10 + 12 + 15 + 18)->toBe(149)
        ->and((149 + 45) % 97)->toBe(0)->and((149 + 87 + 55) % 97)->toBe(0);
    foreach (['562235945', '562235987'] as $anchor) {
        expect(Vat::isValid($anchor))->toBeTrue();
    }
    foreach (['434031449', '234567874', '800070210'] as $reversedControl) {
        expect(Vat::check($reversedControl))->toBe(GenericInvalidReason::InvalidChecksum);
    }
});

it('validates exactly the nine-digit core of every three-digit branch suffix', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    foreach (['000', '001', '007', '499', '500', '999'] as $suffix) {
        expect(Vat::parse('GB434031494'.$suffix)->value())->toBe('GB434031494'.$suffix)
            ->and(Vat::check('GB434031495'.$suffix))->toBe(GenericInvalidReason::InvalidChecksum);
    }
});

it('tolerates six ASCII whitespace bytes only at bounded GB VAT token boundaries', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    foreach ([" ", "\t", "\n", "\r", "\v", "\f"] as $space) {
        expect(Vat::parse($space.'gb'.$space.'434'.$space.'0314'.$space.'94'.$space)->value())->toBe('GB434031494')
            ->and(Vat::parse('GB'.$space.'GD123')->value())->toBe('GBGD123')
            ->and(Vat::check('G'.$space.'B434031494'))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Vat::check('4340'.$space.'31494'))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Vat::check('GD'.$space.'123'))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (["\0", "\x1c", "\x7f", "\xc2\xa0", "\xc2\x85", "\xe2\x80\x83", "\xe2\x80\x8b"] as $byte) {
        expect(Vat::check($byte.'434031494'))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Vat::check('434031494'.$byte))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('enforces the original 128-byte GB VAT bound before prefix normalization and XI context', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $boundary = str_repeat(' ', 117).'GB434031494';
    expect(strlen($boundary))->toBe(128)->and(Vat::parse($boundary)->value())->toBe('GB434031494');
    foreach ([str_repeat(' ', 118).'GB434031494', str_repeat('X', 129), str_repeat(' ', 118).'XI434031494'] as $input) {
        expect(strlen($input))->toBe(129)->and(Vat::check($input))->toBe(InputRejection::TooLarge)
            ->and(Vat::isValid($input))->toBeFalse()->and(Vat::tryParse($input))->toBeNull();
        try {
            Vat::parse($input);
            test()->fail('Oversized original VAT input must be refused.');
        } catch (InvalidVatException $exception) {
            expect($exception->reason)->toBe(InputRejection::TooLarge)->and($exception->value)->toBe(Redact::label($input));
        }
    }
});

it('marks all GB VAT input paths and typed exception factories sensitive', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
        $parameters = (new ReflectionMethod(Vat::class, $method))->getParameters();
        expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['value']);
        expect($parameters[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    foreach (['invalidFormat', 'invalidLength', 'invalidComponent', 'invalidChecksum'] as $method) {
        expect((new ReflectionMethod(InvalidVatException::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        $exception = InvalidVatException::$method(' 434031495 ');
        expect($exception->value)->toBe(' 434031495 ')->and($exception->getMessage())->not->toContain('434031495');
    }
});

it('keeps GB VAT input out of captured library exception trace arguments', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $before = ini_set('zend.exception_ignore_args', '0');
    try {
        Vat::parse(' GB 434 0314 95 ');
        test()->fail('Incorrect control pair must throw.');
    } catch (InvalidVatException $exception) {
        $frames = 0;
        foreach ($exception->getTrace() as $frame) {
            if (str_starts_with($frame['class'] ?? '', 'Stdnum\\') && isset($frame['args'][0])) {
                $frames++;
                expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        }
        expect($frames)->toBeGreaterThan(0)->and($exception->getMessage())->not->toContain('434');
    } finally {
        ini_set('zend.exception_ignore_args', $before);
    }
});

it('refuses wrong native GB identifier objects without string coercion', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    foreach ([CompanyNumber::parse('00007312'), Nino::parse('AA123456A')] as $wrong) {
        foreach ([static fn () => new Vat($wrong), static fn () => Vat::parse($wrong), static fn () => Vat::check($wrong), static fn () => Vat::tryParse($wrong), static fn () => Vat::isValid($wrong)] as $call) {
            expect($call)->toThrow(TypeError::class);
        }
    }
});
