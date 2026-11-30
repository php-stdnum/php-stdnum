<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\SE\InvalidOrgnrException;
use Stdnum\SE\Orgnr;
use Stdnum\SE\OrgnrFormat;
use Stdnum\SE\Personnummer;
use Stdnum\SE\Samordningsnummer;
use Stdnum\SE\Vat;
use Stdnum\Support\Redact;

beforeEach(function (): void {
    // Before production exists, each test fails as a genuine assertion.
    expect(class_exists(Orgnr::class))->toBeTrue();
});

it('preserves independent synthetic Swedish organisation specimens across the complete value surface', function (): void {
    try {
        $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        expect($fixture['examples'])->toHaveCount(3);
        foreach ($fixture['examples'] as $row) {
            $raw = $row;
            foreach ([new Orgnr($raw), Orgnr::parse($raw), Orgnr::tryParse($raw)] as $number) {
                expect($number)->toBeInstanceOf(Orgnr::class)->and($number->value)->toBe($raw)
                    ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
                    ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
                    ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
                    ->and($number->format())->toBe($raw)->and($number->format(OrgnrFormat::Raw))->toBe($raw);
            }
            expect(Orgnr::check($raw))->toBeNull()->and(Orgnr::isValid($raw))->toBeTrue();
        }
        $class = new ReflectionClass(Orgnr::class);
        expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue()
            ->and(Orgnr::corroboration())->toBe([Corroboration::Checksum]);
    } catch (InvalidOrgnrException) {
        test()->fail('Orgnr unexpectedly rejected a source-backed success case.');
    }
});

it('returns textual Swedish organisation body and control fields including leading zeros', function (): void {
    try {
        foreach ([['0020000006', '002000000', '6'], ['1234567897', '123456789', '7'], ['9999999999', '999999999', '9']] as [$raw, $body, $control]) {
            $number = Orgnr::parse($raw);
            expect($number->getBody())->toBe($body)->and($number->getCheckDigit())->toBe($control)
                ->and($number->getBody().$number->getCheckDigit())->toBe($raw);
        }
    } catch (InvalidOrgnrException) {
        test()->fail('Orgnr unexpectedly rejected a source-backed success case.');
    }
});

it('normalizes the distinct ten digit and source qualified 16 prefixed Orgnr presentations', function (): void {
    try {
        foreach (['0020000006', '002000-0006', '160020000006', '16002000-0006'] as $raw) {
            foreach (['', ' ', "\t\r\n\v\f "] as $envelope) {
                $input = $envelope.$raw.$envelope;
                expect(Orgnr::parse($input)->compact())->toBe('0020000006')->and(Orgnr::check($input))->toBeNull();
            }
        }
        $number = Orgnr::parse('0020000006');
        expect($number->format(OrgnrFormat::Separated))->toBe('002000-0006')
            ->and($number->format(OrgnrFormat::Long))->toBe('160020000006')
            ->and(array_map(static fn (UnitEnum $format): string => $format->name, OrgnrFormat::cases()))->toBe(['Raw', 'Masked', 'Separated', 'Long']);
        foreach (OrgnrFormat::cases() as $format) {
            if ($format !== OrgnrFormat::Masked) {
                expect(Orgnr::parse($number->format($format))->value())->toBe('0020000006');
            }
        }
    } catch (InvalidOrgnrException) {
        test()->fail('Orgnr unexpectedly rejected a source-backed success case.');
    }
});

it('masks every digit of both ordinary and 16 prefixed Orgnr inputs', function (): void {
    try {
        foreach (['0020000006', '1234567897', '16002000-0006', '161234567897'] as $raw) {
            expect(Orgnr::parse($raw)->format(OrgnrFormat::Masked))->toBe('**********');
        }
    } catch (InvalidOrgnrException) {
        test()->fail('Orgnr unexpectedly rejected a source-backed success case.');
    }
});

it('enforces the third Orgnr digit independently from a valid checksum', function (): void {
    try {
        $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        expect($fixture['thirds'])->toHaveCount(10);
        foreach ($fixture['thirds'] as $third => $raw) {
            foreach ([$raw, '16'.$raw] as $input) {
                $reason = $third < 2 ? GenericInvalidReason::InvalidComponent : null;
                expect(Orgnr::check($input))->toBe($reason)->and(Orgnr::isValid($input))->toBe($third >= 2);
            }
        }
    } catch (InvalidOrgnrException) {
        test()->fail('Orgnr unexpectedly rejected a source-backed success case.');
    }
});

it('does not invent a leading digit allocation ban or infer organisation legal form', function (): void {
    try {
        $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        expect($fixture['leading'])->toHaveCount(10);
        foreach ($fixture['leading'] as $leading => $raw) {
            expect(Orgnr::check($raw))->toBeNull()->and(Orgnr::parse($raw)->value()[0])->toBe((string) $leading);
        }
        expect(method_exists(Orgnr::class, 'getLegalForm'))->toBeFalse();
    } catch (InvalidOrgnrException) {
        test()->fail('Orgnr unexpectedly rejected a source-backed success case.');
    }
});

