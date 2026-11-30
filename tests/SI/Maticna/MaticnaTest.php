<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\SI\Internal\MaticnaChecksum;
use Stdnum\SI\Internal\MaticnaFaker;
use Stdnum\SI\InvalidMaticnaException;
use Stdnum\SI\Maticna;
use Stdnum\SI\MaticnaFormat;
use Stdnum\SI\Vat;
use Stdnum\Support\Random;
use Stdnum\Support\Redact;

beforeEach(function (): void {
    // Freeze independent source vectors before the production class exists.
    expect(class_exists(Maticna::class))->toBeTrue();
});

it('returns the independent Slovenian controls as raw text or an excluded body', function (): void {
    try {
        // Frozen source-first products:2→9,12→0,75→2;0/77 have no control.
        foreach ([['000001', '9'], ['000006', '0'], ['123455', '2'], ['000000', null], ['123456', null]] as [$body, $expected]) {
            expect(MaticnaChecksum::digit($body))->toBe($expected);
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('A source-backed control must return text or null, without an exception: '.$error::class);
    }
});

it('constructs the complete Slovenian entity representation before parsing can normalize it', function (): void {
    try {
        // Existing independent anchors exercise ordinary and retried bodies.
        foreach ([[0, '2021455000'], [42, '2684284000']] as [$seed, $expected]) {
            $raw = MaticnaFaker::build(new Random($seed));
            expect($raw)->toBe($expected)->and(strlen($raw))->toBe(10)
                ->and(substr($raw, 7))->toBe('000');
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('The source-backed entity construction must complete without an exception: '.$error::class);
    }
});

it('preserves independent Slovenian entity vectors across the complete value surface', function (): void {
    try {
        foreach (['0000019000', '0000060000', '1234552000', '9999990000'] as $raw) {
            foreach ([new Maticna($raw), Maticna::parse($raw), Maticna::tryParse($raw)] as $number) {
                expect($number)->toBeInstanceOf(Maticna::class)->and($number->value)->toBe($raw)
                    ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
                    ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
                    ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
                    ->and($number->format())->toBe($raw)->and($number->format(MaticnaFormat::Raw))->toBe($raw);
            }
            expect(Maticna::check($raw))->toBeNull()->and(Maticna::isValid($raw))->toBeTrue();
        }
        $class = new ReflectionClass(Maticna::class);
        expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue()
            ->and(Maticna::corroboration())->toBe([Corroboration::Checksum]);
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('accepts published AJPES corporate entity and branch specimens without a network lookup', function (): void {
    try {
        // AJPES restPrsInfo developer manual, January2026, pp14-15, FRUCTAL d.o.o.
        foreach (['5048664000', '5048664004', '5048664026', '5048664028'] as $raw) {
            expect(Maticna::parse($raw)->compact())->toBe($raw)->and(Maticna::check($raw))->toBeNull();
        }
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('normalizes seven digit entity shorthand to ten positions while retaining the entity identity', function (): void {
    try {
        // AJPES24January2025 Excel reporting manual p6 expressly appends three zeros.
        foreach (['0000019', '0000060', '1234552', '9999990'] as $short) {
            foreach (['', ' ', "\t\r\n\v\f "] as $envelope) {
                expect(Maticna::parse($envelope.$short.$envelope)->compact())->toBe($short.'000')
                    ->and(Maticna::parse($envelope.$short.'000'.$envelope)->compact())->toBe($short.'000');
            }
        }
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('retains numeric and letter unit references instead of silently collapsing them to entities', function (): void {
    try {
        foreach (['000', '001', '009', '099', '999', 'A00', 'A01', 'Z99'] as $suffix) {
            $raw = '0000019'.$suffix;
            $number = Maticna::parse($raw);
            expect($number->compact())->toBe($raw)->and($number->getEntityNumber())->toBe('0000019')
                ->and($number->getUnitReference())->toBe($suffix)->and($number->getBody())->toBe('000001')
                ->and($number->getCheckDigit())->toBe('9')
                ->and($number->getBody().$number->getCheckDigit().$number->getUnitReference())->toBe($raw);
        }
        expect(Maticna::parse('0000019a00')->compact())->toBe('0000019A00')
            ->and(Maticna::parse(' 0000019z99 ')->getUnitReference())->toBe('Z99');
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('accepts each ASCII letter unit position without inventing the issuer allocation sequence', function (): void {
    try {
        foreach (range('A', 'Z') as $letter) {
            expect(Maticna::parse('1234552'.$letter.'00')->compact())->toBe('1234552'.$letter.'00')
                ->and(Maticna::parse('1234552'.strtolower($letter).'99')->getUnitReference())->toBe($letter.'99');
        }
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('masks every Slovenian identity position including branch references', function (): void {
    try {
        expect(array_map(static fn (UnitEnum $format): string => $format->name, MaticnaFormat::cases()))->toBe(['Raw', 'Masked']);
        foreach (['0000019', '0000019000', '0000019001', '0000019Z99'] as $raw) {
            $number = Maticna::parse($raw);
            expect($number->format(MaticnaFormat::Masked))->toBe('**********')
                ->and(Maticna::parse($number->format(MaticnaFormat::Raw))->compact())->toBe($number->compact());
        }
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('uses every ordinary MOD11 residue with independently calculated decimal products', function (): void {
    try {
        // For body00000d the sum is2d: these cover residues1..10 independently.
        foreach (['0000019', '0000027', '0000035', '0000043', '0000051', '0000060', '0000078', '0000086', '0000094', '1234552'] as $entity) {
            $sum = 7 * (int) $entity[0] + 6 * (int) $entity[1] + 5 * (int) $entity[2]
                + 4 * (int) $entity[3] + 3 * (int) $entity[4] + 2 * (int) $entity[5];
            $expected = $sum % 11 === 1 ? 0 : 11 - $sum % 11;
            expect((int) $entity[6])->toBe($expected)->and(Maticna::check($entity))->toBeNull();
            foreach (range(0, 9) as $digit) {
                $mutated = substr($entity, 0, 6).$digit;
                $reason = (string) $digit === $entity[6] ? null : GenericInvalidReason::InvalidChecksum;
                expect(Maticna::check($mutated))->toBe($reason)
                    ->and(Maticna::check($mutated.'Z99'))->toBe($reason);
            }
        }
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('maps remainder one to zero while excluding remainder zero for every claimed control', function (): void {
    try {
        // sum000006=12, r1; sum999999=243,r1; sum123456=77,r0.
        expect(Maticna::check('0000060'))->toBeNull()->and(Maticna::check('9999990000'))->toBeNull();
        foreach (['000000', '123456'] as $body) {
            foreach (range(0, 9) as $digit) {
                expect(Maticna::check($body.$digit))->toBe(GenericInvalidReason::InvalidChecksum)
                    ->and(Maticna::check($body.$digit.'000'))->toBe(GenericInvalidReason::InvalidChecksum)
                    ->and(Maticna::check($body.$digit.'A00'))->toBe(GenericInvalidReason::InvalidChecksum);
            }
        }
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('does not impose a leading digit allocation ban on Slovenian entity arithmetic', function (): void {
    try {
        // Independently found with weights7..2; no claim any synthetic value is issued.
        foreach (['0000019', '1000004', '2000008', '3000001', '4000005', '5000009', '6000002', '7000006', '8000000', '9000003'] as $entity) {
            expect(Maticna::check($entity))->toBeNull();
        }
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('distinguishes Slovenian business register identity from tax and EU identifiers', function (): void {
    try {
        foreach (['SI1234552', 'SI1234552000', 'SIPRS.1234552000', '1234552-000', '1234552 000', '1234552.000'] as $raw) {
            expect(Maticna::check($raw))->toBe(GenericInvalidReason::InvalidFormat);
        }
        // Existing VAT identity has eight digits and is never truncated to seven.
        expect(Vat::isValid('SI12345679'))->toBeTrue()
            ->and(Maticna::check('12345679'))->toBe(GenericInvalidReason::InvalidLength);
        foreach (['getLegalForm', 'isRegistered', 'exists', 'getStatus', 'getBranchCount', 'existenceCountryCode'] as $method) {
            expect(method_exists(Maticna::class, $method))->toBeFalse();
        }
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('rejects illegal Slovenian letter positions Unicode separators and controls', function (): void {
    try {
        foreach (['', '-', '1234552A0A', '12345520A0', '123455200A', '12345A2000', '1234552AA0', '1234552AČ0', '1234552Č00', '１２３４５５２０００', '١٢٣٤٥٥٢٠٠٠', '1234552–000', "1234552\t000", "1234552\n000", "1234552\0", "\0".'1234552', "\u{00A0}1234552", "1234552\u{00A0}"] as $raw) {
            expect(Maticna::check($raw))->toBe(GenericInvalidReason::InvalidFormat)
                ->and(Maticna::isValid($raw))->toBeFalse()->and(Maticna::tryParse($raw))->toBeNull();
        }
        foreach (range(0, 9) as $position) {
            foreach (['/', '.', '*', "\0", '９', '١'] as $character) {
                expect(Maticna::check(substr_replace('1234552000', $character, $position, 1)))->toBe(GenericInvalidReason::InvalidFormat);
            }
        }
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('reports Slovenian alphabet before width and bounds the original input before trimming', function (): void {
    try {
        foreach ([1, 2, 6, 8, 9, 11, 12, 20, 128] as $width) {
            expect(Maticna::check(str_repeat('2', $width)))->toBe(GenericInvalidReason::InvalidLength);
        }
        expect(Maticna::check('1234552!'))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Maticna::parse(str_repeat(' ', 121).'0000019')->compact())->toBe('0000019000');
        foreach ([str_repeat(' ', 122).'0000019', str_repeat('2', 129), str_repeat(' ', 129)] as $raw) {
            expect(Maticna::check($raw))->toBe(InputRejection::TooLarge)
                ->and(Maticna::isValid($raw))->toBeFalse()->and(Maticna::tryParse($raw))->toBeNull();
        }
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('retains typed Slovenian reasons and safely bounds the original throwing input', function (): void {
    try {
        foreach ([[' 1234552! ', GenericInvalidReason::InvalidFormat], [' 12345520 ', GenericInvalidReason::InvalidLength], [' 1234553 ', GenericInvalidReason::InvalidChecksum], [str_repeat('x', 129), InputRejection::TooLarge]] as [$raw, $reason]) {
            foreach (['constructor', 'parse'] as $entry) {
                try {
                    $entry === 'constructor' ? new Maticna($raw) : Maticna::parse($raw);
                    test()->fail('Invalid Slovenian business register number must throw.');
                } catch (InvalidMaticnaException $error) {
                    expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($raw))
                        ->and($error->getMessage())->not->toContain($raw)->and($error->getPrevious())->toBeNull();
                }
            }
            expect(Maticna::check($raw))->toBe($reason)->and(Maticna::tryParse($raw))->toBeNull();
        }
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('protects Slovenian input and format arguments in exception traces', function (): void {
    try {
        $oldArgs = ini_set('zend.exception_ignore_args', '0');
        $marker = 'private-maticna-marker';
        try {
            foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
                expect((new ReflectionMethod(Maticna::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
                try {
                    $method === '__construct' ? new Maticna([$marker]) : Maticna::$method([$marker]);
                    test()->fail('Slovenian input must enforce strings.');
                } catch (TypeError $error) {
                    expect((string) $error)->not->toContain($marker);
                }
            }
            try {
                Maticna::parse('0000019')->format([$marker]);
                test()->fail('Slovenian format requires its enum.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
            }
        } finally {
            ini_set('zend.exception_ignore_args', $oldArgs);
        }
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('pins independently calculated Slovenian Faker seeds including a rejected first body', function (): void {
    try {
        // Separate Python mulberry32 arithmetic, frozen before PHP production exists.
        // seed42 first body is excluded remainder0, so its anchor requires twelve draws.
        foreach ([[0, '2021455000'], [1, '6059929000'], [2, '7325860000'], [42, '2684284000'], [99, '2856085000'], [-1, '8179859000'], [2147483647, '4133196000']] as [$seed, $expected]) {
            expect(Maticna::fake(seed: $seed)->compact())->toBe($expected)
                ->and(Maticna::fake($seed)->compact())->toBe($expected)
                ->and(Maticna::fake(seed: $seed & 0xFFFFFFFF)->compact())->toBe($expected);
        }
        expect(is_subclass_of(Maticna::class, Fakeable::class))->toBeTrue();
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('qualifies Slovenian Faker outputs by independent congruences rather than parser closure alone', function (): void {
    try {
        foreach (range(0, 47) as $seed) {
            $raw = Maticna::fake(seed: $seed)->compact();
            expect($raw)->toMatch('/\A[0-9]{10}\z/D')->and(substr($raw, 7))->toBe('000');
            $sum = 7 * (int) $raw[0] + 6 * (int) $raw[1] + 5 * (int) $raw[2]
                + 4 * (int) $raw[3] + 3 * (int) $raw[4] + 2 * (int) $raw[5];
            expect($sum % 11)->not->toBe(0)->and((int) $raw[6])->toBe($sum % 11 === 1 ? 0 : 11 - $sum % 11);
        }
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('ignores Slovenian Faker clocks and preserves explicit seed global RNG state', function (): void {
    try {
        $hostile = new class ('2026-11-12') extends DateTimeImmutable {
            public function format(string $format): string
            {
                throw new LogicException('Undated Slovenian identity must ignore clocks.');
            }

            public function getTimestamp(): int
            {
                throw new LogicException('Undated Slovenian identity must ignore clocks.');
            }
        };
        foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31'), $hostile] as $clock) {
            expect(Maticna::fake(seed: 42, now: $clock)->compact())->toBe('2684284000')
                ->and(Maticna::fake(42, $clock)->compact())->toBe('2684284000');
        }
        foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            mt_srand(731842);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(731842);
            Maticna::fake(seed: $seed);
            expect([mt_rand(), mt_rand()])->toBe($expected);
        }
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});

it('consumes one omitted seed draw and retains the Slovenian Faker named argument contract', function (): void {
    try {
        foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
            mt_srand(731842);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(731842);
            $number = Maticna::fake(...$arguments);
            expect([mt_rand(), mt_rand()])->toBe($expected)->and($number->compact())->toBe(Maticna::fake(seed: $seed)->compact());
        }
        $method = new ReflectionMethod(Maticna::class, 'fake');
        expect((string) $method->getReturnType())->toBe('static')->and(array_column($method->getParameters(), 'name'))->toBe(['seed', 'now']);
        foreach ($method->getParameters() as $parameter) {
            expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull()
                ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        }
    } catch (InvalidMaticnaException) {
        test()->fail('Maticna unexpectedly rejected an independent source-backed success case.');
    }
});
