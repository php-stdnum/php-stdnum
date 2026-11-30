<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidMicException;
use Stdnum\Global\Mic;
use Stdnum\Global\MicFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;
use Stdnum\Tests\Global\Mic\TestVectors;
use Stdnum\Tests\RO\Cnp\TestVectors as RngVectors;

beforeEach(function (): void {
    // The source-first RED is an assertion, not an undefined-class failure.
    expect(class_exists(Mic::class))->toBeTrue();
});

it('retains MIC textual representations immutable identity and complete masking', function (): void {
    try {
        $raw = '360T';
        foreach ([new Mic($raw), Mic::parse($raw), Mic::tryParse($raw)] as $number) {
            expect($number)->toBeInstanceOf(Mic::class)->and($number->value)->toBe($raw)
                ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
                ->and($number->code())->toBe($raw)->and((string) $number)->toBe($raw)
                ->and($number->jsonSerialize())->toBe($raw)->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"360T"')
                ->and($number->format())->toBe($raw)->and($number->format(MicFormat::Raw))->toBe($raw)
                ->and($number->format(MicFormat::Masked))->toBe('****');
        }
        $reflection = new ReflectionClass(Mic::class);
        expect($reflection->isFinal())->toBeTrue()->and($reflection->isReadOnly())->toBeTrue()
            ->and(array_map(static fn (UnitEnum $format): string => $format->name, MicFormat::cases()))->toBe(['Raw', 'Masked']);
    } catch (InvalidMicException $error) {
        $reason = $error->reason instanceof BackedEnum ? $error->reason->value : get_debug_type($error->reason);
        test()->fail('Expected MIC success or a nonthrowing probe; unexpected typed rejection: '.$reason);
    }
});

it('accepts the RA fictional operating and segment illustrations and issued digit-bearing specimens', function (): void {
    try {
        expect(TestVectors::FICTIONAL)->toHaveCount(2)->and(TestVectors::REGISTER_SPECIMENS)->toHaveCount(8);
        foreach ([...TestVectors::FICTIONAL, ...TestVectors::REGISTER_SPECIMENS, ...TestVectors::LEXICAL] as $raw) {
            expect(Mic::check($raw))->toBeNull()->and(Mic::isValid($raw))->toBeTrue()
                ->and(Mic::parse($raw)->compact())->toBe($raw)->and(Mic::tryParse($raw)?->code())->toBe($raw);
        }
    } catch (InvalidMicException $error) {
        $reason = $error->reason instanceof BackedEnum ? $error->reason->value : get_debug_type($error->reason);
        test()->fail('Expected MIC success or a nonthrowing probe; unexpected typed rejection: '.$reason);
    }
});

it('admits every authority alphabet character at every MIC position without inventing a check character', function (): void {
    try {
        $rows = 0;
        foreach (range(0, 3) as $position) {
            foreach (str_split('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ') as $character) {
                $raw = substr_replace('A0Z9', $character, $position, 1);
                expect(Mic::parse($raw)->code())->toBe($raw)->and(Mic::check($raw))->toBeNull()
                    ->and(Mic::parse($raw)->format(MicFormat::Masked))->toBe('****');
                $rows++;
            }
        }
        expect($rows)->toBe(144)->and(Mic::corroboration())->toBe([]);
    } catch (InvalidMicException $error) {
        $reason = $error->reason instanceof BackedEnum ? $error->reason->value : get_debug_type($error->reason);
        test()->fail('Expected MIC success or a nonthrowing probe; unexpected typed rejection: '.$reason);
    }
});

it('canonicalizes only ASCII case and surrounding ASCII whitespace as a library convenience', function (): void {
    try {
        // The RA publishes uppercase syntax. Folding and outer trim are explicit
        // library conveniences, not claims that the RA assigns lowercase MICs.
        foreach ([
            ['xnas', 'XNAS'], ['xTk1', 'XTK1'], ['24eX', '24EX'], ['0o1i', '0O1I'],
            [" \t\n\r\v\fxnas\f\v\r\n\t ", 'XNAS'],
            [str_repeat(' ', 124).'xnas', 'XNAS'],
        ] as [$input, $expected]) {
            expect(Mic::parse($input)->value())->toBe($expected)->and(Mic::tryParse($input)?->code())->toBe($expected)
                ->and(Mic::check($input))->toBeNull()->and(Mic::isValid($input))->toBeTrue();
        }
    } catch (InvalidMicException $error) {
        $reason = $error->reason instanceof BackedEnum ? $error->reason->value : get_debug_type($error->reason);
        test()->fail('Expected MIC success or a nonthrowing probe; unexpected typed rejection: '.$reason);
    }
});

