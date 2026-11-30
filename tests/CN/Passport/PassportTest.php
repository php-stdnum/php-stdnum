<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\CN\InvalidPassportException;
use Stdnum\CN\Passport;
use Stdnum\CN\PassportFormat;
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

it('exposes immutable mainland Chinese format-only sensitive passport contracts', function (): void {
    $class = new ReflectionClass(Passport::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Fakeable::class, Formattable::class, SensitiveIdentifier::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    expect($class->getProperties(ReflectionProperty::IS_PUBLIC))->toBeEmpty()
        ->and(Passport::corroboration())->toBe([]);
    $type = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($type->id)->toBe('cn.passport')->and($type->iso)->toBe(Iso::CN)
        ->and($type->kinds())->toBe([Kind::Document, Kind::Person])
        ->and(array_column(PassportFormat::cases(), 'name'))->toBe(['Raw', 'Masked']);
    foreach (['getCheckDigit', 'getDocumentClass', 'getNationality', 'getBirthDate', 'getExpiryDate', 'isExpired', 'getIssuingOffice'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('completes mainland Chinese parse surfaces against independent ordinary-passport lexical vectors', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $positive = array_values(array_filter($fixture['cases'], static fn (array $case): bool => $case['valid']));
    expect($fixture['schema_version'])->toBe(1)->and(count($positive))->toBe(262);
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

it('returns safe typed reasons outside the qualified mainland Chinese lexical envelope', function (): void {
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
                test()->fail('Outside the mainland Chinese lexical envelope a typed reason is required.');
            } catch (InvalidPassportException $error) {
                expect($error->reason)->toBe($reason)->and($error->value)->toBe('[redacted]')
                    ->and($error->getPrevious())->toBeNull();
            }
        }
    }
});

it('retains the qualified mainland Chinese generations and zeros separately from document type and MRZ control', function (): void {
    foreach (['G00000000', 'E00000000', 'EA0000000', 'EA0000001', 'EZ0012345', 'EZ9999999'] as $value) {
        expect(Passport::parse($value)->value())->toBe($value);
    }
    foreach (range(0, 9) as $digit) {
        expect(Passport::check('G0000000'.$digit))->toBeNull()
            ->and(Passport::check('E0000000'.$digit))->toBeNull()
            ->and(Passport::check('EA000000'.$digit))->toBeNull();
    }
    foreach (['EI1234567', 'EO1234567', 'GA1234567', 'D12345678', 'P12345678', 'S12345678', 'EA123456X', '000000000', 'Е12345678'] as $value) {
        expect(Passport::check($value))->toBe(GenericInvalidReason::InvalidFormat);
    }
    expect(Passport::check('EA123456'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check('EA12345678'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check('PCHNEA0000001'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check('000000000000000000'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(method_exists(InvalidPassportException::class, 'invalidChecksum'))->toBeFalse();
});

it('bounds mainland Chinese input before lexical inspection', function (): void {
    expect(Passport::check(str_repeat('0', 128)))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge)
        ->and(Passport::check(str_repeat('?', 129)))->toBe(InputRejection::TooLarge);
});

it('matches the independent eight-draw mainland Chinese lexical Faker anchors', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect(count($fixture['faker']))->toBe(32)->and($fixture['faker_local_draws'])->toBe(8);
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

it('keeps mainland Chinese Faker construction inside the independently sourced ordinary-passport envelope', function (): void {
    foreach (range(0, 255) as $seed) {
        $value = Passport::fake(seed: $seed)->value();
        expect(preg_match('/\\AE[A-HJ-NP-Z][0-9]{7}\\z/D', $value))->toBe(1);
    }
});

it('keeps mainland Chinese seeded generation local and follows the established null-seed draw', function (): void {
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

it('ignores extreme and hostile clocks for timeless mainland Chinese lexical generation', function (): void {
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

it('protects mainland Chinese native serialization and debug boundaries', function (): void {
    $number = new Passport('EA0012345');
    expect($number->__debugInfo())->toBe([])->and($number->jsonSerialize())->toBe($number->compact());
    ob_start();
    var_dump($number);
    $dump = ob_get_clean();
    expect($dump)->not->toContain('EA0012345');
    expect(unserialize(serialize($number))->compact())->toBe($number->compact());
    $shell = (new ReflectionClass(Passport::class))->newInstanceWithoutConstructor();
    expect(static fn () => $shell->__unserialize(['number' => 'EA0012345']))->toThrow(LogicException::class);
});

it('redacts mainland Chinese passport exception messages, debug representations and sensitive arguments', function (): void {
    $value = 'EA001234!';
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
