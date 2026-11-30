<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AD\InvalidPassportException;
use Stdnum\AD\Passport;
use Stdnum\AD\PassportFormat;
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

beforeEach(function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
});

it('exposes immutable Andorran format-only sensitive passport contracts', function (): void {
    $class = new ReflectionClass(Passport::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Fakeable::class, Formattable::class, SensitiveIdentifier::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    expect($class->getProperties(ReflectionProperty::IS_PUBLIC))->toBeEmpty()
        ->and(Passport::corroboration())->toBe([]);
    $type = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($type->id)->toBe('ad.passport')->and($type->iso)->toBe(Iso::AD)
        ->and($type->kinds())->toBe([Kind::Document, Kind::Person])
        ->and(array_column(PassportFormat::cases(), 'name'))->toBe(['Raw', 'Masked']);
    foreach (['getCheckDigit', 'getDocumentClass', 'getNationality', 'getBirthDate', 'getExpiryDate', 'isExpired', 'getIssuingOffice'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('completes Andorran parse surfaces against independent ordinary-passport lexical vectors', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $positive = array_values(array_filter($fixture['cases'], static fn (array $case): bool => $case['valid']));
    expect($fixture['schema_version'])->toBe(1)->and(count($positive))->toBe(275);
    foreach ($positive as $case) {
        $value = $case['input'];
        $observed = [];
        $unexpected = null;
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

it('returns safe typed reasons outside the qualified Andorran lexical envelope', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $negative = array_values(array_filter($fixture['cases'], static fn (array $case): bool => ! $case['valid']));
    expect($negative)->not->toBeEmpty();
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
                test()->fail('Outside the Andorran lexical envelope a typed reason is required.');
            } catch (InvalidPassportException $error) {
                expect($error->reason)->toBe($reason)->and($error->value)->toBe('[redacted]')
                    ->and($error->getPrevious())->toBeNull();
            }
        }
    }
});

it('retains independently sourced Andorran historical numeric and O and PP ordinary families', function (): void {
    foreach (['0000000', '9999999', '0012345', '00000000', '99999999', '00012345', 'O0000000', 'O9999999', 'O0012345', 'PP0000000', 'PP9999999', 'PP0012345'] as $value) {
        expect(Passport::parse($value)->value())->toBe($value);
    }
    foreach (range(0, 9) as $digit) {
        foreach (['001234', '0001234', 'O001234', 'PP001234'] as $base) {
            expect(Passport::check($base.$digit))->toBeNull();
        }
    }
    foreach (['01234567', 'O1234567', 'PP1234567'] as $value) {
        expect(Passport::parse($value)->value())->toBe($value);
    }
    foreach (['P1234567', 'D1234567', 'PD1234567', 'OP1234567', 'PO1234567', 'OO123456', 'PP123456', 'O12345678', '123456789', '000000000', '123456A', '1234567A'] as $value) {
        expect(Passport::check($value))->toBe(GenericInvalidReason::InvalidFormat);
    }
    expect(Passport::check('123456'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check('PP12345678'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check('0000000000000'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check('P'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(method_exists(InvalidPassportException::class, 'invalidChecksum'))->toBeFalse();
});

it('bounds Andorran input before lexical inspection', function (): void {
    expect(Passport::check(str_repeat('0', 128)))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge)
        ->and(Passport::check(str_repeat('?', 129)))->toBe(InputRejection::TooLarge);
});

it('matches the independent seven-draw Andorran lexical Faker anchors', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect(count($fixture['faker']))->toBe(32)->and($fixture['faker_local_draws'])->toBe(7);
    foreach ($fixture['faker'] as $anchor) {
        $unexpected = null;
        $observed = null;
        try {
            $observed = [Passport::fake(seed: $anchor['seed'])->value(),
                Passport::fake(seed: $anchor['seed'], now: new DateTimeImmutable('1900-01-01T00:00:00Z'))->value(),
                Passport::fake(seed: $anchor['seed'], now: new DateTimeImmutable('2999-12-31T23:59:59Z'))->value()];
        } catch (Throwable $error) {
            $unexpected = $error::class;
        }
        expect($unexpected)->toBeNull()->and($observed)->toBe([$anchor['value'], $anchor['value'], $anchor['value']]);
    }
});

it('keeps Andorran seeded generation local and follows the established null-seed draw', function (): void {
    mt_srand(20261113);
    $expectedNext = mt_rand();
    mt_srand(20261113);
    Passport::fake(seed: 42);
    expect(mt_rand())->toBe($expectedNext);

    mt_srand(20261113);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $expectedAfterNull = mt_rand();
    mt_srand(20261113);
    $observed = Passport::fake(seed: null);
    expect($observed->value())->toBe(Passport::fake(seed: $seed)->value())
        ->and(mt_rand())->toBe($expectedAfterNull);
});

it('ignores extreme and hostile clocks for timeless Andorran lexical generation', function (): void {
    $expected = Passport::fake(seed: 42)->value();
    $hostile = new class ('2026-11-13') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('Lexical passport generation must not inspect a clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('Lexical passport generation must not inspect a timestamp.');
        }
    };
    foreach ([null, new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $hostile] as $now) {
        expect(Passport::fake(seed: 42, now: $now)->value())->toBe($expected);
    }
});

it('protects Andorran native serialization and debug boundaries', function (): void {
    $number = new Passport('PP0012345');
    expect($number->__debugInfo())->toBe([])->and($number->jsonSerialize())->toBe($number->compact());
    ob_start();
    var_dump($number);
    $dump = ob_get_clean();
    expect($dump)->not->toContain('PP0012345');
    expect(unserialize(serialize($number))->compact())->toBe($number->compact());
    $shell = (new ReflectionClass(Passport::class))->newInstanceWithoutConstructor();
    expect(static fn () => $shell->__unserialize(['number' => 'PP0012345']))->toThrow(LogicException::class);
});

it('redacts Andorran passport exception messages, debug representations and sensitive arguments', function (): void {
    $value = 'PP009988!';
    try {
        Passport::parse($value);
        test()->fail('Malformed text requires a typed passport error.');
    } catch (InvalidPassportException $error) {
        expect($error->reason)->toBe(GenericInvalidReason::InvalidFormat)
            ->and($error->value)->toBe('[redacted]')
            ->and($error->getMessage())->not->toContain($value)
            ->and($error->getTraceAsString())->not->toContain($value)
            ->and(json_encode($error, JSON_THROW_ON_ERROR))->not->toContain($value);
    }
    foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check', 'fake', 'format', '__unserialize'] as $method) {
        foreach ((new ReflectionMethod(Passport::class, $method))->getParameters() as $parameter) {
            expect($parameter->getAttributes(SensitiveParameter::class))->not->toBeEmpty();
        }
    }
});

it('masks every qualified Andorran width and only discloses raw text explicitly', function (): void {
    foreach (['0012345', '00012345', 'O0012345', 'PP0012345'] as $value) {
        $number = Passport::parse($value);
        $mask = str_repeat('*', strlen($value));
        expect($number->value())->toBe($value)->and($number->compact())->toBe($value)
            ->and($number->format(PassportFormat::Raw))->toBe($value)
            ->and($number->format())->toBe($number->compact())->and((string) $number)->toBe($number->compact())
            ->and($number->jsonSerialize())->toBe($number->compact())
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe(json_encode($number->compact(), JSON_THROW_ON_ERROR));
    }
});