it('rejects malformed MIC input and preserves safe typed original input failures', function (): void {
    try {
        $format = GenericInvalidReason::InvalidFormat;
        $length = GenericInvalidReason::InvalidLength;
        foreach ([
            ['', $format], [" \t\n\r\v\f", $format], ['A', $length], ['ABC', $length], ['ABCDE', $length],
            [str_repeat('A', 128), $length],
            ['XN-YS', $format], ['X_NY', $format], ['XN Y', $format], ["X\tNYS", $format], ["XN\nYS", $format],
            ['XNY/', $format], ['XN.Y', $format], ['XN*S', $format], ["XNYS\0", $format], ["\0XNYS", $format],
            ["XNYS\u{00A0}", $format], ["\u{2003}XNYS", $format], ["ＸNYS", $format], ['XΝYS', $format],
            ['٣60T', $format], ['３60T', $format], ['XÄYS', $format], ["XNYS\xFF", $format],
            [str_repeat(' ', 125).'xnas', InputRejection::TooLarge],
            [str_repeat('-', 129), InputRejection::TooLarge],
        ] as [$input, $reason]) {
            expect(Mic::check($input))->toBe($reason)->and(Mic::isValid($input))->toBeFalse()->and(Mic::tryParse($input))->toBeNull();
            foreach (['constructor', 'parse'] as $entry) {
                try {
                    $entry === 'constructor' ? new Mic($input) : Mic::parse($input);
                    test()->fail('Malformed MIC input must throw InvalidMicException.');
                } catch (InvalidMicException $error) {
                    expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($input))
                        ->and($error->getPrevious())->toBeNull();
                    if (strlen($input) > 3) {
                        expect($error->getMessage())->not->toContain($input);
                    }
                }
            }
        }
    } catch (InvalidMicException $error) {
        $reason = $error->reason instanceof BackedEnum ? $error->reason->value : get_debug_type($error->reason);
        test()->fail('Expected MIC success or a nonthrowing probe; unexpected typed rejection: '.$reason);
    }
});

it('refuses forbidden ASCII and Unicode characters at all four MIC positions', function (): void {
    try {
        foreach (range(0, 3) as $position) {
            foreach (["\0", '-', '_', '/', '.', ' ', "\t", "\n", 'É', 'Ⅰ', '０', '١'] as $character) {
                // Prefix/suffix spaces are deliberately valid convenience input;
                // replacing an existing character still leaves a short code.
                $raw = substr_replace('XNAS', $character, $position, 1);
                $reason = in_array($character, [' ', "\t", "\n"], true) && in_array($position, [0, 3], true)
                    ? GenericInvalidReason::InvalidLength : GenericInvalidReason::InvalidFormat;
                expect(Mic::check($raw))->toBe($reason);
            }
        }
    } catch (InvalidMicException $error) {
        $reason = $error->reason instanceof BackedEnum ? $error->reason->value : get_debug_type($error->reason);
        test()->fail('Expected MIC success or a nonthrowing probe; unexpected typed rejection: '.$reason);
    }
});

