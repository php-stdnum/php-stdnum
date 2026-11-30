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
use Stdnum\LU\InvalidPassportException;
use Stdnum\LU\Passport;
use Stdnum\LU\PassportFormat;

beforeEach(function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
});

it('exposes immutable Luxembourg format-only sensitive passport contracts', function (): void {
    $class = new ReflectionClass(Passport::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Fakeable::class, Formattable::class, SensitiveIdentifier::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    expect($class->getProperties(ReflectionProperty::IS_PUBLIC))->toBeEmpty()
        ->and(Passport::corroboration())->toBe([]);
    $type = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($type->id)->toBe('lu.passport')->and($type->iso)->toBe(Iso::LU)
        ->and($type->kinds())->toBe([Kind::Document, Kind::Person])
        ->and(array_column(PassportFormat::cases(), 'name'))->toBe(['Raw', 'Masked']);
    foreach (['getCheckDigit', 'getDocumentClass', 'getNationality', 'getBirthDate', 'getExpiryDate', 'isExpired', 'getIssuingOffice'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('completes Luxembourg parse surfaces against independent historical lexical vectors', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $positive = array_values(array_filter($fixture['cases'], static fn (array $case): bool => $case['valid']));
    expect($fixture['schema_version'])->toBe(1)->and(count($positive))->toBe(167);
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

it('returns safe typed reasons outside the qualified Luxembourg lexical envelope', function (): void {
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
                test()->fail('Outside the Luxembourg lexical envelope a typed reason is required.');
            } catch (InvalidPassportException $error) {
                expect($error->reason)->toBe($reason)->and($error->value)->toBe('[redacted]')
                    ->and($error->getPrevious())->toBeNull();
            }
        }
    }
});

it('distinguishes historical Luxembourg ordinary models from unqualified current and travel document forms', function (): void {
    // Synthetic instances of PRADO ANNNNN and NNNNNNN; no holder data.
    foreach (['A00000', 'Z99999', 'I00100', 'O00000', '0000000', '0012345', '9999999'] as $value) {
        expect(Passport::parse($value)->value())->toBe($value)
            ->and(Passport::parse($value)->format())->toBe($value);
    }
    foreach (range(0, 9) as $digit) {
        expect(Passport::check('A0000'.$digit))->toBeNull()
            ->and(Passport::check('001234'.$digit))->toBeNull();
    }
    foreach (['000000', 'AAAAAA', 'A000000', 'AA00000', '0A00000', 'a00000', 'A-00000'] as $value) {
        expect(Passport::check($value))->toBe(GenericInvalidReason::InvalidFormat);
    }
    // The government specimen is type PT travel document, not ordinary passport.
    // Rejection here expresses this historical contract's scope, not invalid issuance.
    expect(Passport::check('JAH3X9Y7'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check('00000'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check('00000000'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(method_exists(InvalidPassportException::class, 'invalidChecksum'))->toBeFalse();
});

it('bounds Luxembourg input before lexical inspection', function (): void {
    expect(Passport::check(str_repeat('0', 128)))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge)
        ->and(Passport::check(str_repeat('?', 129)))->toBe(InputRejection::TooLarge);
});

it('matches the independent seven-draw Luxembourg lexical Faker anchors', function (): void {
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

it('keeps Luxembourg seeded generation local and follows the established null-seed draw', function (): void {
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

it('ignores extreme and hostile clocks for timeless Luxembourg lexical generation', function (): void {
    $expected = Passport::fake(seed: 42)->value();
    $hostile = new class ('2026-11-13') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('Lexical historical passport generation must not inspect a clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('Lexical historical passport generation must not inspect a timestamp.');
        }
    };
    foreach ([null, new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $hostile] as $now) {
        expect(Passport::fake(seed: 42, now: $now)->value())->toBe($expected);
    }
});

it('protects Luxembourg native serialization and debug boundaries', function (): void {
    $number = new Passport('0012345');
    expect($number->__debugInfo())->toBe([])->and($number->jsonSerialize())->toBe($number->compact());
    ob_start();
    var_dump($number);
    $dump = ob_get_clean();
    expect($dump)->not->toContain('0012345');
    expect(unserialize(serialize($number))->compact())->toBe($number->compact());
    $shell = (new ReflectionClass(Passport::class))->newInstanceWithoutConstructor();
    expect(static fn () => $shell->__unserialize(['number' => '0012345']))->toThrow(LogicException::class);
});
