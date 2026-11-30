<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Gtin13;
use Stdnum\Global\InvalidIssnException;
use Stdnum\Global\Issn;
use Stdnum\Global\IssnFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function issnNativeFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['official_examples'])->toHaveCount(5)
        ->and($fixture['controls'])->toHaveCount(11)->and($fixture['positional'])->toHaveCount(28)
        ->and($fixture['zero_boundaries'])->toHaveCount(8)->and($fixture['leading9'])->toHaveCount(2)
        ->and($fixture['conversions'])->toHaveCount(80);

    return $fixture;
}

function issnIndependentRemainder(#[SensitiveParameter] string $value): int
{
    // Full-code summation, distinct from the fixture's body-complement equation.
    $running = 0;
    $total = 0;
    foreach (str_split($value) as $character) {
        $running += $character === 'X' ? 10 : (int) $character;
        $total += $running;
    }

    return $total % 11;
}

function issnIndependentGs1Sum(#[SensitiveParameter] string $value): int
{
    $sum = 0;
    foreach (str_split($value) as $position => $digit) {
        $sum += (int) $digit * ($position % 2 === 0 ? 1 : 3);
    }

    return $sum;
}

it('retains native ISSN width zeros immutable identity and three presentations', function (): void {
    expect(class_exists(Issn::class))->toBeTrue();
    foreach (issnNativeFixture()['zero_boundaries'] as $raw) {
        $number = new Issn($raw);
        expect($number->value)->toBe($raw)->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
            ->and((string) $number)->toBe($raw)->and(json_encode($number))->toBe('"'.$raw.'"')
            ->and($number->jsonSerialize())->toBe($raw)->and($number->format())->toBe($raw)
            ->and($number->format(IssnFormat::Raw))->toBe($raw)
            ->and($number->format(IssnFormat::Separated))->toBe(substr($raw, 0, 4).'-'.substr($raw, 4))
            ->and($number->format(IssnFormat::Masked))->toBe($raw[0].'******'.$raw[7])
            ->and(Issn::parse($raw)->compact())->toBe($raw)->and(Issn::tryParse($raw)?->compact())->toBe($raw)
            ->and(Issn::isValid($raw))->toBeTrue()->and(Issn::check($raw))->toBeNull();
    }
    expect(Issn::corroboration())->toBe([Corroboration::Checksum])
        ->and((new ReflectionClass(Issn::class))->isFinal())->toBeTrue()
        ->and((new ReflectionClass(Issn::class))->isReadOnly())->toBeTrue()
        ->and(array_map(static fn (UnitEnum $format): string => $format->name, IssnFormat::cases()))->toBe(['Raw', 'Masked', 'Separated']);
});

it('checks all eleven ISSN controls with the exact eight through two orientation', function (): void {
    expect(class_exists(Issn::class))->toBeTrue();
    $fixture = issnNativeFixture();
    foreach (array_merge(array_column($fixture['controls'], 'value'), $fixture['positional']) as $raw) {
        expect(issnIndependentRemainder($raw))->toBe(0)->and(Issn::check($raw))->toBeNull();
        foreach (str_split('0123456789X') as $other) {
            if ($other !== $raw[7]) {
                expect(Issn::check(substr($raw, 0, 7).$other))->toBe(GenericInvalidReason::InvalidChecksum);
            }
        }
    }
    expect($fixture['controls'][0]['value'])->toBe('00000000')
        ->and($fixture['controls'][10]['value'][7])->toBe('X');
});

it('replays five exact competent ISSN structural illustrations without assignment inference', function (): void {
    expect(class_exists(Issn::class))->toBeTrue();
    foreach (issnNativeFixture()['official_examples'] as $row) {
        expect(Issn::parse($row['value'])->compact())->toBe($row['value'])
            ->and(Issn::parse('ISSN '.$row['printed'])->compact())->toBe($row['value'])
            ->and(issnIndependentRemainder($row['value']))->toBe(0);
    }
});

it('adjudicates the GS1 illustration as bad ISSN but independently valid commercial MOD10', function (): void {
    expect(class_exists(Issn::class))->toBeTrue();
    $row = issnNativeFixture()['gs1_discrepancy'];
    $digits = [0, 1, 7, 4, 7, 3, 6];
    $weights = [8, 7, 6, 5, 4, 3, 2];
    $sum = array_sum(array_map(static fn (int $digit, int $weight): int => $digit * $weight, $digits, $weights));
    expect($sum)->toBe(118)->and($sum)->toBe($row['body_sum'])->and($sum % 11)->toBe(8)
        ->and($row['source_issn'])->toBe('0174736X')
        ->and(Issn::check($row['source_issn']))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and(issnIndependentRemainder($row['source_issn']))->not->toBe(0)
        ->and($row['constructed_correction'])->toBe('01747363')
        ->and(Issn::check($row['constructed_correction']))->toBeNull()
        ->and(issnIndependentGs1Sum(substr($row['gtin13'], 0, 12)))->toBe(105)
        ->and(issnIndependentGs1Sum($row['gtin13']) % 10)->toBe(0)
        ->and(Gtin13::parse($row['gtin13'])->compact())->toBe('9770174736005')
        ->and(Issn::parse($row['constructed_correction'])->toGtin13()->compact())->toBe($row['gtin13']);
});

it('accepts only compact or exact four four human ISSN with an optional exact marker', function (): void {
    expect(class_exists(Issn::class))->toBeTrue();
    foreach (['03178471', '0317-8471', 'ISSN 03178471', 'ISSN 0317-8471', " \t\r\n\v\fISSN 0317-8471\f\v\n\r\t ", str_repeat(' ', 120).'03178471'] as $input) {
        expect(Issn::parse($input)->compact())->toBe('03178471');
    }
    foreach (['1050124x', '1050-124x', 'ISSN 1050-124x'] as $input) {
        expect(Issn::parse($input)->compact())->toBe('1050124X');
    }
});

it('rejects misplaced X malformed separators unicode and wrong widths with safe exact reasons', function (): void {
    expect(class_exists(Issn::class))->toBeTrue();
    $bad = [
        ['', GenericInvalidReason::InvalidFormat], [' ', GenericInvalidReason::InvalidFormat],
        ['0', GenericInvalidReason::InvalidLength], ['0317847', GenericInvalidReason::InvalidLength], ['003178471', GenericInvalidReason::InvalidLength],
        ['0317-847', GenericInvalidReason::InvalidFormat], ['031-78471', GenericInvalidReason::InvalidFormat],
        ['03178-471', GenericInvalidReason::InvalidFormat], ['0317--8471', GenericInvalidReason::InvalidFormat],
        ['0317 8471', GenericInvalidReason::InvalidFormat], ['0317.8471', GenericInvalidReason::InvalidFormat],
        ['ISSN03178471', GenericInvalidReason::InvalidFormat], ['ISSN  03178471', GenericInvalidReason::InvalidFormat],
        ['issn 03178471', GenericInvalidReason::InvalidFormat], ["ISSN\t03178471", GenericInvalidReason::InvalidFormat],
        ['ISSN-L 0317-8471', GenericInvalidReason::InvalidFormat], ['ISSN-H 0317-8471', GenericInvalidReason::InvalidFormat],
        ['-03178471', GenericInvalidReason::InvalidFormat], ['03178471-', GenericInvalidReason::InvalidFormat],
        ['0317-8471A', GenericInvalidReason::InvalidFormat], ["\0".'03178471', GenericInvalidReason::InvalidFormat],
        ["\u{00A0}".'03178471', GenericInvalidReason::InvalidFormat], ['0317' . "\u{2010}" . '8471', GenericInvalidReason::InvalidFormat],
        ["\u{FF10}".'3178471', GenericInvalidReason::InvalidFormat], ["\u{0660}".'3178471', GenericInvalidReason::InvalidFormat],
        ['1050124' . "\u{03A7}", GenericInvalidReason::InvalidFormat], ['03178472', GenericInvalidReason::InvalidChecksum],
        [str_repeat(' ', 121).'03178471', InputRejection::TooLarge], [str_repeat('-', 129), InputRejection::TooLarge],
    ];
    foreach (range(0, 6) as $position) {
        $bad[] = [substr_replace('03178471', 'X', $position, 1), GenericInvalidReason::InvalidFormat];
        $bad[] = [substr_replace('03178471', 'x', $position, 1), GenericInvalidReason::InvalidFormat];
    }
    foreach ($bad as [$input, $reason]) {
        expect(Issn::check($input))->toBe($reason)->and(Issn::isValid($input))->toBeFalse()->and(Issn::tryParse($input))->toBeNull();
        foreach (['constructor', 'parse'] as $entry) {
            try {
                $entry === 'constructor' ? new Issn($input) : Issn::parse($input);
                test()->fail('Malformed ISSN must throw its native exception.');
            } catch (Throwable $error) {
                expect($error::class)->toBe(InvalidIssnException::class)->and($error->reason)->toBe($reason)
                    ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
                if (strlen($input) > 3) {
                    expect($error->getMessage())->not->toContain($input);
                }
            }
        }
    }
});

it('preserves leading nine structural ISSN without inventing cluster or publication metadata', function (): void {
    expect(class_exists(Issn::class))->toBeTrue();
    foreach (issnNativeFixture()['leading9'] as $value) {
        expect(issnIndependentRemainder($value))->toBe(0)->and(Issn::check($value))->toBeNull();
    }
    foreach (['toIssnL', 'toIssnH', 'getIssnL', 'getIssnH', 'issnL', 'issnH', 'isIssnL', 'isIssnH', 'getCountry', 'publisher', 'getTitle', 'getMedium', 'isAssigned', 'isRegistered', 'isActive', 'verify', 'fromGtin13'] as $method) {
        expect(method_exists(Issn::class, $method))->toBeFalse();
    }
});

it('converts explicitly to exact 977 native GTIN13 with replacement control and variant retention', function (): void {
    expect(class_exists(Issn::class))->toBeTrue();
    foreach (issnNativeFixture()['conversions'] as $row) {
        $serial = Issn::parse($row['issn']);
        $commercial = $serial->toGtin13($row['variant']);
        expect($commercial::class)->toBe(Gtin13::class)->and($commercial->compact())->toBe($row['gtin13'])
            ->and(substr($commercial->compact(), 0, 3))->toBe('977')
            ->and(substr($commercial->compact(), 3, 7))->toBe(substr($row['issn'], 0, 7))
            ->and(substr($commercial->compact(), 10, 2))->toBe($row['variant'])
            ->and(issnIndependentGs1Sum($commercial->compact()) % 10)->toBe(0)
            ->and(Gtin13::parse($row['gtin13'])::class)->toBe(Gtin13::class)
            ->and($serial->compact())->toBe($row['issn'])
            ->and(Issn::check($row['gtin13']))->toBe(GenericInvalidReason::InvalidLength);
        // Reconstructing the ISSN control is arithmetic, never a public inverse losing variant.
        $body = substr($commercial->compact(), 3, 7);
        $candidates = array_values(array_filter(str_split('0123456789X'), static fn (string $check): bool => issnIndependentRemainder($body.$check) === 0));
        expect($candidates)->toHaveCount(1)->and($body.$candidates[0])->toBe($row['issn']);
        if ($row['variant'] === '00') {
            expect($serial->toGtin13()->compact())->toBe($row['gtin13']);
        }
    }
    $serial = Issn::parse('03178471');
    expect($serial->toGtin13('00')->compact())->not->toBe($serial->toGtin13('99')->compact());
});

it('refuses invalid commercial variants without unsafe diagnostics or implicit coercion', function (): void {
    expect(class_exists(Issn::class))->toBeTrue();
    $serial = Issn::parse('03178471');
    $messages = [];
    foreach (['', '0', '000', ' 0', '00 ', 'a1', '-1', "\u{FF10}0", "0\0", 'private-variant-marker-19287'] as $variant) {
        try {
            $serial->toGtin13($variant);
            test()->fail('Variant must be exactly two ASCII decimal characters.');
        } catch (InvalidArgumentException $error) {
            $messages[] = $error->getMessage();
            expect($error->getPrevious())->toBeNull()->and($error->getMessage())->not->toContain('private-variant-marker-19287');
        }
    }
    expect(array_unique($messages))->toHaveCount(1);
    foreach ([0, 99, ['private-variant-marker-19287'], null] as $variant) {
        expect(static fn () => $serial->toGtin13($variant))->toThrow(TypeError::class);
    }
});

it('protects ISSN validation and conversion arguments with actual raw error traces enabled', function (): void {
    expect(class_exists(Issn::class))->toBeTrue();
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-issn-marker-925471';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Issn::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Issn([$marker]) : Issn::$method([$marker]);
                test()->fail('ISSN must reject wrongly typed input.');
            } catch (TypeError $error) {
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Issn::class));
                expect($frames)->not->toBeEmpty()->and((string) $error)->not->toContain($marker);
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        expect((new ReflectionMethod(Issn::class, 'toGtin13'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        try {
            Issn::parse('03178471')->toGtin13([$marker]);
            test()->fail('Conversion must reject wrongly typed variant.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Issn::class));
            expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
        try {
            Issn::parse(' ISSN 0317-8472 ');
            test()->fail('Wrong control must throw.');
        } catch (Stdnum\InvalidNumberException $error) {
            expect((string) $error)->not->toContain('0317-8472');
            foreach ($error->getTrace() as $frame) {
                if (str_starts_with($frame['class'] ?? '', 'Stdnum\\') && ($frame['args'] ?? []) !== []) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
