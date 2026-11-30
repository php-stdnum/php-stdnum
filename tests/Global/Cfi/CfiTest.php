<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Cfi;
use Stdnum\Global\CfiFormat;
use Stdnum\Global\InvalidCfiException;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;
use Stdnum\Tests\Global\Cfi\TestVectors;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(Cfi::class))->toBeTrue();
});

it('preserves the official six-letter CFI specimen across its complete value surface', function (): void {
    try {
        $raw = TestVectors::OFFICIAL_EXAMPLE;
        expect(Cfi::check($raw))->toBeNull()->and(Cfi::isValid($raw))->toBeTrue()->and(Cfi::corroboration())->toBe([]);
        foreach ([new Cfi($raw), Cfi::parse($raw), Cfi::tryParse($raw)] as $number) {
            expect($number)->toBeInstanceOf(Cfi::class)->and($number->value)->toBe($raw)
                ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
                ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
                ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
                ->and($number->format())->toBe($raw)->and($number->format(CfiFormat::Raw))->toBe($raw)
                ->and($number->format(CfiFormat::Masked))->toBe('******');
        }
        $reflection = new ReflectionClass(Cfi::class);
        expect($reflection->isFinal())->toBeTrue()->and($reflection->isReadOnly())->toBeTrue()
            ->and(array_map(static fn (UnitEnum $case): string => $case->name, CfiFormat::cases()))->toBe(['Raw', 'Masked']);
    } catch (InvalidCfiException) {
        test()->fail('CFI unexpectedly rejected an input required to succeed by this test.');
    }
});

it('extracts CFI category group and all four attributes as exact textual fields', function (): void {
    try {
        foreach ([['ESVUFR', 'E', 'S', 'VUFR'], ['ESXXXX', 'E', 'S', 'XXXX'], ['MMXXXX', 'M', 'M', 'XXXX'], ['QZAMXY', 'Q', 'Z', 'AMXY']] as [$raw, $category, $group, $attributes]) {
            $number = Cfi::parse($raw);
            expect($number->category())->toBe($category)->and($number->group())->toBe($group)
                ->and($number->attributes())->toBe($attributes)
                ->and($number->category().$number->group().$number->attributes())->toBe($raw);
        }
    } catch (InvalidCfiException) {
        test()->fail('CFI unexpectedly rejected an input required to succeed by this test.');
    }
});

it('keeps CFI lexical acceptance separate from maintained classification and assignment', function (): void {
    try {
        expect(TestVectors::LEXICAL)->toHaveCount(10);
        foreach (TestVectors::LEXICAL as $raw) {
            expect(Cfi::parse($raw)->compact())->toBe($raw)->and(Cfi::check($raw))->toBeNull();
        }
        // X is not a universal category/group unknown and M is context-dependent.
        // A lexical result decodes neither; it must not claim semantic completeness.
        expect(Cfi::parse('XXXXXX')->category())->toBe('X')
            ->and(Cfi::parse('AMMMMM')->attributes())->toBe('MMMM');
        $corpus = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/global-cfi.json');
        expect($corpus)->toHaveCount(16);
        foreach ($corpus as $row) {
            $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
            expect(Cfi::isValid($row['input']))->toBe($row['valid'])->and(Cfi::check($row['input']))->toBe($reason);
        }
    } catch (InvalidCfiException) {
        test()->fail('CFI unexpectedly rejected an input required to succeed by this test.');
    }
});

it('admits every ASCII CFI letter at each position without inventing a checksum', function (): void {
    try {
        $observed = 0;
        foreach (range(0, 5) as $position) {
            foreach (range('A', 'Z') as $character) {
                $raw = substr_replace('ESVUFR', $character, $position, 1);
                expect(Cfi::check($raw))->toBeNull()->and(Cfi::parse($raw)->compact())->toBe($raw);
                $observed++;
            }
        }
        expect($observed)->toBe(156);
    } catch (InvalidCfiException) {
        test()->fail('CFI unexpectedly rejected an input required to succeed by this test.');
    }
});

it('canonicalizes ASCII case and only outer ASCII whitespace for CFI', function (): void {
    try {
        foreach (['esvufr', 'EsVuFr', " \t\n\resvufr\v\f ", "\fESVUFR\n"] as $raw) {
            foreach ([new Cfi($raw), Cfi::parse($raw), Cfi::tryParse($raw)] as $number) {
                expect($number)->toBeInstanceOf(Cfi::class)->and($number->value())->toBe('ESVUFR')
                    ->and($number->compact())->toBe('ESVUFR')->and($number->format())->toBe('ESVUFR')
                    ->and($number->category())->toBe('E')->and($number->group())->toBe('S')
                    ->and($number->attributes())->toBe('VUFR')->and($number->format(CfiFormat::Masked))->toBe('******');
            }
            expect(Cfi::isValid($raw))->toBeTrue()->and(Cfi::check($raw))->toBeNull();
        }
    } catch (InvalidCfiException) {
        test()->fail('CFI unexpectedly rejected an input required to succeed by this test.');
    }
});

