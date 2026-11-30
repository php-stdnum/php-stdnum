<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\DE\InvalidPassportException;
use Stdnum\DE\Passport;
use Stdnum\DE\PassportFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Iso;
use Stdnum\Kind;

// Authored from the named official sources before production implementation:
// PassV Anlage 11 Nr.9: current alphabet and temporary letter+seven digits.
// BMI official 2011 leaflet: historical 0, initial CFGHJK, example C01X0006H.
// https://niederlande.diplo.de/resource/blob/1435716/8cd53c1bb32505099cf979e59c1c220a/passnummer-data.pdf
// PRADO DEU-AO-01005: ordinary REISEPASS, 2004 model, nine-digit serial.
// https://www.consilium.europa.eu/prado/en/DEU-AO-01005/index.html
// Other inputs below are independent structural constructions, never holder data.

it('keeps the independent German passport families as exact sensitive national numbers', function (): void {
    foreach (['C01X0006H', 'C12345678', 'F00000000', 'GCFGHJKLM', 'H99999999', 'J11111111', 'KZZZZZZZZ',
        '000000000', '000123456', '999999999', 'A0000000', 'B9999999', 'D0000000', 'E1234567', 'F0123456',
        'G7654321', 'P1234567', 'Z0000000'] as $value) {
        $mask = str_repeat('*', strlen($value));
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
        expect($unexpected)->toBeNull();
        $expected = [$value, $value, $value, $value, $mask, $value, $value, json_encode($value, JSON_THROW_ON_ERROR)];
        expect($observed)->toBe([[null, true], $expected, $expected, $expected]);
    }
});

it('accepts the historical alphabet in every post2007 body position without an unknown issuance date', function (): void {
    foreach (str_split('0123456789CFGHJKLMNPRTVWXYZ') as $character) {
        foreach (range(1, 8) as $position) {
            $value = substr_replace('C12345678', $character, $position, 1);
            expect(Passport::parse($value)->value())->toBe($value);
        }
    }
    foreach (str_split('CFGHJK') as $initial) {
        expect(Passport::check($initial.'CFGHJKLM'))->toBeNull();
    }
    foreach (str_split('ABCDEFGHIJKLMNPQRSTUVWXYZ') as $initial) {
        expect(Passport::parse($initial.'0000000')->compact())->toBe($initial.'0000000');
    }
});

it('refuses wrong alphabets positional grammars and national checksum appendages', function (): void {
    $inputs = ['', 'O0000000', '01234567', 'AA123456', 'A12345678', 'B12345678', 'D12345678',
        'E12345678', 'L12345678', 'Z12345678', 'c12345678', 'a1234567', 'C1234567O',
        'C1234567I', 'C1234567B', 'C1234567D', 'C1234567Q', 'C1234567S', 'C1234567U',
        'C1234567E', 'C1234567A', 'C１２３４５６７８', 'C١٢٣٤٥٦٧٨', 'A123456<', 'C1234 678',
        'C1234-678', 'C1234.678', 'C1234/678', 'C1234,678', ' C12345678', "C12345678\n", "C123\0005678"];
    foreach ($inputs as $input) {
        $unexpected = null;
        $observed = null;
        try {
            $observed = [Passport::check($input), Passport::isValid($input), Passport::tryParse($input)];
        } catch (Throwable $error) {
            $unexpected = $error::class;
        }
        expect($unexpected)->toBeNull()->and($observed)->toBe([GenericInvalidReason::InvalidFormat, false, null]);
        foreach ([static fn () => new Passport($input), static fn () => Passport::parse($input)] as $call) {
            try {
                $call();
                test()->fail('Malformed national passport input must throw.');
            } catch (InvalidPassportException $exception) {
                expect($exception->reason)->toBe(GenericInvalidReason::InvalidFormat)->and($exception->value)->toBe('[redacted]');
            }
        }
    }
    foreach (['C123456', 'C123456789', 'C01X0006H0', 'C01X0006H1', 'C01X0006H0D', str_repeat('1', 128)] as $input) {
        expect(Passport::check($input))->toBe(GenericInvalidReason::InvalidLength);
    }
    expect(Passport::check(str_repeat('O', 129)))->toBe(InputRejection::TooLarge)
        ->and(Passport::check(str_repeat('1', 129)))->toBe(InputRejection::TooLarge);
});