it('checks all ten Orgnr controls with independent complete number congruences', function (): void {
    try {
        $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        expect($fixture['controls'])->toHaveCount(10);
        foreach ($fixture['controls'] as $control => $raw) {
            expect(substr($raw, -1))->toBe((string) $control)->and(Orgnr::check($raw))->toBeNull();
            foreach (range(0, 9) as $other) {
                $mutated = substr($raw, 0, 9).$other;
                $reason = $other === $control ? null : GenericInvalidReason::InvalidChecksum;
                expect(Orgnr::check($mutated))->toBe($reason)
                    ->and(Orgnr::check('16'.$mutated))->toBe($reason);
            }
        }
    } catch (InvalidOrgnrException) {
        test()->fail('Orgnr unexpectedly rejected a source-backed success case.');
    }
});

it('distinguishes Swedish organisations from personal coordination and VAT identities', function (): void {
    try {
        $now = new DateTimeImmutable('2026-11-12T12:00:00Z');
        // Independently constructed, no real person is represented or queried.
        $personal = '0001010016';
        $coordination = '0001610013';
        expect(Personnummer::isValid($personal, now: $now))->toBeTrue()
            ->and(Samordningsnummer::isValid($coordination, now: $now))->toBeTrue();
        foreach ([$personal, $coordination] as $raw) {
            expect(Orgnr::check($raw))->toBe(GenericInvalidReason::InvalidComponent);
        }
        expect(Orgnr::check('1234567897'))->toBeNull()->and(Vat::isValid('SE123456789701'))->toBeTrue();
        foreach (['SE123456789701', '123456789701', '123456-7897 01', 'SE1234567897', '191234567897', '201234567897'] as $raw) {
            expect(Orgnr::isValid($raw))->toBeFalse()->and(Orgnr::tryParse($raw))->toBeNull();
        }
        expect(Personnummer::isValid('1234567897', now: $now))->toBeFalse()
            ->and(Samordningsnummer::isValid('1234567897', now: $now))->toBeFalse();
    } catch (InvalidOrgnrException) {
        test()->fail('Orgnr unexpectedly rejected a source-backed success case.');
    }
});

it('rejects Orgnr Unicode controls misplaced separators and malformed prefix spellings', function (): void {
    try {
        foreach (['', '-', '+', '123456+7897', '16123456+7897', '20-21007897', '20210-07897', '123456--7897', '16-1234567897', '123456 7897', '20 21007897', "123456\t7897", "123456\n7897", "123456\r7897", "123456\v7897", "123456\f7897", "123456\07897", "\0".'1234567897', '1234567897'."\0", "\u{00A0}1234567897", "1234567897\u{00A0}", '１２３４５６７８９７', '١٢٣٤٥٦٧٨٩٧', '123456–7897', 'SE1234567897', 'ORG:1234567897', '171234567897', '191234567897', '201234567897'] as $raw) {
            expect(Orgnr::check($raw))->toBe(GenericInvalidReason::InvalidFormat)->and(Orgnr::tryParse($raw))->toBeNull()
                ->and(Orgnr::isValid($raw))->toBeFalse();
        }
        foreach (range(0, 9) as $position) {
            foreach (['A', '/', '.', '*', "\0", '９', '١'] as $character) {
                expect(Orgnr::check(substr_replace('1234567897', $character, $position, 1)))->toBe(GenericInvalidReason::InvalidFormat);
            }
        }
    } catch (InvalidOrgnrException) {
        test()->fail('Orgnr unexpectedly rejected a source-backed success case.');
    }
});

it('reports Orgnr alphabet before length then component before checksum with an original input bound', function (): void {
    try {
        foreach (range(1, 128) as $width) {
            if (! in_array($width, [10, 12], true)) {
                expect(Orgnr::check(str_repeat('2', $width)))->toBe(GenericInvalidReason::InvalidLength);
            }
        }
        expect(Orgnr::check('123456789A0'))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Orgnr::check('0000000001'))->toBe(GenericInvalidReason::InvalidComponent)
            ->and(Orgnr::parse(str_repeat(' ', 118).'0020000006')->value())->toBe('0020000006');
        foreach ([str_repeat(' ', 119).'0020000006', str_repeat('2', 129), str_repeat(' ', 129)] as $raw) {
            expect(Orgnr::check($raw))->toBe(InputRejection::TooLarge)->and(Orgnr::isValid($raw))->toBeFalse()->and(Orgnr::tryParse($raw))->toBeNull();
        }
    } catch (InvalidOrgnrException) {
        test()->fail('Orgnr unexpectedly rejected a source-backed success case.');
    }
});