it('rejects CFI digits separators Unicode and controls at every position', function (): void {
    try {
        foreach (range(0, 5) as $position) {
            foreach (['0', '9', '-', '/', '.', '*', '_', ' ', "\t", "\n", "\r", "\v", "\f", "\0", 'É', 'ß', 'K', 'Ａ', '١', "\u{00A0}", "\u{200B}"] as $character) {
                // Internal whitespace is invalid; outer whitespace is a supported envelope.
                if (($position === 0 || $position === 5) && in_array($character, [' ', "\t", "\n", "\r", "\v", "\f"], true)) {
                    continue;
                }
                $raw = substr_replace('ESVUFR', $character, $position, 1);
                expect(Cfi::check($raw))->toBe(GenericInvalidReason::InvalidFormat)
                    ->and(Cfi::tryParse($raw))->toBeNull()->and(Cfi::isValid($raw))->toBeFalse();
            }
        }
        foreach (["\0ESVUFR", "ESVUFR\0", "\u{00A0}ESVUFR", "ESVUFR\u{00A0}", 'CFI:ESVUFR', 'E-S-V-U-F-R'] as $raw) {
            expect(Cfi::check($raw))->toBe(GenericInvalidReason::InvalidFormat);
        }
    } catch (InvalidCfiException) {
        test()->fail('CFI unexpectedly rejected an input required to succeed by this test.');
    }
});

it('reports CFI grammar width and raw input bounds in a stable order', function (): void {
    try {
        expect(Cfi::check(''))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Cfi::check(" \t\r\n\v\f"))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Cfi::check('ESVUFR0'))->toBe(GenericInvalidReason::InvalidFormat);
        foreach (range(1, 128) as $width) {
            if ($width !== 6) {
                expect(Cfi::check(str_repeat('A', $width)))->toBe(GenericInvalidReason::InvalidLength);
            }
        }
        foreach ([str_repeat('A', 129), str_repeat(' ', 129), str_repeat(' ', 123).'ESVUFR'] as $raw) {
            expect(Cfi::check($raw))->toBe(InputRejection::TooLarge)->and(Cfi::isValid($raw))->toBeFalse()
                ->and(Cfi::tryParse($raw))->toBeNull();
        }
        expect(Cfi::parse(str_repeat(' ', 122).'ESVUFR')->compact())->toBe('ESVUFR');
    } catch (InvalidCfiException) {
        test()->fail('CFI unexpectedly rejected an input required to succeed by this test.');
    }
});

it('throws safe CFI typed errors for the original input on both throwing paths', function (): void {
    try {
        foreach ([['ESVUFR0', GenericInvalidReason::InvalidFormat], [' esvuf ', GenericInvalidReason::InvalidLength], [str_repeat('x', 129), InputRejection::TooLarge]] as [$raw, $reason]) {
            expect(Cfi::check($raw))->toBe($reason)->and(Cfi::tryParse($raw))->toBeNull()->and(Cfi::isValid($raw))->toBeFalse();
            foreach (['constructor', 'parse'] as $entry) {
                try {
                    $entry === 'constructor' ? new Cfi($raw) : Cfi::parse($raw);
                    test()->fail('Invalid CFI must throw its typed exception.');
                } catch (InvalidCfiException $error) {
                    expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($raw))
                        ->and($error->getMessage())->not->toContain($raw)->and($error->getPrevious())->toBeNull();
                }
            }
        }
    } catch (InvalidCfiException) {
        test()->fail('CFI unexpectedly rejected an input required to succeed by this test.');
    }
});

