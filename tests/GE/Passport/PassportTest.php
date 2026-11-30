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
use Stdnum\GE\InvalidPassportException;
use Stdnum\GE\Passport;
use Stdnum\GE\PassportFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Iso;
use Stdnum\Kind;

beforeEach(function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
});

it('exposes immutable Georgian format-only sensitive passport contracts', function (): void {
    $class = new ReflectionClass(Passport::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Fakeable::class, Formattable::class, SensitiveIdentifier::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    expect($class->getProperties(ReflectionProperty::IS_PUBLIC))->toBeEmpty()
        ->and(Passport::corroboration())->toBe([]);
    $type = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($type->id)->toBe('ge.passport')->and($type->iso)->toBe(Iso::GE)
        ->and($type->kinds())->toBe([Kind::Document, Kind::Person])
        ->and(array_column(PassportFormat::cases(), 'name'))->toBe(['Raw', 'Masked']);
    foreach (['getCheckDigit', 'getDocumentClass', 'getNationality', 'getBirthDate', 'getExpiryDate', 'isExpired', 'getIssuingOffice', 'getIssueYear'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('completes Georgian parse surfaces against independently frozen lexical vectors', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $positive = array_values(array_filter($fixture['cases'], static fn (array $case): bool => $case['valid']));
    expect($fixture['schema_version'])->toBe(1)->and(count($positive))->toBe(133);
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
        $expected = [$value, $value, $value, $value, '*********', $value, $value, json_encode($value, JSON_THROW_ON_ERROR)];
        expect($unexpected)->toBeNull()->and($observed)->toBe([[null, true], $expected, $expected, $expected]);
    }
});

it('returns safe typed reasons outside the qualified Georgian representation', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $negative = array_values(array_filter($fixture['cases'], static fn (array $case): bool => ! $case['valid']));
    expect(count($negative))->toBe(185);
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
                test()->fail('Outside the Georgian representation a typed reason is required.');
            } catch (InvalidPassportException $error) {
                expect($error->reason)->toBe($reason)->and($error->value)->toBe('[redacted]')
                    ->and($error->getPrevious())->toBeNull();
            }
        }
    }
});

it('preserves Georgian zeros and does not infer a generation from a two-digit year', function (): void {
    foreach (['00AA00000', '00AA00001', '05AB00001', '15BB12345', '25AA12345', '99ZZ99999'] as $value) {
        expect(Passport::parse($value)->value())->toBe($value);
    }
    expect(Passport::check('0AAA00001'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Passport::check('25A000001'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Passport::check('25AAA0001'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Passport::check('25AA0000A'))->toBe(GenericInvalidReason::InvalidFormat);
});

it('leaves current Georgian allocation restrictions outside the shared historical lexical envelope', function (): void {
    // Order1068 reserves these pairs for other classes; historical application is not established.
    foreach (['PD', 'PO', 'PR', 'PT', 'PS', 'AA', 'ZZ', 'II', 'OO', 'QQ'] as $pair) {
        expect(Passport::check('25'.$pair.'00001'))->toBeNull();
    }
    // The current source excludes zero and certain666 patterns, with XXX666 inconsistent in width.
    // These deliberate acceptance probes certify only the shared lexical representation.
    foreach (['00000', '66600', '16661', '00666', '99999'] as $serial) {
        expect(Passport::check('25AA'.$serial))->toBeNull();
    }
    expect(method_exists(InvalidPassportException::class, 'invalidChecksum'))->toBeFalse();
});

it('bounds Georgian input before lexical inspection', function (): void {
    expect(Passport::check(str_repeat('0', 128)))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge)
        ->and(Passport::check(str_repeat('?', 129)))->toBe(InputRejection::TooLarge);
});

it('matches independent five-draw Georgian lexical Faker anchors', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect(count($fixture['faker']))->toBe(32)->and($fixture['faker_local_draws'])->toBe(5)
        ->and($fixture['faker_domain_size'])->toBe(6480);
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
        expect($unexpected)->toBeNull()->and($observed)->toBe([$anchor['value'], $anchor['value'], $anchor['value']])
            ->and($observed[0])->toMatch('/\A25AA[1-5][0-5]{4}\z/D');
    }
});

it('keeps Georgian seeded generation local and follows the established null-seed draw', function (): void {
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

it('ignores extreme and hostile clocks for timeless Georgian lexical generation', function (): void {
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

it('protects Georgian native serialization and debug boundaries', function (): void {
    $number = new Passport('25AA12345');
    expect($number->__debugInfo())->toBe([])->and($number->jsonSerialize())->toBe($number->compact());
    ob_start();
    var_dump($number);
    $dump = ob_get_clean();
    expect($dump)->not->toContain('25AA12345');
    expect(unserialize(serialize($number))->compact())->toBe($number->compact());
    $shell = (new ReflectionClass(Passport::class))->newInstanceWithoutConstructor();
    expect(static fn () => $shell->__unserialize(['number' => '25AA12345']))->toThrow(LogicException::class);
});

it('keeps Georgian passport numbers separate from personal numbers PRADO identifiers and appended MRZ controls', function (): void {
    expect(Passport::check('00000000000'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check('GEO-AO-04001'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Passport::check('25AA123450'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::parse('25AA12345')->value())->toBe('25AA12345');
    expect(method_exists(Passport::class, 'getDocumentClass'))->toBeFalse();
});