it('preserves Orgnr typed reasons and redacts the original input on both throwing entry points', function (): void {
    try {
        foreach ([['123456+7897', GenericInvalidReason::InvalidFormat], [' 123456789 ', GenericInvalidReason::InvalidLength], [' 0000000001 ', GenericInvalidReason::InvalidComponent], [' 1234567890 ', GenericInvalidReason::InvalidChecksum], [str_repeat('x', 129), InputRejection::TooLarge]] as [$raw, $reason]) {
            foreach (['constructor', 'parse'] as $entry) {
                try {
                    $entry === 'constructor' ? new Orgnr($raw) : Orgnr::parse($raw);
                    test()->fail('Invalid Orgnr must throw its typed exception.');
                } catch (InvalidOrgnrException $error) {
                    expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($raw))
                        ->and($error->getMessage())->not->toContain($raw)->and($error->getPrevious())->toBeNull();
                }
            }
            expect(Orgnr::check($raw))->toBe($reason)->and(Orgnr::isValid($raw))->toBeFalse()->and(Orgnr::tryParse($raw))->toBeNull();
        }
    } catch (InvalidOrgnrException) {
        test()->fail('Orgnr unexpectedly rejected a source-backed success case.');
    }
});

it('marks Orgnr input format and Faker argument frames sensitive under mistyped calls', function (): void {
    try {
        $oldArgs = ini_set('zend.exception_ignore_args', '0');
        $marker = 'private-orgnr-731842';
        try {
            foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
                expect((new ReflectionMethod(Orgnr::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
                try {
                    $method === '__construct' ? new Orgnr([$marker]) : Orgnr::$method([$marker]);
                    test()->fail('Orgnr inputs must be typed strings.');
                } catch (TypeError $error) {
                    expect((string) $error)->not->toContain($marker);
                    foreach ($error->getTrace() as $frame) {
                        if (($frame['class'] ?? '') === Orgnr::class) {
                            expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                        }
                    }
                }
            }
            try {
                Orgnr::parse('0020000006')->format([$marker]);
                test()->fail('Orgnr format must remain a typed enum.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
            }
            foreach (['seed', 'now'] as $argument) {
                try {
                    Orgnr::fake(...[$argument => [$marker]]);
                    test()->fail('Orgnr Faker must enforce argument types.');
                } catch (TypeError $error) {
                    expect((string) $error)->not->toContain($marker);
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $oldArgs);
        }
    } catch (InvalidOrgnrException) {
        test()->fail('Orgnr unexpectedly rejected a source-backed success case.');
    }
});

it('matches independent Orgnr Faker expectations covering every third and control digit', function (): void {
    try {
        $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        expect($fixture['rows'])->toHaveCount(73)->and(is_subclass_of(Orgnr::class, Fakeable::class))->toBeTrue();
        foreach ($fixture['rows'] as $row) {
            $number = Orgnr::fake(seed: $row['seed']);
            expect($number::class)->toBe(Orgnr::class)->and($number->compact())->toBe($row['value'])
                ->and(Orgnr::fake($row['seed'])->compact())->toBe($row['value'])
                ->and(Orgnr::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact())->toBe($row['value'])
                ->and(Orgnr::check($number->compact()))->toBeNull();
            // A separate decimal-product oracle, independent of production Luhn.
            $total = 0;
            foreach (str_split($number->compact()) as $i => $digit) {
                $total += array_sum(str_split((string) ((int) $digit * ($i % 2 === 0 ? 2 : 1))));
            }
            expect($total % 10)->toBe(0)->and((int) $number->compact()[2])->toBeGreaterThanOrEqual(2);
        }
    } catch (InvalidOrgnrException) {
        test()->fail('Orgnr unexpectedly rejected a source-backed success case.');
    }
});

it('ignores Orgnr Faker reference clocks without inspecting hostile dates', function (): void {
    try {
        $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
        $expected = array_values(array_filter($fixture['rows'], static fn (array $row): bool => $row['seed'] === 42))[0]['value'];
        $hostile = new class ('2026-11-12') extends DateTimeImmutable {
            public function format(string $format): string
            {
                throw new LogicException('Undated organisation construction must ignore clocks.');
            }

            public function getTimestamp(): int
            {
                throw new LogicException('Undated organisation construction must ignore clocks.');
            }

            public function setTimezone(DateTimeZone $timezone): static
            {
                throw new LogicException('Undated organisation construction must ignore clocks.');
            }
        };
        foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $hostile] as $now) {
            expect(Orgnr::fake(seed: 42, now: $now)->compact())->toBe($expected)->and(Orgnr::fake(42, $now)->compact())->toBe($expected);
        }
    } catch (InvalidOrgnrException) {
        test()->fail('Orgnr unexpectedly rejected a source-backed success case.');
    }
});

it('preserves global MT on explicit Orgnr seeds and consumes one omitted seed draw', function (): void {
    try {
        foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            mt_srand(731842);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(731842);
            Orgnr::fake(seed: $seed);
            expect([mt_rand(), mt_rand()])->toBe($expected);
        }
        foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
            mt_srand(731842);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(731842);
            $number = Orgnr::fake(...$arguments);
            expect([mt_rand(), mt_rand()])->toBe($expected)->and($number->compact())->toBe(Orgnr::fake(seed: $seed)->compact());
        }
        $method = new ReflectionMethod(Orgnr::class, 'fake');
        expect((string) $method->getReturnType())->toBe('static')->and(array_column($method->getParameters(), 'name'))->toBe(['seed', 'now']);
        foreach ($method->getParameters() as $parameter) {
            expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull()
                ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        }
    } catch (InvalidOrgnrException) {
        test()->fail('Orgnr unexpectedly rejected a source-backed success case.');
    }
});