it('protects CFI inputs and format choices in actual mistyped PHP calls', function (): void {
    try {
        $oldArgs = ini_set('zend.exception_ignore_args', '0');
        $marker = 'private-cfi-938174';
        try {
            foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
                expect((new ReflectionMethod(Cfi::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
                try {
                    $method === '__construct' ? new Cfi([$marker]) : Cfi::$method([$marker]);
                    test()->fail('CFI inputs must be typed strings.');
                } catch (TypeError $error) {
                    expect((string) $error)->not->toContain($marker);
                    $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Cfi::class));
                    expect($frames)->not->toBeEmpty();
                    foreach ($frames as $frame) {
                        expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
            }
            try {
                Cfi::parse('ESVUFR')->format([$marker]);
                test()->fail('CFI format choice must remain typed.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Cfi::class));
                expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        } finally {
            ini_set('zend.exception_ignore_args', $oldArgs);
        }
    } catch (InvalidCfiException) {
        test()->fail('CFI unexpectedly rejected an input required to succeed by this test.');
    }
});

it('qualifies all 72 ordinary-share CFI combinations used by synthetic generation', function (): void {
    try {
        $observed = [];
        foreach (str_split('VNRE') as $voting) {
            foreach (str_split('TU') as $restriction) {
                foreach (str_split('OPF') as $paid) {
                    foreach (str_split('BRN') as $form) {
                        $raw = 'ES'.$voting.$restriction.$paid.$form;
                        expect(Cfi::check($raw))->toBeNull()->and(Cfi::parse($raw)->compact())->toBe($raw);
                        $observed[] = $raw;
                    }
                }
            }
        }
        expect(array_unique($observed))->toHaveCount(72);
    } catch (InvalidCfiException) {
        test()->fail('CFI unexpectedly rejected an input required to succeed by this test.');
    }
});

it('matches independent CFI synthetic seeds within the qualified ordinary-share subset', function (): void {
    try {
        expect(is_subclass_of(Cfi::class, Fakeable::class))->toBeTrue()->and(TestVectors::FAKER)->toHaveCount(11);
        foreach (TestVectors::FAKER as $seed => $expected) {
            $number = Cfi::fake(seed: $seed);
            expect($number)->toBeInstanceOf(Cfi::class)->and($number::class)->toBe(Cfi::class)
                ->and($number->compact())->toBe($expected)->and(Cfi::check($number->compact()))->toBeNull()
                ->and(preg_match('/\AES[VNRE][TU][OPF][BRN]\z/D', $number->compact()))->toBe(1)
                ->and(Cfi::fake($seed)->compact())->toBe($expected)
                ->and(Cfi::fake(seed: $seed & 0xFFFFFFFF)->compact())->toBe($expected);
        }
    } catch (InvalidCfiException) {
        test()->fail('CFI unexpectedly rejected an input required to succeed by this test.');
    }
});

it('ignores CFI Faker clocks and accepts named or positional clock arguments', function (): void {
    try {
        $hostileClock = new class ('2026-11-12') extends DateTimeImmutable {
            public function format(string $format): string
            {
                throw new LogicException('CFI generation must not inspect dates.');
            }

            public function getTimestamp(): int
            {
                throw new LogicException('CFI generation must not inspect timestamps.');
            }

            public function setTimezone(DateTimeZone $timezone): static
            {
                throw new LogicException('CFI generation must not normalize clocks.');
            }
        };
        foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $hostileClock] as $now) {
            expect(Cfi::fake(seed: 42, now: $now)->compact())->toBe('ESRTFN')
                ->and(Cfi::fake(42, $now)->compact())->toBe('ESRTFN');
        }
    } catch (InvalidCfiException) {
        test()->fail('CFI unexpectedly rejected an input required to succeed by this test.');
    }
});

it('preserves global MT for explicit CFI seeds and uses one omitted-seed draw', function (): void {
    try {
        foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            mt_srand(712349);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(712349);
            Cfi::fake(seed: $seed);
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
        }
        foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
            mt_srand(712349);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(712349);
            $number = Cfi::fake(...$arguments);
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($number->compact())->toBe(Cfi::fake(seed: $seed)->compact());
        }
    } catch (InvalidCfiException) {
        test()->fail('CFI unexpectedly rejected an input required to succeed by this test.');
    }
});

it('types and protects CFI Faker arguments before randomness is consumed', function (): void {
    try {
        $oldArgs = ini_set('zend.exception_ignore_args', '0');
        $marker = 'private-cfi-faker-731849';
        try {
            $method = new ReflectionMethod(Cfi::class, 'fake');
            expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()->and((string) $method->getReturnType())->toBe('static');
            $parameters = $method->getParameters();
            expect(array_column($parameters, 'name'))->toBe(['seed', 'now']);
            foreach ($parameters as $index => $parameter) {
                expect((string) $parameter->getType())->toBe(['?int', '?DateTimeImmutable'][$index])
                    ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull()
                    ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            }
            foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
                mt_srand(712349);
                $expected = mt_rand();
                mt_srand(712349);
                try {
                    Cfi::fake(...$arguments);
                    test()->fail('CFI Faker argument types must be enforced.');
                } catch (TypeError $error) {
                    expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                    $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Cfi::class));
                    expect($frames)->toHaveCount(1);
                    foreach ($frames[0]['args'] as $argument) {
                        expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $oldArgs);
        }
    } catch (InvalidCfiException) {
        test()->fail('CFI unexpectedly rejected an input required to succeed by this test.');
    }
});
