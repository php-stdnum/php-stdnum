<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\AU\InvalidPassportException;
use Stdnum\AU\Passport;
use Stdnum\AU\PassportFormat;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Iso;
use Stdnum\Kind;

beforeEach(function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
});

it('exposes an independent sensitive Australian document identity without allocation or document validity inference', function (): void {
    $class = new ReflectionClass(Passport::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue()
        ->and($class->getProperties(ReflectionProperty::IS_PUBLIC))->toBeEmpty();
    foreach ([Detectable::class, SensitiveIdentifier::class, Fakeable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    $attribute = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($attribute->id)->toBe('au.passport')->and($attribute->iso)->toBe(Iso::AU)
        ->and($attribute->kinds())->toBe([Kind::Document, Kind::Person])
        ->and(Passport::corroboration())->toBe([])
        ->and(array_column(PassportFormat::cases(), 'name'))->toBe(['Raw', 'Masked']);
    foreach (['verify', 'getIssueDate', 'getExpiryDate', 'getNationality', 'getSeries', 'getCheckDigit'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('preserves the APO illustrative number and independently constructed one and two letter envelopes', function (): void {
    // APO online-renewal illustrative specimen; every other value is synthetic.
    // AGDIS Schedule 3 table 26 and Victoria's Australian-passport guide qualify
    // the envelope. Neither publishes prefix allocation or a serial checksum.
    foreach (['PA1234567', 'A0000000', 'Z9999999', 'D0123456', 'AA0000000', 'ZZ9999999', 'PA0000000', 'PO0000001'] as $value) {
        $unexpected = null;
        $observed = [];
        try {
            $observed[] = [Passport::check($value), Passport::isValid($value)];
            foreach ([new Passport($value), Passport::parse($value), Passport::tryParse($value)] as $number) {
                $mask = str_repeat('*', strlen($value));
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

it('accepts every alphabetic position without importing an unsupported historical prefix whitelist', function (): void {
    foreach (range('A', 'Z') as $letter) {
        foreach ([$letter.'0123456', $letter.'A0123456', 'P'.$letter.'0123456'] as $value) {
            $unexpected = null;
            $observed = null;
            try {
                $observed = [Passport::check($value), Passport::parse($value)->value()];
            } catch (Throwable $error) {
                $unexpected = $error::class;
            }
            expect($unexpected)->toBeNull()->and($observed)->toBe([null, $value]);
        }
    }
    foreach (range(0, 6) as $position) {
        foreach (range(0, 9) as $digit) {
            $value = 'PA'.substr_replace('0123456', (string) $digit, $position, 1);
            expect(Passport::parse($value)->compact())->toBe($value);
        }
    }
});

it('rejects unsupported widths characters and shapes through all nonthrowing boundaries', function (): void {
    $cases = [
        ['', GenericInvalidReason::InvalidFormat],
        ['pa1234567', GenericInvalidReason::InvalidFormat],
        ['pA1234567', GenericInvalidReason::InvalidFormat],
        ['PA１２３４５６７', GenericInvalidReason::InvalidFormat],
        ['PA١٢٣٤٥٦٧', GenericInvalidReason::InvalidFormat],
        ['PÄ1234567', GenericInvalidReason::InvalidFormat],
        ['PA123456<', GenericInvalidReason::InvalidFormat],
        ['P1A234567', GenericInvalidReason::InvalidFormat],
        ['12345678', GenericInvalidReason::InvalidFormat],
        ['123456789', GenericInvalidReason::InvalidFormat],
        ['A12345678', GenericInvalidReason::InvalidFormat],
        ['PPP123456', GenericInvalidReason::InvalidFormat],
        ['PA12345A7', GenericInvalidReason::InvalidFormat],
        ['P', GenericInvalidReason::InvalidLength],
        ['PA12345', GenericInvalidReason::InvalidLength],
        ['PA12345678', GenericInvalidReason::InvalidLength],
        [str_repeat('A', 128), GenericInvalidReason::InvalidLength],
        [str_repeat('A', 129), InputRejection::TooLarge],
        [str_repeat('x ', 65), InputRejection::TooLarge],
    ];
    foreach ([' ', "\t", "\n", "\r", "\v", "\f", "\0", "\x7f", "\xc2\xa0", "\xe2\x80\x8b"] as $space) {
        $cases[] = [$space.'PA1234567', GenericInvalidReason::InvalidFormat];
        $cases[] = ['PA1234567'.$space, GenericInvalidReason::InvalidFormat];
        $cases[] = ['PA123'.$space.'4567', GenericInvalidReason::InvalidFormat];
    }
    foreach (['PA-1234567', 'PA.1234567', 'AU:PA1234567', 'P<AUS'.str_repeat('<', 39)."\n".str_repeat('<', 44)] as $input) {
        $cases[] = [$input, GenericInvalidReason::InvalidFormat];
    }
    foreach ($cases as [$input, $reason]) {
        $unexpected = null;
        $observed = null;
        try {
            $observed = [Passport::check($input), Passport::isValid($input), Passport::tryParse($input)];
        } catch (Throwable $error) {
            $unexpected = $error::class;
        }
        expect($unexpected)->toBeNull()->and($observed)->toBe([$reason, false, null]);
    }
});

it('retains only redacted input with the same typed reason on every throwing entry point', function (): void {
    foreach ([['private-au-passport-3941', GenericInvalidReason::InvalidFormat], ['PA123456', GenericInvalidReason::InvalidFormat],
        ['PA12345', GenericInvalidReason::InvalidLength], [str_repeat('7', 129), InputRejection::TooLarge]] as [$input, $reason]) {
        foreach ([static fn () => new Passport($input), static fn () => Passport::parse($input)] as $call) {
            $caught = null;
            try {
                $call();
            } catch (Throwable $error) {
                $caught = $error;
            }
            expect($caught)->toBeInstanceOf(InvalidPassportException::class);
            expect($caught->reason)->toBe($reason)->and($caught->value)->toBe('[redacted]')->and($caught->getPrevious())->toBeNull();
            foreach ([$caught->getMessage(), json_encode($caught, JSON_THROW_ON_ERROR), print_r($caught, true), var_export($caught, true)] as $rendered) {
                expect($rendered)->not->toContain($input);
            }
        }
    }
});

it('preserves canonical representations and conceals diagnostic output', function (): void {
    foreach (['D0123456', 'PA0123456'] as $value) {
        foreach ([Passport::parse($value), clone Passport::parse($value)] as $number) {
            expect($number->format())->toBe($number->compact())
                ->and((string) $number)->toBe($number->compact())
                ->and($number->jsonSerialize())->toBe($number->compact())
                ->and(get_object_vars($number))->toBeEmpty();
            ob_start();
            var_dump($number);
            $dump = ob_get_clean();
            foreach ([$dump, print_r($number, true), var_export($number, true)] as $rendered) {
                expect($rendered)->not->toContain($value)->and($rendered)->not->toContain('0123456');
            }
            expect(unserialize(serialize($number)))->toEqual($number);
        }
    }
    $class = Passport::class;
    $marker = 'private-au-passport-payload-3941';
    $payload = 'O:'.strlen($class).':"'.$class.'":1:{s:6:"secret";s:'.strlen($marker).':"'.$marker.'";}';
    $caught = null;
    try {
        unserialize($payload, ['allowed_classes' => [$class]]);
    } catch (Throwable $error) {
        $caught = $error;
    }
    expect($caught)->toBeInstanceOf(LogicException::class)->and((string) $caught)->not->toContain($marker);
});

it('redacts actual native error traces and marks every input bearing entry point sensitive', function (): void {
    $before = ini_set('zend.exception_ignore_args', '0');
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check', 'format', '__unserialize', 'fake'] as $method) {
            foreach ((new ReflectionMethod(Passport::class, $method))->getParameters() as $parameter) {
                expect($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            }
        }
        foreach (['invalidFormat', 'invalidLength', 'inputTooLarge', 'retainedInput'] as $method) {
            expect((new ReflectionMethod(InvalidPassportException::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        }
        foreach (['parse', 'tryParse', 'isValid', 'check'] as $method) {
            $caught = null;
            try {
                Passport::$method(['private-au-passport-input-3941']);
            } catch (Throwable $error) {
                $caught = $error;
            }
            expect($caught)->toBeInstanceOf(TypeError::class)->and((string) $caught)->not->toContain('private-au-passport-input-3941');
            $frames = array_values(array_filter($caught->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Passport::class));
            expect($frames)->not->toBeEmpty()->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
        $caught = null;
        try {
            Passport::parse('private-au-passport-input-3941');
        } catch (Throwable $error) {
            $caught = $error;
        }
        expect($caught)->toBeInstanceOf(InvalidPassportException::class)->and((string) $caught)->not->toContain('private-au-passport-input-3941');
        $seen = 0;
        foreach ($caught->getTrace() as $frame) {
            if (str_starts_with($frame['class'] ?? '', 'Stdnum\\') && isset($frame['args'][0])) {
                $seen++;
                expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        }
        expect($seen)->toBeGreaterThan(0);
    } finally {
        ini_set('zend.exception_ignore_args', $before);
    }
});

it('constructs the fixed PA sampling subset from eight independent pre-code seven-draw seed anchors', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['prefix_policy'])->toBe('PA')
        ->and($fixture['local_draws'])->toBe(7)->and($fixture['faker'])->toHaveCount(8);
    foreach ($fixture['faker'] as $row) {
        expect($row['draws_u32'])->toHaveCount(7);
        $unexpected = null;
        $observed = null;
        try {
            $number = Passport::fake(seed: $row['seed']);
            $observed = [$number->value(), $number->compact(), $number->format(PassportFormat::Raw),
                $number->format(), (string) $number, json_encode($number, JSON_THROW_ON_ERROR)];
        } catch (Throwable $error) {
            $unexpected = $error::class;
        }
        expect($unexpected)->toBeNull()->and($observed)->toBe([$row['value'], $row['value'], $row['value'],
            $row['value'], $row['value'], json_encode($row['value'], JSON_THROW_ON_ERROR)]);
        expect(Passport::fake($row['seed'] & 0xFFFFFFFF)->value())->toBe($row['value']);
    }
});

it('preserves the established global MT seed contract and ignores supplied clocks', function (): void {
    foreach ([0, 42, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(3941);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(3941);
        Passport::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null]] as $arguments) {
        mt_srand(3941);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(3941);
        $number = Passport::fake(...$arguments);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($number->value())->toBe(Passport::fake(seed: $seed)->value());
    }
    $hostile = new class ('2026-11-13') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('Synthetic passport generation must not inspect the clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('Synthetic passport generation must not inspect the timestamp.');
        }
    };
    $expected = Passport::fake(seed: 42)->value();
    foreach ([null, new DateTimeImmutable('1800-01-01 UTC'), new DateTimeImmutable('@'.PHP_INT_MAX), $hostile] as $now) {
        expect(Passport::fake(seed: 42, now: $now)->value())->toBe($expected);
    }
});
