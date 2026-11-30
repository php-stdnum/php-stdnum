<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AM\InvalidPassportException;
use Stdnum\AM\Passport;
use Stdnum\AM\PassportFormat;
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

it('exposes immutable Armenian format-only sensitive passport contracts', function (): void {
    $class = new ReflectionClass(Passport::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Fakeable::class, Formattable::class, SensitiveIdentifier::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    expect($class->getProperties(ReflectionProperty::IS_PUBLIC))->toBeEmpty()
        ->and(Passport::corroboration())->toBe([]);
    $type = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($type->id)->toBe('am.passport')->and($type->iso)->toBe(Iso::AM)
        ->and($type->kinds())->toBe([Kind::Document, Kind::Person])
        ->and(array_column(PassportFormat::cases(), 'name'))->toBe(['Raw', 'Masked']);
    foreach (['getCheckDigit', 'getDocumentClass', 'getNationality', 'getBirthDate', 'getExpiryDate', 'isExpired', 'getIssuingOffice'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('completes Armenian parse surfaces against independent ordinary-passport lexical vectors', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $positive = array_values(array_filter($fixture['cases'], static fn (array $case): bool => $case['valid']));
    expect($fixture['schema_version'])->toBe(1)->and(count($positive))->toBe(217);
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

it('returns safe typed reasons outside the qualified Armenian lexical envelope', function (): void {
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
                test()->fail('Outside the Armenian lexical envelope a typed reason is required.');
            } catch (InvalidPassportException $error) {
                expect($error->reason)->toBe($reason)->and($error->value)->toBe('[redacted]')
                    ->and($error->getPrevious())->toBeNull();
            }
        }
    }
});

it('retains Armenian historical families while leaving allocation and internal controls unqualified', function (): void {
    foreach (['AA0000000', 'AA0200001', 'AA0700000', 'AF0800000', 'AM0950000', 'AN0800000', 'AZ9999999', 'BA0000000', 'BZ9999999'] as $value) {
        expect(Passport::parse($value)->value())->toBe($value);
    }
    foreach (range(0, 9) as $digit) {
        expect(Passport::check('BA000001'.$digit))->toBeNull();
    }
    foreach (['AA0200000', 'AA0700001', 'AA9999999', 'BA9999999'] as $value) {
        expect(Passport::check($value))->toBeNull();
    }
    foreach (['CA1234567', 'ZZ1234567', '0A1234567', 'A01234567', 'AA123456A', '000000000'] as $value) {
        expect(Passport::check($value))->toBe(GenericInvalidReason::InvalidFormat);
    }
    expect(Passport::check('AA123456'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check('BA12345678'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check('0000000000000'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check('P'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(method_exists(InvalidPassportException::class, 'invalidChecksum'))->toBeFalse();
});

it('bounds Armenian input before lexical inspection', function (): void {
    expect(Passport::check(str_repeat('0', 128)))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge)
        ->and(Passport::check(str_repeat('?', 129)))->toBe(InputRejection::TooLarge);
});

it('matches the independent single-draw historical Armenian lexical Faker anchors', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect(count($fixture['faker']))->toBe(32)->and($fixture['faker_local_draws'])->toBe(1);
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

it('keeps Armenian Faker output inside the independently sourced historical AA interval', function (): void {
    foreach (range(0, 255) as $seed) {
        $value = Passport::fake(seed: $seed)->value();
        expect(preg_match('/\\AAA0[0-9]{6}\\z/D', $value))->toBe(1)
            ->and((int) substr($value, 2))->toBeGreaterThanOrEqual(200001)
            ->and((int) substr($value, 2))->toBeLessThanOrEqual(700000);
    }
});

it('keeps Armenian seeded generation local and follows the established null-seed draw', function (): void {
    mt_srand(20261117);
    $expectedNext = mt_rand();
    mt_srand(20261117);
    Passport::fake(seed: 42);
    expect(mt_rand())->toBe($expectedNext);

    mt_srand(20261117);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $expectedAfterNull = mt_rand();
    mt_srand(20261117);
    $observed = Passport::fake(seed: null);
    expect($observed->value())->toBe(Passport::fake(seed: $seed)->value())
        ->and(mt_rand())->toBe($expectedAfterNull);
});

it('ignores extreme and hostile clocks for timeless Armenian lexical generation', function (): void {
    $expected = Passport::fake(seed: 42)->value();
    $hostile = new class ('2026-11-17') extends DateTimeImmutable {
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

it('protects Armenian native serialization and debug boundaries', function (): void {
    $number = new Passport('AA0200001');
    expect($number->__debugInfo())->toBe([])->and($number->jsonSerialize())->toBe($number->compact());
    ob_start();
    var_dump($number);
    $dump = ob_get_clean();
    expect($dump)->not->toContain('AA0200001');
    expect(unserialize(serialize($number))->compact())->toBe($number->compact());
    $shell = (new ReflectionClass(Passport::class))->newInstanceWithoutConstructor();
    expect(static fn () => $shell->__unserialize(['number' => 'AA0200001']))->toThrow(LogicException::class);
});

it('redacts Armenian passport exception messages, debug representations and sensitive arguments', function (): void {
    $value = 'AA123456!';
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