it('protects MIC input and format parameters before PHP type errors', function (): void {
    try {
        $oldArgs = ini_set('zend.exception_ignore_args', '0');
        $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
        $marker = 'private-mic-input-648209';
        try {
            foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
                expect((new ReflectionMethod(Mic::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
                try {
                    $method === '__construct' ? new Mic([$marker]) : Mic::$method([$marker]);
                    test()->fail('MIC public input is a typed string.');
                } catch (TypeError $error) {
                    expect((string) $error)->not->toContain($marker);
                    $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Mic::class));
                    expect($frames)->not->toBeEmpty();
                    foreach ($frames as $frame) {
                        expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
            }
            expect((new ReflectionMethod(Mic::class, 'format'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                Mic::parse('XNYS')->format([$marker]);
                test()->fail('MIC format uses its own enum.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
            }
        } finally {
            ini_set('zend.exception_ignore_args', $oldArgs);
            ini_set('zend.exception_string_param_max_len', $oldLength);
        }
    } catch (InvalidMicException $error) {
        $reason = $error->reason instanceof BackedEnum ? $error->reason->value : get_debug_type($error->reason);
        test()->fail('Expected MIC success or a nonthrowing probe; unexpected typed rejection: '.$reason);
    }
});

it('has no local evidence of MIC assignment status operating relationship or market type', function (): void {
    try {
        expect(Mic::corroboration())->toBe([]);
        foreach (['checksum', 'getCheckDigit', 'isActive', 'isRegistered', 'status', 'getStatus', 'market', 'marketName', 'countryCode', 'operatingMic', 'isOperating', 'isSegment'] as $method) {
            expect(method_exists(Mic::class, $method))->toBeFalse();
        }
        expect(Mic::parse('PJCX')->code())->toBe('PJCX');
    } catch (InvalidMicException $error) {
        $reason = $error->reason instanceof BackedEnum ? $error->reason->value : get_debug_type($error->reason);
        test()->fail('Expected MIC success or a nonthrowing probe; unexpected typed rejection: '.$reason);
    }
});

it('generates MIC lexical strings from the independently frozen four-draw PRNG vectors', function (): void {
    try {
        expect(is_subclass_of(Mic::class, Fakeable::class))->toBeTrue();
        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        foreach ([42 => RngVectors::MULBERRY32_SEED_42_FIRST_10_FLOATS, 123 => RngVectors::MULBERRY32_SEED_123_FIRST_10_FLOATS] as $seed => $floats) {
            $expected = '';
            foreach (array_slice($floats, 0, 4) as $float) {
                $expected .= $alphabet[(int) floor($float * 36)];
            }
            expect($expected)->toBe(TestVectors::FAKER[$seed])->and(Mic::fake(seed: $seed)->code())->toBe($expected);
        }
        foreach (range(0, 63) as $seed) {
            $number = Mic::fake(seed: $seed);
            expect($number)->toBeInstanceOf(Mic::class)->and($number->code())->toMatch('/\A[A-Z0-9]{4}\z/D')
                ->and(Mic::check($number->code()))->toBeNull()->and(Mic::fake(seed: $seed)->code())->toBe($number->code())
                ->and($number->format(MicFormat::Masked))->toBe('****');
        }
    } catch (InvalidMicException $error) {
        $reason = $error->reason instanceof BackedEnum ? $error->reason->value : get_debug_type($error->reason);
        test()->fail('Expected MIC success or a nonthrowing probe; unexpected typed rejection: '.$reason);
    }
});

it('preserves MIC signed uint32 and named or positional seed behavior', function (): void {
    try {
        foreach ([0, 1, 42, 123, -1, -42, 0xFFFFFFFF, 0x10000002A, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            $expected = Mic::fake(seed: $seed & 0xFFFFFFFF)->code();
            expect(Mic::fake($seed)->code())->toBe($expected)
                ->and(Mic::fake($seed, new DateTimeImmutable('1800-01-01'))->code())->toBe($expected)
                ->and(Mic::fake(now: new DateTimeImmutable('9999-12-31'), seed: $seed)->code())->toBe($expected);
        }
    } catch (InvalidMicException $error) {
        $reason = $error->reason instanceof BackedEnum ? $error->reason->value : get_debug_type($error->reason);
        test()->fail('Expected MIC success or a nonthrowing probe; unexpected typed rejection: '.$reason);
    }
});

it('ignores MIC clocks including extreme and deliberately unreadable supplied clocks', function (): void {
    try {
        $clock = new class ('2026-11-12') extends DateTimeImmutable {
            public function format(string $format): string
            {
                throw new LogicException('MIC generation must not inspect a clock.');
            }

            public function getTimestamp(): int
            {
                throw new LogicException('MIC generation must not inspect a timestamp.');
            }

            public function setTimezone(DateTimeZone $timezone): static
            {
                throw new LogicException('MIC generation must not normalize a clock.');
            }
        };
        foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
            expect(Mic::fake(seed: 42, now: $now)->code())->toBe(TestVectors::FAKER[42]);
        }
    } catch (InvalidMicException $error) {
        $reason = $error->reason instanceof BackedEnum ? $error->reason->value : get_debug_type($error->reason);
        test()->fail('Expected MIC success or a nonthrowing probe; unexpected typed rejection: '.$reason);
    }
});

it('preserves MIC explicit-seed global MT isolation and exactly one null-seed draw', function (): void {
    try {
        foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            mt_srand(648209);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(648209);
            Mic::fake(seed: $seed);
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
        }
        foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
            mt_srand(648209);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(648209);
            $value = Mic::fake(...$arguments)->code();
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($value)->toBe(Mic::fake(seed: $seed)->code());
        }
    } catch (InvalidMicException $error) {
        $reason = $error->reason instanceof BackedEnum ? $error->reason->value : get_debug_type($error->reason);
        test()->fail('Expected MIC success or a nonthrowing probe; unexpected typed rejection: '.$reason);
    }
});

it('keeps MIC Faker arguments optional sensitive and typed before RNG consumption', function (): void {
    try {
        $method = new ReflectionMethod(Mic::class, 'fake');
        expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()->and((string) $method->getReturnType())->toBe('static');
        $parameters = $method->getParameters();
        expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['seed', 'now']);
        foreach ($parameters as $index => $parameter) {
            expect((string) $parameter->getType())->toBe(['?int', '?DateTimeImmutable'][$index])
                ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull()
                ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        }
        foreach ([['seed' => ['private-mic-seed-648209']], ['now' => ['private-mic-clock-648209']]] as $arguments) {
            mt_srand(648209);
            $expected = mt_rand();
            mt_srand(648209);
            expect(fn () => Mic::fake(...$arguments))->toThrow(TypeError::class);
            expect(mt_rand())->toBe($expected);
        }
    } catch (InvalidMicException $error) {
        $reason = $error->reason instanceof BackedEnum ? $error->reason->value : get_debug_type($error->reason);
        test()->fail('Expected MIC success or a nonthrowing probe; unexpected typed rejection: '.$reason);
    }
});