it('keeps the document identity distinct from an MRZ checksum holder semantics and personal IDs', function (): void {
    $class = new ReflectionClass(Passport::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue()
        ->and($class->implementsInterface(SensitiveIdentifier::class))->toBeTrue()
        ->and($class->implementsInterface(Detectable::class))->toBeTrue()
        ->and($class->implementsInterface(Fakeable::class))->toBeTrue()
        ->and(Passport::corroboration())->toBe([])
        ->and($class->getProperties(ReflectionProperty::IS_PUBLIC))->toBeEmpty();
    $attribute = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($attribute->id)->toBe('de.passport')->and($attribute->iso)->toBe(Iso::DE)
        ->and($attribute->kinds())->toBe([Kind::Document, Kind::Person]);
    expect(array_column(PassportFormat::cases(), 'name'))->toBe(['Raw', 'Masked']);
    foreach (['getNationality', 'getBirthDate', 'getExpiryDate', 'isExpired', 'getIssuingOffice', 'getSeries', 'getCheckDigit'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
    foreach (range(0, 9) as $last) {
        expect(Passport::check('C1234567'.$last))->toBeNull();
    }
});

it('matches independently constructed current numeric-subset Faker anchors', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['faker'])->toHaveCount(8)->and($fixture['local_draws'])->toBe(9);
    foreach ($fixture['faker'] as $row) {
        $unexpected = null;
        $observed = null;
        try {
            $number = Passport::fake(seed: $row['seed']);
            $observed = [$number->value(), $number->compact(), $number->format(PassportFormat::Raw),
                $number->format(), (string) $number, $number->jsonSerialize()];
        } catch (Throwable $error) {
            $unexpected = $error::class;
        }
        expect($unexpected)->toBeNull()->and($observed)->toBe([$row['value'], $row['value'], $row['value'],
            $row['value'], $row['value'], $row['value']]);
    }
});

it('preserves the seed and clock contracts without a document date inference', function (): void {
    $hostile = new class ('2026-11-13') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('A structural passport Faker must not inspect the clock.');
        }
    };
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $expected = Passport::fake(seed: $seed)->value();
        expect(Passport::fake(seed: $seed & 0xFFFFFFFF, now: $hostile)->value())->toBe($expected);
        foreach ([new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31')] as $now) {
            expect(Passport::fake(seed: $seed, now: $now)->value())->toBe($expected);
        }
        mt_srand(190465);
        $next = mt_rand();
        mt_srand(190465);
        Passport::fake(seed: $seed);
        expect(mt_rand())->toBe($next);
    }
    mt_srand(190465);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(190465);
    $value = Passport::fake()->value();
    expect(mt_rand())->toBe($next)->and($value)->toBe(Passport::fake(seed: $seed)->value());
});

it('protects national passport storage native serialization errors and sensitive call parameters', function (): void {
    $value = 'C01X0006H';
    foreach ([Passport::parse($value), clone Passport::parse($value)] as $number) {
        ob_start();
        var_dump($number);
        $dump = ob_get_clean();
        foreach ([$dump, print_r($number, true), var_export($number, true)] as $rendered) {
            expect($rendered)->not->toContain($value);
        }
        expect(get_object_vars($number))->toBeEmpty()->and($number->__debugInfo())->toBe([]);
        expect(unserialize(serialize($number))->compact())->toBe($number->compact());
    }
    $class = Passport::class;
    try {
        unserialize('O:'.strlen($class).':"'.$class.'":0:{}', ['allowed_classes' => [$class]]);
        test()->fail('A passport must refuse native unserialization.');
    } catch (LogicException $exception) {
        expect($exception->getMessage())->not->toContain($value);
    }
    foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
        expect((new ReflectionMethod(Passport::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    foreach (['invalidFormat', 'invalidLength', 'inputTooLarge', 'retainedInput'] as $method) {
        expect((new ReflectionMethod(InvalidPassportException::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    $before = ini_set('zend.exception_ignore_args', '0');
    try {
        foreach (['private-german-passport-190465', 'C123456789', str_repeat('C', 129)] as $input) {
            try {
                Passport::parse($input);
                test()->fail('Malformed passport input must throw its safe typed exception.');
            } catch (InvalidPassportException $exception) {
                expect($exception->value)->toBe('[redacted]')->and($exception->getPrevious())->toBeNull();
                foreach ([$exception->getMessage(), (string) $exception, $exception->getTraceAsString(), json_encode($exception, JSON_THROW_ON_ERROR),
                    print_r($exception, true), var_export($exception, true)] as $rendered) {
                    expect($rendered)->not->toContain($input);
                }
                $frames = array_values(array_filter($exception->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Passport::class));
                expect($frames)->not->toBeEmpty()->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $before);
    }
});
